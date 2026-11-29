<?php

declare(strict_types=1);

use App\Domain\Notification\Support\ShortLinkBase;
use App\Http\Controllers\Web\ShortLinkController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SMS short links (docs/api/short-links.md)
|--------------------------------------------------------------------------
|
| `{short domain}/{code}` → a 302 to the storefront. Resolved here because the links live in
| Laravel: one hop, no storefront release. Outside the `web` group — no session, no cookies.
|
| `/s/{code}` always answers, so links already sent keep working if shortening is turned off.
|
| DANGER: Laravel matches domain routes BEFORE every route without a domain, whatever the
| registration order. Two guards keep the bare route off `/up`, `/admin`, `/api/...`:
|  1. it exists only on a dedicated domain, never a host in ShortLinkBase::servedHosts();
|  2. it matches only a 10-character code (no 0, 1, i, l, o) or an order number, so even a host
|     alias the config does not know keeps its routes.
|
| The limit has its own bucket and is generous: mobile operators put many customers behind one
| IP, and a code is ~49.5 bits, so guessing stays hopeless.
*/

Route::middleware('throttle:240,1,short-link')->group(function (): void {
    Route::get('/s/{code}', ShortLinkController::class)
        ->where('code', '[A-Za-z0-9-]{1,32}')
        ->name('short-link');

    $host = ShortLinkBase::dedicatedHost();
    if ($host !== null) {
        Route::domain($host)->group(function (): void {
            // The bare domain opens the shop; without this, web.php's `/` would show /admin.
            Route::get('/', ShortLinkController::class)->name('short-link.home');
            Route::get('/{code}', ShortLinkController::class)
                ->where('code', '[2-9A-HJKMNP-Za-hjkmnp-z]{10}|[A-Za-z]{2,6}-[0-9]{2}-[0-9]{3,8}')
                ->name('short-link.domain');
        });
    }
});
