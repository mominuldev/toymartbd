<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxBroadcastController;
use Illuminate\Support\Facades\Route;

/*
| Inbox broadcasts to recent chatters, F9 (docs/_design/10-inbox-free-replies.md §14). Read with inbox.view;
| written, tested, sent, scheduled and cancelled with marketing.send_campaigns AND inbox.reply
| (InboxBroadcastPolicy). A test, Send now and Schedule trigger sends: Idempotency-Key required (rule 17).
| 403 role matrix: tests/Feature/Inbox/BroadcastsTest.php. The runner: `toymart:inbox:broadcasts` (routes/console.php).
*/

Route::get('/inbox/broadcasts', [InboxBroadcastController::class, 'index'])->name('inbox.broadcasts.index');
Route::post('/inbox/broadcasts', [InboxBroadcastController::class, 'store'])->name('inbox.broadcasts.store');
Route::post('/inbox/broadcasts/reach', [InboxBroadcastController::class, 'reach'])->name('inbox.broadcasts.reach');
Route::get('/inbox/broadcasts/test-chats', [InboxBroadcastController::class, 'testChats'])->name('inbox.broadcasts.test-chats');
Route::get('/inbox/broadcasts/{broadcast}', [InboxBroadcastController::class, 'show'])->whereNumber('broadcast')->name('inbox.broadcasts.show');
Route::put('/inbox/broadcasts/{broadcast}', [InboxBroadcastController::class, 'update'])->whereNumber('broadcast')->name('inbox.broadcasts.update');
Route::post('/inbox/broadcasts/{broadcast}/test', [InboxBroadcastController::class, 'test'])->whereNumber('broadcast')->middleware('idempotent')->name('inbox.broadcasts.test');
Route::post('/inbox/broadcasts/{broadcast}/send', [InboxBroadcastController::class, 'send'])->whereNumber('broadcast')->middleware('idempotent')->name('inbox.broadcasts.send');
Route::post('/inbox/broadcasts/{broadcast}/schedule', [InboxBroadcastController::class, 'schedule'])->whereNumber('broadcast')->middleware('idempotent')->name('inbox.broadcasts.schedule');
Route::post('/inbox/broadcasts/{broadcast}/cancel', [InboxBroadcastController::class, 'cancel'])->whereNumber('broadcast')->name('inbox.broadcasts.cancel');
