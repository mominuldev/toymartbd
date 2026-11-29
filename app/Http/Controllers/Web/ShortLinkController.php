<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web;

use App\Domain\Notification\Actions\ResolveShortLink;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * `GET /s/{code}`, or `GET {short domain}/{code}` once one is configured, — an SMS short link
 * (docs/api/short-links.md). Always a 302: never cached (each click is counted, and a
 * cart-restore target must not sit in a shared cache), no referrer passed on, no session
 * cookie set (the route sits outside the `web` group).
 */
final class ShortLinkController extends Controller
{
    public function __invoke(ResolveShortLink $resolve, string $code = ''): RedirectResponse
    {
        return redirect()->away($resolve->handle($code), 302)->withHeaders([
            'Cache-Control' => 'no-store, private',
            'Referrer-Policy' => 'no-referrer',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
