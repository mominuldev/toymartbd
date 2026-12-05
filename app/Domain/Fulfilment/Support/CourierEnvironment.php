<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Support;

use App\Domain\Fulfilment\Models\CourierProvider;

/**
 * Test server or live, for couriers that publish a sandbox (Pathao, Carrybee, RedX — Steadfast has
 * none, rule 33a). The owner picks it on Settings › Couriers; it is stored on the provider row
 * as `settings.environment` (`sandbox` | `production`), which each driver's credentials read.
 *
 * Live takes TWO switches: the row says `production` AND the server's kill switch
 * (`couriers.{code}.sandbox`, env `PATHAO_SANDBOX` / `CARRYBEE_SANDBOX` / `REDX_SANDBOX`) is off. Either one
 * saying sandbox keeps the courier on its test server, so a half-configured switch stays safe.
 * The sandbox and live servers issue different keys: switching means pasting the matching ones.
 */
final class CourierEnvironment
{
    public const string SANDBOX = 'sandbox';

    public const string PRODUCTION = 'production';

    /** Provider code → its server-level kill-switch config key. */
    public const array SUPPORTED = [
        'pathao' => 'couriers.pathao.sandbox',
        'carrybee' => 'couriers.carrybee.sandbox',
        'redx' => 'couriers.redx.sandbox',
    ];

    public static function supports(CourierProvider $provider): bool
    {
        return isset(self::SUPPORTED[$provider->code]);
    }

    /** What the owner chose; sandbox until they choose live. Null for a courier without a sandbox. */
    public static function selected(CourierProvider $provider): ?string
    {
        if (! self::supports($provider)) {
            return null;
        }

        return ($provider->settings['environment'] ?? null) === self::PRODUCTION ? self::PRODUCTION : self::SANDBOX;
    }

    /** The server allows live calls for this courier (its kill switch is off). */
    public static function liveAllowed(CourierProvider $provider): bool
    {
        return self::supports($provider) && ! (bool) config(self::SUPPORTED[$provider->code], true);
    }

    /** Which server calls actually go to. */
    public static function isSandbox(CourierProvider $provider): bool
    {
        return self::supports($provider)
            && (self::selected($provider) !== self::PRODUCTION || ! self::liveAllowed($provider));
    }
}
