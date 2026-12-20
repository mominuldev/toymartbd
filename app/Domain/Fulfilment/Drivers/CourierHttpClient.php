<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use RuntimeException;
use Throwable;

/**
 * The shared HTTP of a courier with static per-call headers and no token exchange — RedX and
 * Carrybee (AUDIT A-15). A transport failure (connection error, timeout, 5xx, 429) is THROWN
 * as the driver's own exception, so a booking job retries it; a 401/403 is thrown as `auth`
 * (retrying cannot fix it); any other answer is returned for the caller to read.
 *
 * Pathao (an OAuth token flow, where a 400 `verify-auth-token` is also an auth failure) and
 * Steadfast (a non-JSON body is a transport failure too, and its own timeout key) keep their
 * own request code: folding them in here would change what they retry.
 */
abstract readonly class CourierHttpClient
{
    public function __construct(protected HttpFactory $http) {}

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

    /** The API version prefix on every path, e.g. `/api/v2`. */
    abstract protected function prefix(): string;

    /** The provider's key under `config('couriers.*')`, for its timeouts. */
    abstract protected function configKey(): string;

    abstract protected function host(): string;

    /** @return array<string, string> */
    abstract protected function headers(): array;

    abstract protected function transportFailure(string $operation, ?int $status = null, ?Throwable $previous = null): RuntimeException;

    abstract protected function authFailure(string $operation): RuntimeException;

    /** @param  array<int|string, mixed>  $data */
    private function send(string $method, string $path, array $data, string $operation): Response
    {
        try {
            $request = $this->request();
            $response = $method === 'GET'
                ? $request->get($this->prefix().$path, $data)
                : $request->post($this->prefix().$path, $data);
        } catch (ConnectionException $e) {
            throw $this->transportFailure($operation, previous: $e);
        }

        if ($response->serverError() || $response->status() === 429) {
            throw $this->transportFailure($operation, $response->status());
        }
        if ($response->status() === 401 || $response->status() === 403) {
            throw $this->authFailure($operation);
        }

        return $response;
    }

    private function request(): PendingRequest
    {
        return $this->http->baseUrl($this->host())
            ->withHeaders($this->headers())
            ->acceptJson()
            ->asJson()
            ->timeout((int) config('couriers.'.$this->configKey().'.timeout', 20))
            ->connectTimeout((int) config('couriers.'.$this->configKey().'.connect_timeout', 5));
    }
}
