<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Carrybee;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * HTTP for the Carrybee Developers API v2.0 (docs/_research/carrybee-api.md). Static
 * headers, no token exchange: `Client-ID`, `Client-Secret`, `Client-Context` on every call.
 * Shared by the gateway and the location sync.
 *
 * A transport failure (connection error, timeout, 5xx, 429) is THROWN as
 * {@see CarrybeeException}; a 401/403 is thrown as `auth` (retrying cannot fix it); any
 * other 4xx is returned for the caller to read.
 */
final readonly class CarrybeeClient
{
    private const string PREFIX = '/api/v2';

    public function __construct(
        private HttpFactory $http,
        private CarrybeeCredentials $credentials,
    ) {}

    public function credentials(): CarrybeeCredentials
    {
        return $this->credentials;
    }

    /** @param  array<string, scalar>  $query */
    public function get(string $path, string $operation, array $query = []): Response
    {
        return $this->send('GET', $path, $query, $operation);
    }

    /** @param  array<int|string, mixed>  $body */
    public function post(string $path, array $body, string $operation): Response
    {
        return $this->send('POST', $path, $body, $operation);
    }

    /** @param  array<int|string, mixed>  $data */
    private function send(string $method, string $path, array $data, string $operation): Response
    {
        try {
            $request = $this->request();
            $response = $method === 'GET'
                ? $request->get(self::PREFIX.$path, $data)
                : $request->post(self::PREFIX.$path, $data);
        } catch (ConnectionException $e) {
            throw CarrybeeException::transport($operation, previous: $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw CarrybeeException::transport($operation, $response->status());
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw CarrybeeException::auth($operation);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return $this->http->baseUrl($this->credentials->host())
            ->withHeaders($this->credentials->headers())
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('couriers.carrybee.timeout', 20))
            ->connectTimeout((int) config('couriers.carrybee.connect_timeout', 5));
    }
}
