<?php

use App\Http\Controllers\Api\RegisterController;
use App\Http\Controllers\Api\LoginController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\FontController;
use App\Http\Controllers\Api\DesktopSessionController;
use App\Http\Controllers\Api\ThemeController;
use Illuminate\Support\Facades\Route;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\UnreadController;
use App\Http\Controllers\Api\MessageController;
use Illuminate\Http\Request;
use App\Http\Controllers\Api\UpdateController;
use App\Http\Controllers\Api\StickerLibraryController;
use Illuminate\Support\Facades\Broadcast;
use App\Http\Controllers\Api\StickerAdminController;
use App\Http\Controllers\Api\StickerController;
use App\Http\Middleware\EnsureStickerAdmin;
use App\Http\Controllers\Api\CallController;
use App\Http\Controllers\Api\GroupCallController;
use App\Http\Controllers\Api\GroupController;
use App\Http\Controllers\Api\FontLibraryController;
use App\Http\Controllers\Api\ScheduledMessageController;
use App\Http\Controllers\Api\MarketController;
use App\Http\Controllers\Api\PresenceController;

Route::get('/app-version', function () {
    return response()->json([
        'version' => '1.0.0',
        'version_code' => 28,
        'download_url' => 'https://wixchatweb.com/downloads/swiftchat-1.0.0+28.apk',
        'message' => 'Please update to access new features.',
    ]);
});



    Route::get('/fonts', [FontLibraryController::class, 'index'])
        ->middleware('throttle:60,1');


Route::post('/register', [RegisterController::class, 'register']);
// FIX ME: this route points at RegisterController::verifyOtp, which does
// not exist on that controller — the method is called verifyAccount().
// Either rename the method or point this route at 'verifyAccount'.
Route::post('/verify-otp', [RegisterController::class, 'verifyAccount']);
Route::post('/request-verification-code', [RegisterController::class, 'requestVerificationCode']);

Route::post('/login', [LoginController::class, 'login']);
Route::post('/verify-login-otp', [LoginController::class, 'verifyLoginOtp']);

// Public — desktop page hits these before it has any auth token
Route::get('/desktop-session/{token}/check', [DesktopSessionController::class, 'check']);
Route::post('/desktop-session/{token}/verify', [DesktopSessionController::class, 'verify']);

Route::get('/ping', fn () => response()->json(['status' => 'ok']));

// Authenticated but NOT verification-gated — a freshly registered,
// still-unverified user needs to be able to hit /me (to learn their own
// is_verified status) and /logout. If these sat behind `verified.user`,
// an unverified user could never even ask "am I verified?" without
// already being verified.
Route::middleware('auth:sanctum')->group(function () {
    Route::get('/me', function (Request $request) {
        return $request->user();
    });
    Route::post('/logout', [LoginController::class, 'logout']);

});

Route::middleware(['auth:sanctum', 'verified.user'])->group(function () {
    
    Route::post('/device-token', function (Request $request) {
        $request->validate(['token' => 'required|string']);
        $request->user()->update(['fcm_token' => $request->token]);
        return response()->json(['status' => 'ok']);
    });

    Route::post(
        '/chats/{chatId}/upload-voice',
        [MessageController::class, 'uploadVoice']
    );


    Route::get('/unread-count', [UnreadController::class, 'count']);
    Route::get('/chats/{chatId}/messages/{messageId}/media', [MessageController::class, 'mediaUrl']);
    Route::post('/chats/{chatId}/messages/{messageId}/edit', [MessageController::class, 'update']);
    Route::post('/chats/{chatId}/messages/{messageId}/reaction', [MessageController::class, 'react']);
    Route::post('/chats/{chatId}/messages/{messageId}/view-once', [MessageController::class, 'openViewOnce']);
    Route::get('/chats/{chatId}/search', [MessageController::class, 'search']);

    Route::get('/profile', [\App\Http\Controllers\Api\ProfileController::class, 'show']);
    Route::post('/profile', [\App\Http\Controllers\Api\ProfileController::class, 'update']);
    Route::get('/users/{user}', [\App\Http\Controllers\Api\ProfileController::class, 'show']);
    Route::post('/profile/avatar', [\App\Http\Controllers\Api\ProfileController::class, 'updateAvatar']);


    Route::middleware('auth:sanctum')->post('/broadcasting/auth', function (Illuminate\Http\Request $request) {
        return Broadcast::auth($request);
    });

    Route::get('/updates/mine', [UpdateController::class, 'mine']);

    Route::post('/contacts/sync', [ContactController::class, 'sync']);
    Route::get('/contacts', [ContactController::class, 'index']);
    Route::post('/contacts/{id}/favorite', [ContactController::class, 'toggleFavorite']);
    Route::post('/contacts/{id}/block', [ContactController::class, 'toggleBlock']);

    // Route::get('/fonts', [FontController::class, 'index']);
    // Route::post('/fonts/select', [FontController::class, 'select']);

    // Route::post('/desktop-session/generate', [DesktopSessionController::class, 'generate']);
    // Route::get('/desktop-session', [DesktopSessionController::class, 'index']);
    // Route::post('/desktop-session/{id}/revoke', [DesktopSessionController::class, 'revoke']);

    Route::post('/desktop-session', [DesktopSessionController::class, 'generate']);
    Route::get('/desktop-sessions', [DesktopSessionController::class, 'index']);
    Route::delete('/desktop-session/{id}', [DesktopSessionController::class, 'revoke']);

    Route::get('/themes', [ThemeController::class, 'index']);
    Route::post('/themes', [ThemeController::class, 'store']);
    Route::post('/themes/select', [ThemeController::class, 'select']);

    Route::get('/chats', [ChatController::class, 'index']);
    Route::post('/chats/private', [ChatController::class, 'startPrivate']);
    Route::post('/chats/group', [ChatController::class, 'startGroup']);
    Route::post('/chats/{chatId}/delete-conversation', [ChatController::class, 'deleteConversation']);

    // Existing message routes
    Route::get(
        '/chats/{chatId}/messages',
        [MessageController::class, 'index']
    );

    Route::post(
        '/chats/{chatId}/messages',
        [MessageController::class, 'store']
    );

    Route::post(
        '/chats/{chatId}/read',
        [MessageController::class, 'markRead']
    );

    Route::post(
        '/chats/{chatId}/messages/delivered',
        [MessageController::class, 'markDelivered']
    );

    Route::post(
        '/chats/{chatId}/upload-attachment',
        [MessageController::class, 'uploadAttachment']
    );

// Delete for me (POST alias, used by the Flutter app)
    Route::post(
        '/chats/{chatId}/messages/{messageId}/delete',
        [MessageController::class, 'destroy']
    );

    // Delete for everyone (POST alias)
    Route::post(
        '/chats/{chatId}/messages/{messageId}/delete-for-everyone',
        [MessageController::class, 'destroyForEveryone']
    );

    Route::post('/contacts/lookup', [ContactController::class, 'lookup'])
    ->middleware('throttle:30,1'); // stops people scanning numbers in bulk


    // =========================
    // UPDATES
    // =========================

    // Create / view / delete
    Route::get('/updates', [UpdateController::class, 'index']);
    Route::post('/updates', [UpdateController::class, 'store']);
    Route::get('/updates/{uuid}', [UpdateController::class, 'show']);
    Route::post('/updates/{uuid}/view', [UpdateController::class, 'view']);
    Route::delete('/updates/{uuid}', [UpdateController::class, 'destroy']);

    // SCHEDULED MESSAGES

    Route::get('/chats/{chatId}/scheduled-messages', [ScheduledMessageController::class, 'index']);
    Route::post('/chats/{chatId}/scheduled-messages', [ScheduledMessageController::class, 'store']);
    Route::post('/scheduled-messages/{id}/update', [ScheduledMessageController::class, 'update']);
    Route::post('/scheduled-messages/{id}/cancel', [ScheduledMessageController::class, 'cancel']);
    Route::post('/scheduled-messages/{id}/send-now', [ScheduledMessageController::class, 'sendNow']);

    // Reposts
    Route::post('/updates/{uuid}/repost', [UpdateController::class, 'repost']);
    Route::delete('/updates/{uuid}/repost', [UpdateController::class, 'removeRepost']);

    // Update settings
    Route::get('/updates/settings', [UpdateController::class, 'settings']);
    Route::put('/updates/settings', [UpdateController::class, 'updateSettings']);

    // Update visibility blocklist
    Route::get('/updates/blocked-contacts', [UpdateController::class, 'blockedContacts']);
    Route::post('/updates/blocked-contacts/{userId}', [UpdateController::class, 'blockContact']);
    Route::delete('/updates/blocked-contacts/{userId}', [UpdateController::class, 'unblockContact']);

    // Admin import: protected by the X-Sticker-Admin-Key header, NOT by login
    Route::post('/admin/stickers/import', [StickerAdminController::class, 'import'])
        ->middleware(EnsureStickerAdmin::class);
    
    Route::prefix('stickers')->group(function () {
        // store + packs
        Route::get('/packs', [StickerController::class, 'packs']);
        Route::get('/packs/{pack}', [StickerController::class, 'show']);
        Route::post('/packs/{pack}/install', [StickerController::class, 'install']);
        Route::delete('/packs/{pack}/install', [StickerController::class, 'uninstall']);
        Route::get('/my-packs', [StickerController::class, 'myPacks']);
        Route::get('/recent', [StickerController::class, 'recent']);
        Route::get('/search', [StickerController::class, 'search']);

        // my own stickers
        Route::post('/mine', [StickerController::class, 'storeMine'])->middleware('throttle:20,1');
        Route::delete('/mine/{sticker}', [StickerController::class, 'destroyMine']);

        // favorites + collections
        Route::get('/favorites', [StickerLibraryController::class, 'favorites']);
        Route::post('/favorites/{sticker}', [StickerLibraryController::class, 'addFavorite']);
        Route::delete('/favorites/{sticker}', [StickerLibraryController::class, 'removeFavorite']);
        Route::get('/library/{sticker}', [StickerLibraryController::class, 'library']);
        Route::get('/collections', [StickerLibraryController::class, 'collections']);
        Route::post('/collections', [StickerLibraryController::class, 'createCollection']);
        Route::delete('/collections/{collection}', [StickerLibraryController::class, 'deleteCollection']);
        Route::post('/collections/{collection}/items/{sticker}', [StickerLibraryController::class, 'addToCollection']);
        Route::delete('/collections/{collection}/items/{sticker}', [StickerLibraryController::class, 'removeFromCollection']);
    });

    Route::prefix('calls')->group(function () {
        Route::get('/', [CallController::class, 'index']);                 // history
        Route::post('/', [CallController::class, 'start'])->middleware('throttle:20,1');
        Route::get('/{call}', [CallController::class, 'show']);
        Route::post('/{call}/accept', [CallController::class, 'accept']);
        Route::post('/{call}/decline', [CallController::class, 'decline']);
        Route::post('/{call}/cancel', [CallController::class, 'cancel']);
        Route::post('/{call}/end', [CallController::class, 'end']);
        Route::post('/{call}/token', [CallController::class, 'token']);
        Route::post('/{call}/signal', [CallController::class, 'relay'])->middleware('throttle:240,1');
    });


    // ---- Joining by invite link (put these first) ----
    Route::get('/groups/join/{code}', [GroupController::class, 'previewInvite']);
    Route::post('/groups/join/{code}', [GroupController::class, 'join']);
    Route::match(['post', 'patch'], '/groups/{chat}/permissions', [GroupController::class, 'updatePermissions']);
    Route::match(['post', 'patch'], '/group/{chat}/permissions', [GroupController::class, 'updatePermissions']); // keeps the singular URL working too
        
    // ---- Groups ----
    Route::post('/groups', [GroupController::class, 'store']);
    Route::get('/groups/{chatId}', [GroupController::class, 'show'])->whereNumber('chatId');
    Route::post('/groups/{chatId}/update', [GroupController::class, 'update'])->whereNumber('chatId');
    
    // ---- Members ----
    Route::post('/groups/{chatId}/members', [GroupController::class, 'addMembers'])->whereNumber('chatId');
    Route::post('/groups/{chatId}/members/{userId}/remove', [GroupController::class, 'removeMember'])
        ->whereNumber('chatId')->whereNumber('userId');
    Route::post('/groups/{chatId}/leave', [GroupController::class, 'leave'])->whereNumber('chatId');
    
    // ---- Invite link ----
    Route::get('/groups/{chatId}/invite', [GroupController::class, 'invite'])->whereNumber('chatId');
    Route::post('/groups/{chatId}/invite/reset', [GroupController::class, 'resetInvite'])->whereNumber('chatId');
    Route::post('/groups/{chatId}/invite/enabled', [GroupController::class, 'setInviteEnabled'])->whereNumber('chatId');
    
    // ---- My setting: "Allow others to add me to groups" ----
    Route::get('/settings/privacy', [GroupController::class, 'privacy']);
    Route::post('/settings/privacy', [GroupController::class, 'updatePrivacy']);

    // Group avatar
    Route::post('/groups/{chatId}/avatar', [GroupController::class,'updateAvatar']);
    // Admin management
    Route::post('/groups/{chatId}/members/{userId}/promote', [GroupController::class,'promoteAdmin']);
    Route::post('/groups/{chatId}/members/{userId}/demote', [GroupController::class,'demoteAdmin']);
    // Transfer ownership
    Route::post('/groups/{chatId}/transfer-ownership', [GroupController::class,'transferOwnership']);



// GROUP CALLSS

Route::get('/chats/{chatId}/group-call', [GroupCallController::class, 'activeForChat']);
Route::post('/group-calls', [GroupCallController::class, 'start']);
Route::get('/group-calls/{call}', [GroupCallController::class, 'show']);
Route::post('/group-calls/{call}/join', [GroupCallController::class, 'join']);
Route::post('/group-calls/{call}/decline', [GroupCallController::class, 'decline']);
Route::post('/group-calls/{call}/leave', [GroupCallController::class, 'leave']);
Route::post('/group-calls/{call}/signal', [GroupCallController::class, 'signal']);
Route::post('/group-calls/{call}/ring', [GroupCallController::class, 'ring']);





// MARKET ROUTES
Route::prefix('market')->group(function () {
    Route::get('config', [MarketController::class, 'config']);
    Route::get('status', [MarketController::class, 'status']);
    Route::post('store/activate', [MarketController::class, 'activate']);
    Route::post('store/deactivate', [MarketController::class, 'deactivate']);

    Route::post('brand', [MarketController::class, 'saveBrand']);
    Route::get('brands/{user}', [MarketController::class, 'brand'])->whereNumber('user');

    Route::get('wallet', [MarketController::class, 'walletInfo']);
    Route::post('wallet/deposit', [MarketController::class, 'depositInit']);
    Route::post('wallet/verify', [MarketController::class, 'depositVerify']);

    Route::post('ads', [MarketController::class, 'createAd']);
    Route::get('ads/mine', [MarketController::class, 'myAds']);
    Route::get('ads/feed', [MarketController::class, 'feed']);

    Route::post('viewer-location', [MarketController::class, 'setViewerLocation']);
});

// ROUTE FOR MARKETPLACE
Route::post('/presence/heartbeat', [PresenceController::class, 'heartbeat']);
Route::get('/chats/{chatId}/presence', [PresenceController::class, 'presence']);
Route::post('/chats/{chatId}/typing', [PresenceController::class, 'typing']);

Route::get('/blocks', [PresenceController::class, 'blocked']);
Route::post('/users/{userId}/block', [PresenceController::class, 'block']);
Route::post('/users/{userId}/unblock', [PresenceController::class, 'unblock']);

Route::get('/settings/last-seen', [PresenceController::class, 'getLastSeenSetting']);
Route::post('/settings/last-seen', [PresenceController::class, 'setLastSeenSetting']);
});

