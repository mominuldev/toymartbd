<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

/**
 * What live chat keeps about where a visitor is and came from — and what it refuses to keep.
 *
 *  - path: the path only. Everything from `?` or `#` on is dropped, so a query string (which can
 *    carry a phone, an order number or a tracking id) is never stored;
 *  - source: a short label — the `utm_source` when the page has one, else the referrer's site
 *    (`google`, `facebook`, … or its bare host), else `direct`. Never the referrer URL;
 *  - device: mobile, tablet or desktop from the user agent; the agent itself is not stored.
 */
final class VisitorContext
{
    /** Referrer hosts we name by their site rather than their host. */
    private const array SITES = [
        'google' => 'google', 'facebook' => 'facebook', 'fb' => 'facebook', 'instagram' => 'instagram',
        'youtube' => 'youtube', 'whatsapp' => 'whatsapp', 'messenger' => 'messenger', 'bing' => 'bing',
        'tiktok' => 'tiktok', 'duckduckgo' => 'duckduckgo', 'yahoo' => 'yahoo', 't' => 'twitter', 'twitter' => 'twitter', 'x' => 'twitter',
    ];

    /** "/products/gym-mat?phone=017…#reviews" → "/products/gym-mat"; null when it is not a path. */
    public static function path(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $path = preg_split('/[?#]/', trim($raw), 2)[0] ?? '';
        $path = preg_replace('/[\x00-\x1F\x7F\s]+/u', '', $path) ?? '';
        if ($path === '' || $path[0] !== '/' || str_starts_with($path, '//')) {
            return null;
        }

        return mb_substr($path, 0, 255);
    }

    /**
     * The source label for this visit. `$ownHosts` are the store's own hosts: moving between our
     * own pages is not a new source (null = keep the current one).
     *
     * @param  list<string>  $ownHosts
     */
    public static function source(?string $referrer, ?string $utmSource, array $ownHosts = []): ?string
    {
        if ($utmSource !== null && preg_match('/^[A-Za-z0-9._-]{1,40}$/', trim($utmSource)) === 1) {
            return strtolower(trim($utmSource));
        }
        if ($referrer === null || trim($referrer) === '') {
            return 'direct';
        }
        $host = parse_url(trim($referrer), PHP_URL_HOST);
        if (! is_string($host) || $host === '') {
            return 'direct';
        }
        $host = strtolower($host);
        if (in_array($host, $ownHosts, true)) {
            return null;
        }
        $labels = explode('.', preg_replace('/^(www|m|l|lm|mobile)\./', '', $host) ?? $host);
        foreach ($labels as $label) {
            if (isset(self::SITES[$label]) && ($label !== 't' || $host === 't.co') && ($label !== 'x' || $host === 'x.com')) {
                return self::SITES[$label];
            }
        }

        return mb_substr(preg_replace('/^www\./', '', $host) ?? $host, 0, 40);
    }

    public static function device(?string $userAgent): ?string
    {
        if ($userAgent === null || trim($userAgent) === '') {
            return null;
        }

        return match (true) {
            preg_match('/iPad|Tablet|PlayBook|Silk|Android(?!.*Mobile)/i', $userAgent) === 1 => 'tablet',
            preg_match('/Mobi|iPhone|iPod|Android|Opera Mini|IEMobile/i', $userAgent) === 1 => 'mobile',
            default => 'desktop',
        };
    }
}
