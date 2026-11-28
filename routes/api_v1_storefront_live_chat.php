<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Storefront\LiveChatController;
use App\Http\Middleware\EnsureLiveChatAvailable;
use Illuminate\Support\Facades\Route;
use Laravel\Sanctum\Http\Middleware\CheckAbilities;

/*
|--------------------------------------------------------------------------
| Live chat — the storefront widget (owner decisions 2026-11-28/29) — docs/api/live-chat.md
|--------------------------------------------------------------------------
| Required from routes/api_v1_storefront.php; names are prefixed api.v1.storefront. Only the Next.js
| server calls these, with its storefront token (rule 28). The visitor's chat token is forwarded as
| `X-Chat-Session`, the browser Origin as `X-Visitor-Origin`, the IP as `X-Forwarded-For`.
| Every route but the config is guarded by EnsureLiveChatAvailable (switched on + allowed Origin)
| and limited per visitor session and per IP (ApiServiceProvider `live-chat-*`).
*/

Route::middleware(['auth:sanctum', CheckAbilities::class.':storefront:read'])->prefix('live-chat')->name('live-chat.')->group(function (): void {
    Route::get('/config', [LiveChatController::class, 'config'])->name('config');

    Route::middleware(EnsureLiveChatAvailable::class)->group(function (): void {
        Route::post('/session', [LiveChatController::class, 'start'])->middleware('throttle:live-chat-start')->name('session.store');
        Route::put('/identity', [LiveChatController::class, 'identify'])->middleware('throttle:live-chat-identify')->name('identity.update');
        Route::post('/messages', [LiveChatController::class, 'send'])->middleware('throttle:live-chat-send')->name('messages.store');
        Route::get('/messages', [LiveChatController::class, 'messages'])->middleware('throttle:live-chat-poll')->name('messages.index');
        Route::post('/presence', [LiveChatController::class, 'presence'])->middleware('throttle:live-chat-poll')->name('presence');
        Route::post('/typing', [LiveChatController::class, 'typing'])->middleware('throttle:live-chat-poll')->name('typing');
        Route::post('/leave', [LiveChatController::class, 'leave'])->middleware('throttle:live-chat-poll')->name('leave');
        Route::post('/leave-message', [LiveChatController::class, 'leaveMessage'])->middleware('throttle:live-chat-leave-message')->name('leave-message.store');
        // Order number + phone digits (rule 22), the tracking page's own check and its limits.
        Route::post('/orders/track', [LiveChatController::class, 'trackOrder'])->middleware(['throttle:live-chat-track', 'throttle:order-track'])->name('orders.track');
    });
});
