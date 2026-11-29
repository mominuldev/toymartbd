<?php

declare(strict_types=1);

namespace App\Domain\Notification\Support;

/**
 * Where SMS short links live (config notifications.short_links.base, env
 * NOTIFICATION_SHORT_LINK_BASE). Null = shortening is OFF and every SMS carries full URLs.
 *
 * Off by default: until the owner has registered a domain and pointed it at this host, a
 * shortened link would be dead. Only two forms switch it on; anything else stays off:
 *
 *  - a dedicated short domain (`tmbd.co`): no port, no path, and not a host we already serve —
 *    Laravel matches domain routes BEFORE all others, so a bare `/{code}` there is dangerous;
 *  - `{this API's host}/s` (APP_URL's host and port), which the `/s/{code}` route answers.
 *
 * The sender and routes/short_links.php both read this, so a link is only sent if it resolves.
 */
final class ShortLinkBase
{
    /** The normalised prefix of a short link (`tmbd.co`, `api.example.com/s`), or null when off. */
    public static function current(): ?string
    {
        $parts = self::parts();
        if ($parts === null) {
            return null;
        }
        if (self::dedicatedHost() !== null) {
            return $parts['scheme'].$parts['host'];
        }

        $app = parse_url(self::string(config('app.url')));
        $sameOrigin = is_array($app)
            && strtolower($app['host'] ?? '') === $parts['host']
            && ($app['port'] ?? null) === $parts['port'];

        return $sameOrigin && $parts['path'] === '/s'
            ? $parts['scheme'].$parts['host'].($parts['port'] === null ? '' : ':'.$parts['port']).'/s'
            : null;
    }

    /** The short domain that gets the bare `/{code}` route, or null when there is none. */
    public static function dedicatedHost(): ?string
    {
        $parts = self::parts();

        return $parts !== null && $parts['port'] === null && $parts['path'] === ''
            && str_contains($parts['host'], '.')
            && ! in_array($parts['host'], self::servedHosts(), true)
                ? $parts['host']
                : null;
    }

    /**
     * Hosts that already serve the API, admin, media or storefront (each also with `www.`).
     *
     * @return list<string>
     */
    public static function servedHosts(): array
    {
        $stateful = config('sanctum.stateful', []);
        $origins = [
            config('app.url'), config('services.storefront.url'), config('cart_recovery.storefront_url'),
            config('notifications.store_url'), config('inbox.storefront_url'),
            config('filesystems.disks.public.url'), config('filesystems.disks.s3.url'),
            ...(is_array($stateful) ? $stateful : []),
        ];

        $hosts = [];
        foreach ($origins as $origin) {
            $origin = self::string($origin);
            $host = parse_url(str_contains($origin, '://') ? $origin : 'https://'.$origin, PHP_URL_HOST);
            if (is_string($host)) {
                $bare = preg_replace('/^www\./', '', strtolower($host)) ?? $host;
                array_push($hosts, $bare, 'www.'.$bare);
            }
        }

        return array_values(array_unique($hosts));
    }

    /** @return array{scheme: string, host: string, port: int|null, path: string}|null */
    private static function parts(): ?array
    {
        $base = trim(self::string(config('notifications.short_links.base')));
        if ($base === '') {
            return null;
        }

        $hasScheme = str_contains($base, '://');
        $url = parse_url($hasScheme ? $base : 'https://'.$base);
        if (! is_array($url) || ! in_array($url['scheme'] ?? '', ['http', 'https'], true)
            || isset($url['user']) || isset($url['query']) || isset($url['fragment'])
            || preg_match('/^[a-z0-9.-]+$/i', $url['host'] ?? '') !== 1) {
            return null;
        }

        return [
            'scheme' => $hasScheme ? $url['scheme'].'://' : '',
            'host' => strtolower($url['host']),
            'port' => $url['port'] ?? null,
            'path' => rtrim($url['path'] ?? '', '/'),
        ];
    }

    private static function string(mixed $value): string
    {
        return is_string($value) ? $value : '';
    }
}
