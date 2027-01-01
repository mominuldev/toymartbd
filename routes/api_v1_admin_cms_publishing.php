<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Content\CmsLayoutPublishingController;
use Illuminate\Support\Facades\Route;

/*
| Section builders, page builder v2 (P10) — docs/api/cms-blocks-publishing.md: the checks before
| publishing, comparing two states and scheduled publishes. Publishing itself is in
| api_v1_admin_cms_blocks.php. Required from routes/api_v1_admin.php inside its auth:sanctum +
| EnsureActiveStaffSession group. Policies: CmsLayoutVersionPolicy, CmsLayoutSchedulePolicy;
| role matrix in tests/Feature/Content/CmsBlocks/Publishing/PublishingRoleMatrixTest.php.
*/

Route::prefix('content/home')->name('content.home.')->group(function (): void {
    Route::get('/check', [CmsLayoutPublishingController::class, 'checkHome'])->name('check');
    Route::get('/compare', [CmsLayoutPublishingController::class, 'compareHome'])->name('compare');
    Route::post('/schedule', [CmsLayoutPublishingController::class, 'scheduleHome'])->name('schedule.store');
    Route::delete('/schedule', [CmsLayoutPublishingController::class, 'cancelHome'])->name('schedule.destroy');
});

Route::prefix('content/pages/{page}/layout')->whereNumber('page')->name('content.pages.layout.')->group(function (): void {
    Route::get('/check', [CmsLayoutPublishingController::class, 'checkPage'])->name('check');
    Route::get('/compare', [CmsLayoutPublishingController::class, 'comparePage'])->name('compare');
    Route::post('/schedule', [CmsLayoutPublishingController::class, 'schedulePage'])->name('schedule.store');
    Route::delete('/schedule', [CmsLayoutPublishingController::class, 'cancelPage'])->name('schedule.destroy');
});
