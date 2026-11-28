<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxConversationController;
use Illuminate\Support\Facades\Route;

/*
| Inbox views, keyboard and "Not a customer", F5 (docs/_design/10-inbox-free-replies.md).
| Required from routes/api_v1_admin.php inside its authenticated staff group; names are prefixed
| api.v1.admin. Mark unread: inbox.view (like mark read). Not a customer / undo: inbox.reply.
| 403 role matrix: tests/Feature/Inbox/InboxViewsTest.php (rule 21).
*/

Route::post('/inbox/conversations/{conversation}/unread', [InboxConversationController::class, 'unread'])->whereNumber('conversation')->name('inbox.conversations.unread');
Route::post('/inbox/conversations/{conversation}/not-customer', [InboxConversationController::class, 'notCustomer'])->whereNumber('conversation')->name('inbox.conversations.not-customer.store');
Route::delete('/inbox/conversations/{conversation}/not-customer', [InboxConversationController::class, 'customerAgain'])->whereNumber('conversation')->name('inbox.conversations.not-customer.destroy');
