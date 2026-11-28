<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\Admin\Loyalty\CustomerLoyaltyController;
use App\Http\Controllers\Api\V1\Admin\Loyalty\LoyaltyController;
use Illuminate\Support\Facades\Route;

/*
| Loyalty (Figma B · 49–51; owner decision 2026-11-28: earn only — no redemption at checkout).
| Required from routes/api_v1_admin.php inside its auth:sanctum + EnsureActiveStaffSession group.
| Read: loyalty.view. Save the program: settings.update. Adjust a balance: loyalty.adjust.
| 403 role matrix: tests/Feature/Loyalty/LoyaltyRoleMatrixTest.php.
*/

Route::get('/loyalty/overview', [LoyaltyController::class, 'overview'])->name('loyalty.overview');
Route::get('/loyalty/members', [LoyaltyController::class, 'members'])->name('loyalty.members');
Route::get('/loyalty/ledger', [LoyaltyController::class, 'ledger'])->name('loyalty.ledger');
Route::get('/loyalty/settings', [LoyaltyController::class, 'settings'])->name('loyalty.settings.show');
Route::put('/loyalty/settings', [LoyaltyController::class, 'updateSettings'])->name('loyalty.settings.update');

Route::get('/customers/{customer}/loyalty', [CustomerLoyaltyController::class, 'show'])->whereNumber('customer')->name('customers.loyalty.show');
Route::get('/customers/{customer}/loyalty/ledger', [CustomerLoyaltyController::class, 'ledger'])->whereNumber('customer')->name('customers.loyalty.ledger');
// Moves a balance, so a double submit must replay, not apply twice.
Route::post('/customers/{customer}/loyalty/adjustments', [CustomerLoyaltyController::class, 'adjust'])->whereNumber('customer')->middleware('idempotent')->name('customers.loyalty.adjustments.store');
