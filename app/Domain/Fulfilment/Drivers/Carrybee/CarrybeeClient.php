<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Carrybee;

use App\Domain\Fulfilment\Drivers\CourierHttpClient;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * HTTP for the Carrybee Developers API v2.0 (docs/_research/carrybee-api.md). Static
 * headers, no token exchange: `Client-ID`, `Client-Secret`, `Client-Context` on every call.
 * Shared by the gateway and the location sync.
 *
 * A transport failure (connection error, timeout, 5xx, 429) is THROWN as
 * {@see CarrybeeException}; a 401/403 is thrown as `auth` (retrying cannot fix it); any
 * other 4xx is returned for the caller to read ({@see CourierHttpClient}).
 */
final readonly class CarrybeeClient extends CourierHttpClient
{
    public function __construct(
        HttpFactory $http,
        private CarrybeeCredentials $credentials,
    ) {
        parent::__construct($http);
    }

    public function credentials(): CarrybeeCredentials
    {
        return $this->credentials;
    }

    protected function prefix(): string
    {
        return '/api/v2';
    }

    protected function configKey(): string
    {
        return 'carrybee';
    }

    protected function host(): string
    {
        return $this->credentials->host();
    }

    protected function headers(): array
    {
        return $this->credentials->headers();
    }

    protected function transportFailure(string $operation, ?int $status = null, ?Throwable $previous = null): CarrybeeException
    {
        return CarrybeeException::transport($operation, $status, $previous);
    }

    protected function authFailure(string $operation): CarrybeeException
    {
        return CarrybeeException::auth($operation);
    }
}
