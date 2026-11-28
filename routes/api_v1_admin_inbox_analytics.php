<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Inbox\InboxAnalyticsController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Inbox analytics (F10, docs/_design/10-inbox-free-replies.md) — reports.view
|--------------------------------------------------------------------------
| Required from routes/api_v1_admin.php inside its auth:sanctum + EnsureActiveStaffSession
| + EnsureTwoFactorEnrolled group; names are prefixed api.v1.admin. 403 role-matrix test:
| tests/Feature/Inbox/InboxAnalyticsTest.php.
*/

Route::get('/inbox/analytics', [InboxAnalyticsController::class, 'index'])->name('inbox.analytics');
