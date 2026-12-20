<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Http\Support\ShopperContext;
use Illuminate\Support\Facades\Artisan;

/** The storefront server's signed shopper IP (audit S-4) for feature tests. */
final class ShopperIp
{
    public const string SECRET = 'test-shopper-ip-secret-0123456789abcdef';

    /** Sets the shared secret and returns the real storefront server token (toymart:storefront-token). */
    public static function serverToken(): string
    {
        config(['services.storefront.shopper_ip_secret' => self::SECRET]);
        Artisan::call('toymart:storefront-token');
        $lines = array_values(array_filter(array_map('trim', explode("\n", Artisan::output()))));

        return (string) end($lines);
    }

    /** @return array<string, string> */
    public static function headers(string $ip, ?int $timestamp = null, string $secret = self::SECRET): array
    {
        $ts = (string) ($timestamp ?? time());

        return [
            ShopperContext::IP_HEADER => $ip,
            ShopperContext::TIMESTAMP_HEADER => $ts,
            ShopperContext::SIGNATURE_HEADER => ShopperContext::signature($ip, $ts, $secret),
        ];
    }
}
