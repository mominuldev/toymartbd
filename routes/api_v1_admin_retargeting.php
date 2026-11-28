<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\RetargetingController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Retargeting campaigns (Figma B · 52 / B · 53, docs/api/retargeting.md)
|--------------------------------------------------------------------------
| Read: marketing.view. Build / edit / delete a draft / test send: marketing.manage. Schedule and
| pause — the steps that let messages reach customers — marketing.send_campaigns
| (RetargetingCampaignPolicy). Every route has a 403 role-matrix test (rule 21):
| tests/Feature/Notification/RetargetingCampaignsTest.php.
*/

Route::get('/retargeting/overview', [RetargetingController::class, 'overview'])->name('retargeting.overview');
Route::get('/retargeting/options', [RetargetingController::class, 'options'])->name('retargeting.options');
Route::post('/retargeting/reach', [RetargetingController::class, 'reach'])->name('retargeting.reach');
Route::post('/retargeting/test', [RetargetingController::class, 'test'])->middleware('throttle:6,1')->name('retargeting.test');
Route::get('/retargeting/campaigns', [RetargetingController::class, 'index'])->name('retargeting.campaigns.index');
Route::post('/retargeting/campaigns', [RetargetingController::class, 'store'])->name('retargeting.campaigns.store');
Route::get('/retargeting/campaigns/{campaign}', [RetargetingController::class, 'show'])->whereNumber('campaign')->name('retargeting.campaigns.show');
Route::put('/retargeting/campaigns/{campaign}', [RetargetingController::class, 'update'])->whereNumber('campaign')->name('retargeting.campaigns.update');
Route::delete('/retargeting/campaigns/{campaign}', [RetargetingController::class, 'destroy'])->whereNumber('campaign')->name('retargeting.campaigns.destroy');
Route::post('/retargeting/campaigns/{campaign}/schedule', [RetargetingController::class, 'schedule'])->whereNumber('campaign')->name('retargeting.campaigns.schedule');
Route::post('/retargeting/campaigns/{campaign}/pause', [RetargetingController::class, 'pause'])->whereNumber('campaign')->name('retargeting.campaigns.pause');
