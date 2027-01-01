<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Console\Commands\IssueStorefrontToken;
use App\Models\User;
use Illuminate\Http\Request;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Who the shopper behind a storefront request is, for rate limits and the idempotency principal
 * (audit S-4 and S-8, owner decision 2026-12-21).
 *
 * Every shopper request reaches us from the Next.js server, so `$request->ip()` is the shopper
 * only when that server sits in TRUSTED_PROXIES — not something Vercel's changing egress IPs
 * allow. Instead the server signs the shopper's IP:
 *
 *     X-Shopper-IP:            203.0.113.7            (the shopper's IP, IPv4 or IPv6 text)
 *     X-Shopper-IP-Timestamp:  1766300000             (Unix seconds when the server signed it)
 *     X-Shopper-IP-Signature:  hex(HMAC-SHA256(secret, "<ip>\n<timestamp>"))
 *
 * with the shared secret STOREFRONT_SHOPPER_IP_SECRET. The IP is used only when the request
 * carries the storefront server's own bearer token (toymart:storefront-token), the timestamp is
 * within `shopper_ip_window` seconds of now, and the signature verifies; otherwise the request
 * IP, exactly as before. The secret and the signature are never logged.
 */
final class ShopperContext
{
    public const string IP_HEADER = 'X-Shopper-IP';

    public const string TIMESTAMP_HEADER = 'X-Shopper-IP-Timestamp';

    public const string SIGNATURE_HEADER = 'X-Shopper-IP-Signature';

    private const string ATTRIBUTE = 'shopper_context.ip';

    private const string SERVER_ATTRIBUTE = 'shopper_context.server';

    /** The shopper's IP: the signed one when it verifies, else the request IP. */
    public static function ip(Request $request): string
    {
        return self::verifiedIp($request) ?? (string) $request->ip();
    }

    /** The signed shopper IP, or null when absent, stale, unsigned or not from the storefront server. Memoised per request. */
    public static function verifiedIp(Request $request): ?string
    {
        if ($request->attributes->has(self::ATTRIBUTE)) {
            $memo = $request->attributes->get(self::ATTRIBUTE);

            return is_string($memo) ? $memo : null;
        }

        $ip = self::verify($request);
        $request->attributes->set(self::ATTRIBUTE, $ip ?? false);

        return $ip;
    }

    /** What the storefront server signs: `"<ip>\n<timestamp>"`. Public for tests and docs. */
    public static function signature(string $ip, int|string $timestamp, string $secret): string
    {
        return hash_hmac('sha256', $ip."\n".$timestamp, $secret);
    }

    private static function verify(Request $request): ?string
    {
        $secret = config('services.storefront.shopper_ip_secret');
        $ip = $request->headers->get(self::IP_HEADER);
        $timestamp = $request->headers->get(self::TIMESTAMP_HEADER);
        $signature = $request->headers->get(self::SIGNATURE_HEADER);

        if (! is_string($secret) || strlen($secret) < 32 || ! is_string($ip) || ! is_string($timestamp) || ! is_string($signature)) {
            return null;
        }
        if (filter_var($ip, FILTER_VALIDATE_IP) === false || preg_match('/^\d{1,12}$/', $timestamp) !== 1) {
            return null;
        }
        $window = (int) config('services.storefront.shopper_ip_window', 60);
        if (abs(time() - (int) $timestamp) > max(1, $window)) {
            return null;
        }
        if (! hash_equals(self::signature($ip, $timestamp, $secret), strtolower($signature))) {
            return null;
        }

        return self::isStorefrontServer($request) ? $ip : null;
    }

    /**
     * The bearer token is the storefront server's own (not a customer's, not staff's). Looked up
     * from the token itself rather than the auth guard, so it holds wherever it is asked (a
     * limiter, a FormRequest, middleware). Memoised per request.
     */
    public static function isStorefrontServer(Request $request): bool
    {
        if (! $request->attributes->has(self::SERVER_ATTRIBUTE)) {
            $request->attributes->set(self::SERVER_ATTRIBUTE, self::hasServerToken($request));
        }

        return $request->attributes->get(self::SERVER_ATTRIBUTE) === true;
    }

    private static function hasServerToken(Request $request): bool
    {
        $bearer = $request->bearerToken();
        if ($bearer === null || $bearer === '') {
            return false;
        }

        $token = PersonalAccessToken::findToken($bearer);
        if ($token === null || $token->name !== IssueStorefrontToken::TOKEN_NAME
            || ($token->expires_at !== null && $token->expires_at->isPast())) {
            return false;
        }
        $owner = $token->tokenable;

        return $owner instanceof User && $owner->email === IssueStorefrontToken::SERVICE_EMAIL;
    }
}
