<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Ai\InboxAutoReplyController;
use App\Http\Controllers\Api\V1\Admin\Ai\InboxKnowledgeController;
use App\Http\Controllers\Api\V1\Admin\Inbox\InboxConversationController;
use Illuminate\Support\Facades\Route;

/*
| Inbox AI auto-reply, stage 1 (docs/_design/09-inbox-ai-auto-reply.md, Figma B · 45 / B · 46).
| Settings: read settings.view, write settings.manage_integrations. Per-chat controls: inbox.reply
| (ConversationPolicy::reply). 403 role matrix: tests/Feature/Ai/InboxAutoReplyTest.php.
*/

Route::get('/settings/inbox-auto-reply', [InboxAutoReplyController::class, 'show'])->name('settings.inbox-auto-reply.show');
Route::put('/settings/inbox-auto-reply', [InboxAutoReplyController::class, 'update'])->name('settings.inbox-auto-reply.update');
// Test console (dry run, never sends). Each run is a paid AI call, so it is throttled.
Route::post('/settings/inbox-auto-reply/test', [InboxAutoReplyController::class, 'test'])->middleware('throttle:20,1')->name('settings.inbox-auto-reply.test');

// Knowledge base: the owner's articles the AI answers from (KnowledgeEntryPolicy).
Route::get('/settings/inbox-auto-reply/knowledge', [InboxKnowledgeController::class, 'index'])->name('settings.inbox-auto-reply.knowledge.index');
Route::post('/settings/inbox-auto-reply/knowledge', [InboxKnowledgeController::class, 'store'])->name('settings.inbox-auto-reply.knowledge.store');
Route::put('/settings/inbox-auto-reply/knowledge/{entry}', [InboxKnowledgeController::class, 'update'])->whereNumber('entry')->name('settings.inbox-auto-reply.knowledge.update');
Route::delete('/settings/inbox-auto-reply/knowledge/{entry}', [InboxKnowledgeController::class, 'destroy'])->whereNumber('entry')->name('settings.inbox-auto-reply.knowledge.destroy');

Route::post('/inbox/conversations/{conversation}/ai', [InboxConversationController::class, 'aiMode'])->whereNumber('conversation')->name('inbox.conversations.ai');
Route::post('/inbox/conversations/{conversation}/ai/take-over', [InboxConversationController::class, 'takeOver'])->whereNumber('conversation')->name('inbox.conversations.ai.take-over');
Route::post('/inbox/conversations/{conversation}/ai/hand-back', [InboxConversationController::class, 'handBack'])->whereNumber('conversation')->name('inbox.conversations.ai.hand-back');
