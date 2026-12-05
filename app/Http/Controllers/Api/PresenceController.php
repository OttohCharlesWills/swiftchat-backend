<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Block;
use App\Models\Chat;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Online / last seen, "N online" in groups, typing, blocking.
 *
 * Nothing here needs Pusher: the app sends a heartbeat every 30 seconds and
 * asks /chats/{id}/presence every 2 seconds while a chat is open. Typing is
 * kept in the cache for a few seconds, so it disappears by itself.
 */
class PresenceController extends Controller
{
    // Seen within this many seconds = "online" (the app beats every 30s).
    private const ONLINE_SECONDS = 45;

    // A "typing" signal lives this long (the app repeats it every 3s).
    private const TYPING_SECONDS = 6;

    // ============================================================
    // HEARTBEAT
    // ============================================================

    public function heartbeat(Request $request)
    {
        DB::table('users')
            ->where('id', $request->user()->id)
            ->update(['last_seen_at' => now()]);

        return response()->json(['ok' => true]);
    }

    // ============================================================
    // PRESENCE OF ONE CHAT
    // ============================================================

    public function presence(Request $request, $chatId)
    {
        $chat = Chat::findOrFail($chatId);

        $this->authorizeParticipant($request, $chat);

        $me = (int) $request->user()->id;
        $isGroup = ($chat->type ?? 'private') === 'group';

        $memberIds = $chat->participants()
            ->pluck('user_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $onlineSince = now()->subSeconds(self::ONLINE_SECONDS);

        // ---------------- GROUP ----------------
        if ($isGroup) {
            $online = DB::table('users')
                ->whereIn('id', $memberIds)
                ->where('last_seen_at', '>=', $onlineSince)
                ->count();

            return response()->json([
                'is_group' => true,
                'member_count' => count($memberIds),
                'online_count' => $online,
                'typing' => $this->typingUsers($chat->id, $memberIds, $me),
            ]);
        }

        // ---------------- PRIVATE ----------------
        $otherId = collect($memberIds)->first(fn ($id) => $id !== $me);

        // Your own "Saved messages" chat.
        if (!$otherId) {
            return response()->json(['is_group' => false, 'hidden' => true]);
        }

        $blockedByMe = Block::between($me, $otherId);
        $blockedMe = Block::between($otherId, $me);

        $other = DB::table('users')
            ->where('id', $otherId)
            ->first(['last_seen_at', 'show_last_seen']);

        $mineVisible = (bool) (DB::table('users')
            ->where('id', $me)
            ->value('show_last_seen') ?? true);

        $theirsVisible = $other ? (bool) ($other->show_last_seen ?? true) : false;

        // If you hide YOUR last seen you cannot see theirs either (same rule
        // as WhatsApp). Blocked people never see it, and you don't see it of
        // someone you blocked.
        $hidden = $blockedByMe
            || $blockedMe
            || !$mineVisible
            || !$theirsVisible
            || !$other
            || empty($other->last_seen_at);

        $seen = (!$hidden) ? Carbon::parse($other->last_seen_at) : null;

        $typing = ($blockedByMe || $blockedMe)
            ? []
            : $this->typingUsers($chat->id, [$otherId], $me);

        return response()->json([
            'is_group' => false,
            'hidden' => $hidden,
            'online' => $seen ? $seen->greaterThanOrEqualTo($onlineSince) : false,
            'last_seen_at' => $seen?->toISOString(),
            'typing' => $typing,
            'blocked_by_me' => $blockedByMe,
            'blocked_me' => $blockedMe,
        ]);
    }

    // ============================================================
    // TYPING
    // ============================================================

    /** POST /chats/{chatId}/typing   { "typing": true|false } */
    public function typing(Request $request, $chatId)
    {
        $chat = Chat::findOrFail($chatId);

        $this->authorizeParticipant($request, $chat);

        $me = (int) $request->user()->id;
        $key = "typing:{$chat->id}:{$me}";

        if (!$request->boolean('typing')) {
            Cache::forget($key);

            return response()->json(['ok' => true]);
        }

        // Blocked people never see that you are typing.
        if (($chat->type ?? 'private') !== 'group') {
            $otherId = $chat->participants()
                ->where('user_id', '!=', $me)
                ->value('user_id');

            if ($otherId && Block::either($me, (int) $otherId)) {
                return response()->json(['ok' => true]);
            }
        }

        Cache::put($key, true, now()->addSeconds(self::TYPING_SECONDS));

        return response()->json(['ok' => true]);
    }

    private function typingUsers(int $chatId, array $userIds, int $me): array
    {
        $typingIds = [];

        foreach ($userIds as $id) {
            if ((int) $id === $me) {
                continue;
            }

            if (Cache::has("typing:{$chatId}:{$id}")) {
                $typingIds[] = (int) $id;
            }
        }

        if (!$typingIds) {
            return [];
        }

        // The app shows the name the user saved the contact as (or the
        // number), so the phone number is sent too.
        return DB::table('users')
            ->whereIn('id', $typingIds)
            ->get(['id', 'name', 'phone_number'])
            ->map(fn ($u) => [
                'id' => (int) $u->id,
                'name' => $u->name,
                'phone_number' => $u->phone_number,
            ])
            ->all();
    }

    // ============================================================
    // BLOCKING
    // ============================================================

    /** GET /blocks  ->  { blocked_user_ids: [3, 8] } */
    public function blocked(Request $request)
    {
        $ids = Block::where('blocker_id', $request->user()->id)
            ->pluck('blocked_id')
            ->map(fn ($id) => (int) $id)
            ->values();

        return response()->json(['blocked_user_ids' => $ids]);
    }

    /** POST /users/{userId}/block */
    public function block(Request $request, $userId)
    {
        $me = (int) $request->user()->id;
        $userId = (int) $userId;

        if ($userId === $me) {
            return response()->json(['message' => 'You cannot block yourself.'], 422);
        }

        if (!DB::table('users')->where('id', $userId)->exists()) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        Block::firstOrCreate([
            'blocker_id' => $me,
            'blocked_id' => $userId,
        ]);

        return response()->json(['blocked' => true]);
    }

    /** POST /users/{userId}/unblock */
    public function unblock(Request $request, $userId)
    {
        Block::where('blocker_id', $request->user()->id)
            ->where('blocked_id', (int) $userId)
            ->delete();

        return response()->json(['blocked' => false]);
    }

    // ============================================================
    // PRIVACY: who can see my last seen
    // ============================================================

    /** GET /settings/last-seen  ->  { show_last_seen: true } */
    public function getLastSeenSetting(Request $request)
    {
        $value = DB::table('users')
            ->where('id', $request->user()->id)
            ->value('show_last_seen');

        return response()->json(['show_last_seen' => (bool) ($value ?? true)]);
    }

    /** POST /settings/last-seen  { "show_last_seen": false } */
    public function setLastSeenSetting(Request $request)
    {
        $request->validate(['show_last_seen' => 'required|boolean']);

        DB::table('users')
            ->where('id', $request->user()->id)
            ->update(['show_last_seen' => $request->boolean('show_last_seen')]);

        return response()->json([
            'show_last_seen' => $request->boolean('show_last_seen'),
        ]);
    }

    // ============================================================

    private function authorizeParticipant(Request $request, Chat $chat): void
    {
        abort_unless(
            $chat->participants()->where('user_id', $request->user()->id)->exists(),
            403,
            'You are not part of this chat.'
        );
    }
}