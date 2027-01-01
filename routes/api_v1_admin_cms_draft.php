<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Content\CmsLayoutDraftController;
use Illuminate\Support\Facades\Route;

/*
| Section builder: whole-draft save and editing lock — docs/api/cms-blocks-draft.md. Required from
| routes/api_v1_admin.php inside its auth:sanctum + EnsureActiveStaffSession group. All need
| content.manage; role matrix in tests/Feature/Content/CmsBlocks/Draft/DraftRoleMatrixTest.php.
*/

Route::prefix('content/home')->name('content.home.')->group(function (): void {
    Route::put('/draft', [CmsLayoutDraftController::class, 'saveHome'])->name('draft.save');
    Route::post('/lock', [CmsLayoutDraftController::class, 'lockHome'])->name('lock.store');
    Route::delete('/lock', [CmsLayoutDraftController::class, 'unlockHome'])->name('lock.destroy');
});

Route::prefix('content/pages/{page}/layout')->whereNumber('page')->name('content.pages.layout.')->group(function (): void {
    Route::put('/draft', [CmsLayoutDraftController::class, 'savePage'])->name('draft.save');
    Route::post('/lock', [CmsLayoutDraftController::class, 'lockPage'])->name('lock.store');
    Route::delete('/lock', [CmsLayoutDraftController::class, 'unlockPage'])->name('lock.destroy');
});
