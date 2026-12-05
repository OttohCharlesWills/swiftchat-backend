<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MarketAd;
use App\Models\MarketBrand;
use App\Models\MarketStore;
use App\Models\MarketTransaction;
use App\Models\MarketViewerLocation;
use App\Models\MarketWallet;
use App\Services\CloudinaryUploader;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class MarketController extends Controller
{
    private const MAX_VOICE_SECONDS = 120;

    private const AUDIO_MIMES = 'audio/mpeg,audio/mp4,audio/x-m4a,audio/m4a,audio/aac,audio/wav,audio/x-wav,'
        . 'audio/ogg,audio/webm,audio/3gpp,video/mp4,video/webm,video/3gpp';

    public function __construct(private CloudinaryUploader $cloud)
    {
    }

    // ───────────────────────── config / status ─────────────────────────

    public function config()
    {
        $rates   = config('market.state_rates');
        $default = config('market.default_state_rate');

        return response()->json([
            'hourly_fee'  => config('market.hourly_fee'),
            'durations'   => config('market.durations'),
            'min_deposit' => config('market.min_deposit'),
            'states'      => collect(config('market.states'))
                ->map(fn ($s) => ['name' => $s, 'rate' => $rates[$s] ?? $default])
                ->values(),
        ]);
    }

    public function status(Request $r)
    {
        $uid   = $r->user()->id;
        $store = MarketStore::where('user_id', $uid)->first();
        $brand = MarketBrand::where('user_id', $uid)->first();

        return response()->json([
            'store_active' => (bool) ($store?->active),
            'brand'        => $brand ? $this->brandJson($brand) : null,
            'balance'      => (int) $this->wallet($uid)->balance,
        ]);
    }

    public function activate(Request $r)
    {
        MarketStore::updateOrCreate(['user_id' => $r->user()->id], ['active' => true]);
        return $this->status($r);
    }

    public function deactivate(Request $r)
    {
        MarketStore::updateOrCreate(['user_id' => $r->user()->id], ['active' => false]);
        return $this->status($r);
    }

    // ───────────────────────── brand ─────────────────────────

    public function saveBrand(Request $r)
    {
        $data = $r->validate([
            'name'         => 'required|string|max:60',
            'description'  => 'nullable|string|max:500',
            'logo'         => 'nullable|image|max:4096',
            'voice'        => 'nullable|file|max:5120|mimetypes:' . self::AUDIO_MIMES,
            'remove_voice' => 'nullable|boolean',
        ]);

        $brand = MarketBrand::firstOrNew(['user_id' => $r->user()->id]);
        $brand->name        = $data['name'];
        $brand->description = $data['description'] ?? null;

        $newlyUploaded = []; // removed again if something fails
        $toDelete      = []; // old assets removed after a successful save

        try {
            if ($r->hasFile('logo')) {
                $up = $this->cloud->upload($r->file('logo'), 'swiftchat/market/brands', 'image');
                $newlyUploaded[] = [$up['public_id'], 'image'];

                if ($brand->logo_public_id) {
                    $toDelete[] = [$brand->logo_public_id, 'image'];
                }
                $brand->logo_url       = $up['url'];
                $brand->logo_public_id = $up['public_id'];
            }

            if ($r->hasFile('voice')) {
                $v = $this->uploadVoice($r->file('voice'), 'swiftchat/market/voice');
                $newlyUploaded[] = [$v['public_id'], 'audio'];

                if ($brand->voice_public_id) {
                    $toDelete[] = [$brand->voice_public_id, 'audio'];
                }
                $brand->voice_url       = $v['url'];
                $brand->voice_public_id = $v['public_id'];
                $brand->voice_seconds   = $v['seconds'];
            } elseif ($r->boolean('remove_voice') && $brand->voice_public_id) {
                $toDelete[] = [$brand->voice_public_id, 'audio'];
                $brand->voice_url       = null;
                $brand->voice_public_id = null;
                $brand->voice_seconds   = null;
            }

            $brand->save();
        } catch (Throwable $e) {
            foreach ($newlyUploaded as [$id, $kind]) {
                $this->cloud->destroy($id, $kind);
            }
            if ($e instanceof RuntimeException) {
                return response()->json(['message' => 'Upload failed. Try again.'], 502);
            }
            throw $e;
        }

        foreach ($toDelete as [$id, $kind]) {
            $this->cloud->destroy($id, $kind);
        }

        return response()->json(['brand' => $this->brandJson($brand)]);
    }

    /** Public brand page, opened when a viewer taps a seller's brand. */
    public function brand(int $user)
    {
        $brand = MarketBrand::where('user_id', $user)->first();
        abort_unless($brand, 404, 'This seller has not created a brand yet.');

        return response()->json(['brand' => $this->brandJson($brand)]);
    }

    // ───────────────────────── wallet ─────────────────────────

    public function walletInfo(Request $r)
    {
        $uid = $r->user()->id;

        $txs = MarketTransaction::where('user_id', $uid)
            ->where('status', 'success')
            ->latest()
            ->limit(30)
            ->get()
            ->map(fn ($t) => [
                'type'       => $t->type,
                'amount'     => (int) $t->amount,
                'status'     => $t->status,
                'created_at' => $t->created_at->toIso8601String(),
            ]);

        return response()->json([
            'balance'      => (int) $this->wallet($uid)->balance,
            'transactions' => $txs,
        ]);
    }

    public function depositInit(Request $r)
    {
        $data = $r->validate([
            'amount' => 'required|integer|min:' . config('market.min_deposit') . '|max:5000000',
        ]);

        $u   = $r->user();
        $ref = 'SWM-' . Str::upper(Str::random(14));

        $tx = MarketTransaction::create([
            'user_id'   => $u->id,
            'type'      => 'deposit',
            'amount'    => $data['amount'],
            'status'    => 'pending',
            'reference' => $ref,
        ]);

        $email = $u->email ?: (preg_replace('/\D/', '', (string) ($u->phone ?? $u->id)) . '@swiftchat.app');

        $res = Http::withToken(config('market.paystack_secret'))
            ->post('https://api.paystack.co/transaction/initialize', [
                'email'     => $email,
                'amount'    => $data['amount'] * 100,
                'reference' => $ref,
                'currency'  => 'NGN',
            ]);

        if (! $res->ok() || ! $res->json('status')) {
            $tx->update(['status' => 'failed']);
            return response()->json(['message' => 'Could not start the payment. Try again.'], 502);
        }

        return response()->json([
            'reference' => $ref,
            'url'       => $res->json('data.authorization_url'),
        ]);
    }

    public function depositVerify(Request $r)
    {
        $ref = $r->validate(['reference' => 'required|string'])['reference'];
        $uid = $r->user()->id;
        $this->wallet($uid);

        $balance = DB::transaction(function () use ($uid, $ref) {
            $tx = MarketTransaction::where('reference', $ref)
                ->where('user_id', $uid)
                ->where('type', 'deposit')
                ->lockForUpdate()
                ->firstOrFail();

            $wallet = MarketWallet::where('user_id', $uid)->lockForUpdate()->first();

            if ($tx->status === 'success') {
                return (int) $wallet->balance; // already credited, never credit twice
            }

            $res = Http::withToken(config('market.paystack_secret'))
                ->get('https://api.paystack.co/transaction/verify/' . $ref);

            if ($res->json('data.status') === 'success'
                && (int) $res->json('data.amount') === ((int) $tx->amount) * 100) {
                $tx->update(['status' => 'success']);
                $wallet->increment('balance', $tx->amount);
                return (int) $wallet->fresh()->balance;
            }

            abort(422, 'Payment not confirmed yet. If you have paid, wait a moment and try again.');
        });

        return response()->json(['balance' => $balance]);
    }

    // ───────────────────────── ads ─────────────────────────

    public function createAd(Request $r)
    {
        $uid = $r->user()->id;

        $store = MarketStore::where('user_id', $uid)->first();
        abort_unless($store && $store->active, 403, 'Activate your store first.');

        $data = $r->validate([
            'title'        => 'required|string|max:80',
            'description'  => 'nullable|string|max:600',
            'shop_address' => 'required|string|max:200',
            'states'       => 'required|array|min:1',
            'states.*'     => ['string', Rule::in(config('market.states'))],
            'lgas'         => 'nullable|array',
            'lgas.*'       => 'string|max:60',
            'hours'        => ['required', 'integer', Rule::in(config('market.durations'))],
            'image'        => 'nullable|image|max:5120',
            'voice'        => 'nullable|file|max:5120|mimetypes:' . self::AUDIO_MIMES,
        ]);

        $states = array_values(array_unique($data['states']));
        $lgas   = array_values(array_filter(array_map('trim', $data['lgas'] ?? [])));
        $hours  = (int) $data['hours'];
        $cost   = $this->cost($states, $hours);

        // quick check first so we don't upload files for an ad that can't be paid for
        if ($this->wallet($uid)->balance < $cost) {
            abort(402, 'Insufficient balance. Deposit funds to run this ad.');
        }

        $uploaded = [];

        try {
            $image = null;
            $voice = null;

            if ($r->hasFile('image')) {
                $image = $this->cloud->upload($r->file('image'), 'swiftchat/market/ads', 'image');
                $uploaded[] = [$image['public_id'], 'image'];
            }

            if ($r->hasFile('voice')) {
                $voice = $this->uploadVoice($r->file('voice'), 'swiftchat/market/voice');
                $uploaded[] = [$voice['public_id'], 'audio'];
            }

            $ad = DB::transaction(function () use ($uid, $data, $states, $lgas, $hours, $cost, $image, $voice) {
                $wallet = MarketWallet::where('user_id', $uid)->lockForUpdate()->first();

                if ($wallet->balance < $cost) {
                    abort(402, 'Insufficient balance. Deposit funds to run this ad.');
                }

                $wallet->decrement('balance', $cost);

                $ad = MarketAd::create([
                    'user_id'         => $uid,
                    'title'           => $data['title'],
                    'description'     => $data['description'] ?? null,
                    'shop_address'    => $data['shop_address'],
                    'image_url'       => $image['url'] ?? null,
                    'image_public_id' => $image['public_id'] ?? null,
                    'voice_url'       => $voice['url'] ?? null,
                    'voice_public_id' => $voice['public_id'] ?? null,
                    'voice_seconds'   => $voice['seconds'] ?? null,
                    'states'          => $states,
                    'lgas'            => $lgas,
                    'hours'           => $hours,
                    'cost'            => $cost,
                    'starts_at'       => now(),
                    'ends_at'         => now()->addHours($hours),
                    'status'          => 'active',
                ]);

                MarketTransaction::create([
                    'user_id' => $uid,
                    'type'    => 'ad_spend',
                    'amount'  => $cost,
                    'status'  => 'success',
                    'meta'    => ['ad_id' => $ad->id],
                ]);

                return $ad;
            });
        } catch (Throwable $e) {
            foreach ($uploaded as [$id, $kind]) {
                $this->cloud->destroy($id, $kind);
            }
            if ($e instanceof RuntimeException) {
                return response()->json(['message' => 'Upload failed. Try again.'], 502);
            }
            throw $e;
        }

        return response()->json([
            'ad'      => $this->adJson($ad, MarketBrand::where('user_id', $uid)->first()),
            'balance' => (int) $this->wallet($uid)->balance,
        ], 201);
    }

    public function myAds(Request $r)
    {
        $uid   = $r->user()->id;
        $brand = MarketBrand::where('user_id', $uid)->first();

        return response()->json([
            'ads' => MarketAd::where('user_id', $uid)->latest()->limit(50)->get()
                ->map(fn ($a) => $this->adJson($a, $brand))->values(),
        ]);
    }

    public function feed(Request $r)
    {
        $uid = $r->user()->id;
        $loc = MarketViewerLocation::where('user_id', $uid)->first();

        if (! $loc) {
            return response()->json(['ads' => [], 'needs_location' => true]);
        }

        $ads = MarketAd::where('status', 'active')
            ->where('starts_at', '<=', now())
            ->where('ends_at', '>', now())
            ->where('user_id', '!=', $uid)
            ->whereJsonContains('states', $loc->state)
            ->latest()
            ->limit(40)
            ->get()
            ->filter(function ($a) use ($loc) {
                if (empty($a->lgas)) {
                    return true; // whole state
                }
                if (! $loc->lga) {
                    return false;
                }
                return collect($a->lgas)
                    ->map(fn ($l) => Str::lower(trim($l)))
                    ->contains(Str::lower(trim($loc->lga)));
            })
            ->take(20)
            ->values();

        $brands = MarketBrand::whereIn('user_id', $ads->pluck('user_id')->unique())->get()->keyBy('user_id');

        return response()->json([
            'ads'            => $ads->map(fn ($a) => $this->adJson($a, $brands->get($a->user_id)))->values(),
            'needs_location' => false,
        ]);
    }

    // ───────────────────────── viewer location ─────────────────────────

    public function setViewerLocation(Request $r)
    {
        $data = $r->validate([
            'state' => ['required', Rule::in(config('market.states'))],
            'lga'   => 'nullable|string|max:60',
        ]);

        MarketViewerLocation::updateOrCreate(
            ['user_id' => $r->user()->id],
            ['state' => $data['state'], 'lga' => $data['lga'] ?? null]
        );

        return response()->json(['ok' => true]);
    }

    // ───────────────────────── helpers ─────────────────────────

    private function wallet(int $uid): MarketWallet
    {
        return MarketWallet::firstOrCreate(['user_id' => $uid], ['balance' => 0]);
    }

    private function cost(array $states, int $hours): int
    {
        $rates   = config('market.state_rates');
        $default = config('market.default_state_rate');
        $sum     = 0;

        foreach ($states as $s) {
            $sum += $rates[$s] ?? $default;
        }

        return $hours * (config('market.hourly_fee') + $sum);
    }

    /** Uploads a voice note to Cloudinary and enforces the length limit using Cloudinary's own duration. */
    private function uploadVoice(UploadedFile $file, string $folder): array
    {
        $up      = $this->cloud->upload($file, $folder, 'audio');
        $seconds = (int) ceil($up['duration']);

        if ($seconds > self::MAX_VOICE_SECONDS) {
            $this->cloud->destroy($up['public_id'], 'audio');
            abort(422, 'Voice note is too long. Keep it under 2 minutes.');
        }

        return [
            'url'       => $up['url'],
            'public_id' => $up['public_id'],
            'seconds'   => $seconds,
        ];
    }

    private function brandJson(MarketBrand $b): array
    {
        return [
            'seller_id'     => $b->user_id,
            'name'          => $b->name,
            'description'   => $b->description,
            'logo_url'      => $b->logo_url,
            'voice_url'     => $b->voice_url,
            'voice_seconds' => (int) ($b->voice_seconds ?? 0),
        ];
    }

    private function adJson(MarketAd $a, ?MarketBrand $b = null): array
    {
        $status = ($a->status === 'active' && $a->ends_at->isPast()) ? 'ended' : $a->status;

        return [
            'id'             => $a->id,
            'title'          => $a->title,
            'description'    => $a->description,
            'image_url'      => $a->image_url,
            'voice_url'      => $a->voice_url,
            'voice_seconds'  => (int) ($a->voice_seconds ?? 0),
            'shop_address'   => $a->shop_address,
            'states'         => $a->states,
            'lgas'           => $a->lgas ?? [],
            'hours'          => $a->hours,
            'cost'           => (int) $a->cost,
            'ends_at'        => $a->ends_at->toIso8601String(),
            'status'         => $status,
            'seller_id'      => $a->user_id,
            'brand_name'     => $b?->name,
            'brand_logo_url' => $b?->logo_url,
        ];
    }
}