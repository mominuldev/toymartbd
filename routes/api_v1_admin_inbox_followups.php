<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxFollowUpController;
use Illuminate\Support\Facades\Route;

/*
| Inbox follow-ups, F8 (docs/_design/10-inbox-free-replies.md §11): rule-based reminders inside Meta's
| 24-hour window. Read inbox.view; the settings are written with inbox.manage_saved_replies. 403 role
| matrix: tests/Feature/Inbox/FollowUpsTest.php. The runner: `toymart:inbox:follow-ups` (routes/console.php).
*/

Route::get('/inbox/follow-ups', [InboxFollowUpController::class, 'index'])->name('inbox.follow-ups.index');
Route::get('/inbox/follow-ups/stats', [InboxFollowUpController::class, 'stats'])->name('inbox.follow-ups.stats');
Route::get('/inbox/follow-ups/settings', [InboxFollowUpController::class, 'settings'])->name('inbox.follow-ups.settings.show');
Route::put('/inbox/follow-ups/settings', [InboxFollowUpController::class, 'update'])->name('inbox.follow-ups.settings.update');
