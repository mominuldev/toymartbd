<?php

declare(strict_types=1);

namespace App\Domain\Notification\DTOs;

use App\Domain\Notification\Enums\SmsBalanceStatus;
use Carbon\CarbonImmutable;

/**
 * The SMS account balance as the provider reported it, at `checkedAt`.
 *
 * `amount` is the provider's own figure as a decimal string. It is displayed and never
 * stored, summed, or used in any calculation: it is the provider's account and not our
 * ledger, and the unit it is in has not been confirmed against a real account yet.
 */
final readonly class SmsBalance
{
    private function __construct(
        public SmsBalanceStatus $status,
        public ?string $amount,
        public ?string $error,
        public CarbonImmutable $checkedAt,
    ) {}

    public static function available(string $amount): self
    {
        return new self(SmsBalanceStatus::Available, $amount, null, CarbonImmutable::now());
    }

    public static function unsupported(): self
    {
        return new self(SmsBalanceStatus::Unsupported, null, null, CarbonImmutable::now());
    }

    public static function notConfigured(string $error): self
    {
        return new self(SmsBalanceStatus::NotConfigured, null, $error, CarbonImmutable::now());
    }

    public static function unavailable(string $error): self
    {
        return new self(SmsBalanceStatus::Unavailable, null, $error, CarbonImmutable::now());
    }
}
