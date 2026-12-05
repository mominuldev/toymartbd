<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Redx;

use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Support\CourierEnvironment;
use SensitiveParameter;

/**
 * RedX OpenAPI credentials (rule 20): `api_token` — the JWT RedX issues per environment from
 * the merchant panel's Developer APIs page, sent as `API-ACCESS-TOKEN: Bearer <token>` — and
 * `store_id`, the pickup store a parcel is collected from. Read only from the provider row's
 * encrypted `credentials`; the webhook secret (the callback URL's `?token=`) is the row's
 * `webhook_secret`. Test server or live: {@see CourierEnvironment}.
 */
final readonly class RedxCredentials
{
    public function __construct(
        #[SensitiveParameter] public string $apiToken,
        public ?string $storeId,
        #[SensitiveParameter] public ?string $webhookSecret,
        public bool $sandbox,
    ) {}

    public static function resolve(?CourierProvider $row = null): ?self
    {
        $row ??= CourierProvider::query()->where('code', RedxGateway::CODE)->first();
        if ($row === null) {
            return null;
        }

        $stored = $row->credentials ?? [];
        $token = self::string($stored['api_token'] ?? null);
        if ($token === null) {
            return null;
        }
        // Pasted with or without the "Bearer " prefix: we add it.
        $token = (string) preg_replace('/^Bearer\s+/i', '', $token);

        return new self($token, self::string($stored['store_id'] ?? null), self::string($row->webhook_secret), CourierEnvironment::isSandbox($row));
    }

    public function host(): string
    {
        return rtrim((string) config('couriers.redx.hosts.'.($this->sandbox ? 'sandbox' : 'live')), '/');
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return ['apiToken' => '[redacted]', 'storeId' => $this->storeId, 'webhookSecret' => '[redacted]', 'sandbox' => $this->sandbox];
    }

    private static function string(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
