<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Carrybee;

use App\Domain\Fulfilment\Contracts\ReportsUncertainBooking;
use RuntimeException;
use Throwable;

/**
 * A Carrybee call that did not produce a definite answer. Thrown (never returned) so the
 * calling job can retry and the circuit breaker can count it (CourierGateway contract).
 * Messages never carry a credential or a request body (rule 20).
 *
 * `malformed` is an uncertain booking: a 2xx whose body we cannot read may still have
 * created the consignment, so the booking job must resolve it through
 * `statusByMerchantRef()` / the webhook rather than re-posting.
 */
final class CarrybeeException extends RuntimeException implements ReportsUncertainBooking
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

        return new self("Carrybee {$operation} failed in transport ({$detail}).", self::TRANSPORT, $previous);
    }

    public static function auth(string $operation): self
    {
        return new self("Carrybee refused our credentials ({$operation}).", self::AUTH);
    }

    public static function malformed(string $operation): self
    {
        return new self("Carrybee {$operation} returned a response we could not read.", self::MALFORMED);
    }

    public static function notFound(string $id): self
    {
        return new self("Carrybee has no consignment {$id}.", self::NOT_FOUND);
    }

    public static function notConfigured(): self
    {
        return new self('Carrybee is not configured: no Client-ID / Client-Secret / Client-Context on the provider row.', self::NOT_CONFIGURED);
    }

    public static function unknownStatus(string $raw): self
    {
        return new self("Carrybee reported a status we do not know: \"{$raw}\". Add it to CarrybeeGateway::statusMap().", self::UNKNOWN_STATUS);
    }

    public static function unmapped(): self
    {
        return new self('This address has no mapped Carrybee city and zone. Map it under Shipments → Location mapping; we never guess a zone.', self::UNMAPPED);
    }
}
