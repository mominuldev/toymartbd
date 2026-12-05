<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Redx;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;

/**
 * HTTP for the RedX OpenAPI `v1.0.0-beta` (docs/_research/redx-api.md). One header on every
 * call: `API-ACCESS-TOKEN: Bearer <jwt>`. A transport failure (connection, timeout, 5xx, 429)
 * is THROWN; a 401/403 is thrown as `auth`; any other answer is returned for the caller.
 */
final readonly class RedxClient
{
    private const string PREFIX = '/v1.0.0-beta';

    public function __construct(
        private HttpFactory $http,
        private RedxCredentials $credentials,
    ) {}

    public function credentials(): RedxCredentials
    {
        return $this->credentials;
    }

    /** @param  array<string, scalar>  $query */
    public function get(string $path, string $operation, array $query = []): Response
    {
        return $this->send('GET', $path, $query, $operation);
    }

    /** @param  array<string, mixed>  $body */
    public function post(string $path, array $body, string $operation): Response
    {
        return $this->send('POST', $path, $body, $operation);
    }

    /** @param  array<string, mixed>  $data */
    private function send(string $method, string $path, array $data, string $operation): Response
    {
        try {
            $request = $this->request();
            $response = $method === 'GET'
                ? $request->get(self::PREFIX.$path, $data)
                : $request->post(self::PREFIX.$path, $data);
        } catch (ConnectionException $e) {
            throw RedxException::transport($operation, previous: $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw RedxException::transport($operation, $response->status());
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw RedxException::auth($operation);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return $this->http->baseUrl($this->credentials->host())
            ->withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.$this->credentials->apiToken])
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('couriers.redx.timeout', 20))
            ->connectTimeout((int) config('couriers.redx.connect_timeout', 5));
    }
}
