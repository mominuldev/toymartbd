<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Redx;

use App\Domain\Fulfilment\Drivers\CourierHttpClient;
use Illuminate\Http\Client\Factory as HttpFactory;
use Throwable;

/**
 * HTTP for the RedX OpenAPI `v1.0.0-beta` (docs/_research/redx-api.md). One header on every
 * call: `API-ACCESS-TOKEN: Bearer <jwt>`. A transport failure (connection, timeout, 5xx, 429)
 * is THROWN; a 401/403 is thrown as `auth`; any other answer is returned for the caller
 * ({@see CourierHttpClient}).
 */
final readonly class RedxClient extends CourierHttpClient
{
    public function __construct(
        HttpFactory $http,
        private RedxCredentials $credentials,
    ) {
        parent::__construct($http);
    }

    public function credentials(): RedxCredentials
    {
        return $this->credentials;
    }

    protected function prefix(): string
    {
        return '/v1.0.0-beta';
    }

    protected function configKey(): string
    {
        return 'redx';
    }

    protected function host(): string
    {
        return $this->credentials->host();
    }

    protected function headers(): array
    {
        return ['API-ACCESS-TOKEN' => 'Bearer '.$this->credentials->apiToken];
    }

    protected function transportFailure(string $operation, ?int $status = null, ?Throwable $previous = null): RedxException
    {
        return RedxException::transport($operation, $status, $previous);
    }

    protected function authFailure(string $operation): RedxException
    {
        return RedxException::auth($operation);
    }
}
