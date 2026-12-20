<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Services;

use App\Support\DhakaDate;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * The daily cap on failed public look-ups of one order (audit S-2, owner decision 2026-12-21).
 *
 * The per-request limiter (`order-track`) is keyed per IP + order number, so one abuser can no
 * longer lock a real customer out by spending a number-wide budget. Across IPs, this caps the
 * FAILED attempts on one order number at FAILURES_PER_DAY in 24 hours: past it, look-ups of that
 * order answer 429 until the window passes, and the order is counted for the
 * `order_tracking_abuse` business alert (Dhaka day). A correct look-up never counts.
 */
final class TrackingLookupGuard
{
    public const int FAILURES_PER_DAY = 30;

    private const int WINDOW_SECONDS = 86_400;

    public static function capped(string $orderNumber): bool
    {
        return RateLimiter::tooManyAttempts(self::key($orderNumber), self::FAILURES_PER_DAY);
    }

    /** Seconds until look-ups of a capped order are accepted again. */
    public static function retryAfter(string $orderNumber): int
    {
        return RateLimiter::availableIn(self::key($orderNumber));
    }

    public static function recordFailure(string $orderNumber): void
    {
        $attempts = RateLimiter::hit(self::key($orderNumber), self::WINDOW_SECONDS);

        if ($attempts === self::FAILURES_PER_DAY) {
            $day = DhakaDate::today();
            // Counted once per order per Dhaka day for the alert; the number is not personal data.
            if (Cache::add("order-track:capped:{$day}:".hash('sha256', $orderNumber), true, 2 * self::WINDOW_SECONDS)) {
                Cache::add("order-track:capped-count:{$day}", 0, 2 * self::WINDOW_SECONDS);
                Cache::increment("order-track:capped-count:{$day}");
            }
            Log::warning('storefront.order_track.daily_cap_reached', ['order_number' => $orderNumber, 'failures' => $attempts]);
        }
    }

    /** Orders that reached the cap on this Dhaka day (Y-m-d). */
    public static function cappedOn(string $day): int
    {
        $count = Cache::get("order-track:capped-count:{$day}", 0);

        return is_numeric($count) ? (int) $count : 0;
    }

    private static function key(string $orderNumber): string
    {
        return 'order-track-failures:'.$orderNumber;
    }
}
