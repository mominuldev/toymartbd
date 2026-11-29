<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxCommentController;
use Illuminate\Support\Facades\Route;

/*
| Facebook Page comments, F6 (docs/_design/10-inbox-free-replies.md §13). Read inbox.view; act on a
| comment and "Fix product" with inbox.reply; the comment rules are written with
| inbox.manage_saved_replies (InboxCommentPolicy). 403 role matrix: tests/Feature/Inbox/CommentsTest.php.
| Comments arrive on the Messenger webhook (Page `feed` field), verified before anything is read.
*/

Route::get('/inbox/comments', [InboxCommentController::class, 'index'])->name('inbox.comments.index');
Route::get('/inbox/comments/settings', [InboxCommentController::class, 'settings'])->name('inbox.comments.settings.show');
Route::put('/inbox/comments/settings', [InboxCommentController::class, 'updateSettings'])->name('inbox.comments.settings.update');
Route::post('/inbox/comments/{comment}/done', [InboxCommentController::class, 'done'])->whereNumber('comment')->name('inbox.comments.done');
Route::post('/inbox/comments/{comment}/reply', [InboxCommentController::class, 'reply'])->whereNumber('comment')->middleware('throttle:60,1')->name('inbox.comments.reply');
Route::post('/inbox/comments/{comment}/hide', [InboxCommentController::class, 'hide'])->whereNumber('comment')->name('inbox.comments.hide');
Route::post('/inbox/comments/{comment}/unhide', [InboxCommentController::class, 'unhide'])->whereNumber('comment')->name('inbox.comments.unhide');
Route::delete('/inbox/comments/{comment}', [InboxCommentController::class, 'destroy'])->whereNumber('comment')->name('inbox.comments.destroy');
Route::put('/inbox/comment-posts/{post}/product', [InboxCommentController::class, 'product'])->whereNumber('post')->name('inbox.comment-posts.product');
