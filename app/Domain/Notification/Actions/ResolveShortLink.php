<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Models\ShortLink;
use App\Domain\Notification\Services\SmsLinkShortener;
use App\Support\StorefrontUrl;
use Illuminate\Support\Facades\Log;

/**
 * Resolves a short link (`GET tmbd.co/{code}`) to where it points and counts the click.
 *
 *  - A live code → its storefront target; `clicks`, `first_clicked_at` and `last_clicked_at`
 *    are bumped by one atomic UPDATE. The log line carries the link id and purpose only — never
 *    the code (a cart-restore code is a capability), the target, the IP or the user agent (rule 20).
 *  - An order number (`TMB-26-00482`, the pre-short-link form `tmbd.co/{number}` that order SMS
 *    and Inbox tracking replies used) → the tracking page with the number pre-filled. The page
 *    still asks for the phone digits (rule 22): neither form ever shows an order by itself.
 *  - Anything else — unknown, expired, pruned → the storefront home, never an error page.
 */
final readonly class ResolveShortLink
{
    private const string ORDER_NUMBER = '/^[A-Z]{2,6}-\d{2}-\d{3,8}$/';

    public function handle(string $code): string
    {
        $lower = strtolower($code);
        if (ShortLink::looksLikeCode($lower)) {
            $link = ShortLink::query()->where('code', $lower)->where('expires_at', '>', now())->first();
            if ($link !== null && SmsLinkShortener::isFirstParty($link->target)) {
                $now = now();
                ShortLink::query()->whereKey($link->id)->increment('clicks', 1, ['last_clicked_at' => $now]);
                ShortLink::query()->whereKey($link->id)->whereNull('first_clicked_at')->update(['first_clicked_at' => $now]);
                Log::info('short_link.clicked', ['short_link_id' => $link->id, 'purpose' => $link->purpose->value]);

                return $link->target;
            }
        }

        $upper = strtoupper($code);
        if (preg_match(self::ORDER_NUMBER, $upper) === 1) {
            return self::trackUrl($upper, 'bn');
        }

        return StorefrontUrl::url(self::storefront(), StorefrontUrl::DEFAULT_LOCALE, '/');
    }

    /**
     * `/track?number={number}&code={code}` (the parameters the storefront's track page reads) in
     * the customer's language. The tracking code (audit S-2) rides in the link sent to the
     * customer's own phone; the page still asks for the phone digits (rule 22), never in the URL.
     */
    public static function trackUrl(string $orderNumber, string $locale, ?string $trackingCode = null): string
    {
        $query = 'number='.rawurlencode($orderNumber).($trackingCode !== null && $trackingCode !== '' ? '&code='.rawurlencode($trackingCode) : '');

        return StorefrontUrl::url(self::storefront(), $locale, '/track?'.$query);
    }

    public static function storefront(): string
    {
        $base = config('services.storefront.url') ?: config('cart_recovery.storefront_url', 'https://smartjunior.com.bd');

        return is_string($base) && $base !== '' ? $base : 'https://smartjunior.com.bd';
    }
}
