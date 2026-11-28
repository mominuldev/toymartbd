<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxLearningController;
use Illuminate\Support\Facades\Route;

/*
| Inbox free learning loop, F4 (docs/_design/10-inbox-free-replies.md §10). The questions no saved
| reply answered: read inbox.view, dismiss / add to a reply inbox.manage_saved_replies. One more line
| for a shared reply: inbox.manage_saved_replies. Suggested replies in the composer: inbox.reply.
| 403 role matrix: tests/Feature/Inbox/LearningTest.php.
*/

Route::get('/inbox/unanswered-questions', [InboxLearningController::class, 'index'])->name('inbox.unanswered-questions.index');
Route::post('/inbox/unanswered-questions/{unansweredQuestion}/dismiss', [InboxLearningController::class, 'dismiss'])->whereNumber('unansweredQuestion')->name('inbox.unanswered-questions.dismiss');
Route::post('/inbox/unanswered-questions/{unansweredQuestion}/add-to-reply', [InboxLearningController::class, 'addToReply'])->whereNumber('unansweredQuestion')->name('inbox.unanswered-questions.add-to-reply');
Route::post('/inbox/saved-replies/{savedReply}/triggers', [InboxLearningController::class, 'addTrigger'])->whereNumber('savedReply')->name('inbox.saved-replies.triggers.store');
Route::get('/inbox/conversations/{conversation}/saved-reply-suggestions', [InboxLearningController::class, 'suggestions'])->whereNumber('conversation')->name('inbox.conversations.saved-reply-suggestions');
