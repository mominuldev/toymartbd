<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Redx;

use App\Domain\Fulfilment\Contracts\ReportsUncertainBooking;
use RuntimeException;
use Throwable;

/**
 * A RedX call that did not produce a definite answer. Thrown (never returned) so the calling
 * job can retry and the circuit breaker can count it. Messages never carry the token or a
 * request body (rule 20). `malformed` on create is an uncertain booking: never re-posted.
 */
final class RedxException extends RuntimeException implements ReportsUncertainBooking
{
    public const string TRANSPORT = 'transport';

    public const string AUTH = 'auth';

    public const string MALFORMED = 'malformed';

    public const string NOT_FOUND = 'not_found';

    public const string NOT_CONFIGURED = 'not_configured';

    public const string UNKNOWN_STATUS = 'unknown_status';

    public const string UNMAPPED = 'location_unmapped';

    public function __construct(string $message, public readonly string $reason, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }

    public function bookingMayHaveSucceeded(): bool
    {
        return $this->reason === self::MALFORMED;
    }

    public static function transport(string $operation, ?int $status = null, ?Throwable $previous = null): self
    {
        $detail = $status === null ? ($previous === null ? 'no response' : class_basename($previous)) : 'HTTP '.$status;

        return new self("RedX {$operation} failed in transport ({$detail}).", self::TRANSPORT, $previous);
    }

    public static function auth(string $operation): self
    {
        return new self("RedX refused our API token ({$operation}).", self::AUTH);
    }

    public static function malformed(string $operation): self
    {
        return new self("RedX {$operation} returned a response we could not read.", self::MALFORMED);
    }

    public static function notFound(string $id): self
    {
        return new self("RedX has no parcel {$id}.", self::NOT_FOUND);
    }

    public static function notConfigured(): self
    {
        return new self('RedX is not configured: no API token on the provider row.', self::NOT_CONFIGURED);
    }

    public static function unknownStatus(string $raw): self
    {
        return new self("RedX reported a status we do not know: \"{$raw}\". Add it to RedxGateway::statusMap().", self::UNKNOWN_STATUS);
    }

    public static function unmapped(): self
    {
        return new self('This address has no mapped RedX delivery area. Map it under Shipments → Location mapping; we never guess an area.', self::UNMAPPED);
    }
}
