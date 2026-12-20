<?php

declare(strict_types=1);

namespace App\Domain\Risk\Exceptions;

use RuntimeException;
use Throwable;

/**
 * The aggregator gave no usable answer. Never a verdict on the phone and never cached: a
 * zero-parcel record would read as a clean number for the whole cache window (rule 33b).
 *
 * Reasons: `not_connected` (no key saved), `credentials_rejected` (401/403), `limit_reached`
 * (the plan's call limit is used up — 429/402 or a limit message), `provider_error` (unreachable,
 * non-2xx or an answer we cannot read).
 */
final class FraudCheckUnavailable extends RuntimeException
{
    private function __construct(public readonly string $reason, string $message, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public static function notConnected(): self
    {
        return new self('not_connected', 'No BD Courier API key is saved.');
    }

    public static function rejected(): self
    {
        return new self('credentials_rejected', 'BD Courier did not accept the API key.');
    }

    public static function limitReached(): self
    {
        return new self('limit_reached', 'The BD Courier plan has no calls left.');
    }

    public static function providerError(string $stage, ?Throwable $previous = null): self
    {
        return new self('provider_error', "BD Courier gave no usable answer ({$stage}).", $previous);
    }
}
