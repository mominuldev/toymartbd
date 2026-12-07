<?php

declare(strict_types=1);

namespace App\Domain\Notification\Queries;

use App\Domain\Notification\Contracts\SmsBalanceSource;
use App\Domain\Notification\DTOs\SmsBalance;
use App\Domain\Notification\Services\SmsDrivers;

/**
 * The configured SMS driver's account balance, read live from the provider (Admin →
 * Integrations → Messaging). A driver without a balance API reports `unsupported`.
 *
 * External HTTP: never call this inside a database transaction (rule 4). Nothing is stored.
 */
final readonly class SmsAccountBalance
{
    public function __construct(private SmsDrivers $drivers) {}

    public function driver(): string
    {
        return $this->drivers->name();
    }

    public function get(): SmsBalance
    {
        $driver = $this->drivers->driver();

        return $driver instanceof SmsBalanceSource ? $driver->balance() : SmsBalance::unsupported();
    }
}
