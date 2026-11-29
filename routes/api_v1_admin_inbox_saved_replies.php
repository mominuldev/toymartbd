<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxConversationSavedReplyController;
use App\Http\Controllers\Api\V1\Admin\Inbox\InboxSavedReplyController;
use App\Http\Controllers\Api\V1\Admin\Inbox\InboxWelcomeController;
use Illuminate\Support\Facades\Route;

/*
| Inbox saved replies, F1 (docs/_design/10-inbox-free-replies.md, Figma B · 48 / B · 49).
| Read inbox.view; write a shared reply with inbox.manage_saved_replies, a private one with
| inbox.reply (SavedReplyPolicy). The picker and send: inbox.reply. 403 role matrix:
| tests/Feature/Inbox/SavedRepliesTest.php.
*/

Route::get('/inbox/saved-replies', [InboxSavedReplyController::class, 'index'])->name('inbox.saved-replies.index');
Route::get('/inbox/saved-replies/blanks', [InboxSavedReplyController::class, 'blanks'])->name('inbox.saved-replies.blanks');
// F2: would this customer message get a free answer? Sends nothing.
Route::post('/inbox/saved-replies/match', [InboxSavedReplyController::class, 'match'])->middleware('throttle:60,1')->name('inbox.saved-replies.match');
// F1b: a voice note or video for a saved reply (multipart). Photos come from the media library.
Route::post('/inbox/saved-replies/media-files', [InboxSavedReplyController::class, 'uploadMedia'])->middleware('throttle:30,1')->name('inbox.saved-replies.media-files.store');
Route::post('/inbox/saved-replies', [InboxSavedReplyController::class, 'store'])->name('inbox.saved-replies.store');
Route::put('/inbox/saved-replies/{savedReply}', [InboxSavedReplyController::class, 'update'])->whereNumber('savedReply')->name('inbox.saved-replies.update');
Route::post('/inbox/saved-replies/{savedReply}/archive', [InboxSavedReplyController::class, 'archive'])->whereNumber('savedReply')->name('inbox.saved-replies.archive');
Route::post('/inbox/saved-replies/{savedReply}/restore', [InboxSavedReplyController::class, 'restore'])->whereNumber('savedReply')->name('inbox.saved-replies.restore');

Route::get('/inbox/conversations/{conversation}/saved-replies', [InboxConversationSavedReplyController::class, 'index'])->whereNumber('conversation')->name('inbox.conversations.saved-replies.index');
Route::post('/inbox/conversations/{conversation}/saved-replies/{savedReply}/send', [InboxConversationSavedReplyController::class, 'send'])->whereNumber('conversation')->whereNumber('savedReply')->name('inbox.conversations.saved-replies.send');

// F3: the welcome message — read inbox.view, write inbox.manage_saved_replies. Role matrix: tests/Feature/Inbox/WelcomeTest.php.
Route::get('/inbox/welcome', [InboxWelcomeController::class, 'show'])->name('inbox.welcome.show');
Route::put('/inbox/welcome', [InboxWelcomeController::class, 'update'])->name('inbox.welcome.update');
