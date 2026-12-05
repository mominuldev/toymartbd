<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Carrybee;

use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Support\CourierEnvironment;
use SensitiveParameter;

/**
 * Carrybee merchant API credentials (rule 20): `client_id`, `client_secret` and
 * `client_context` — sent as the `Client-ID` / `Client-Secret` / `Client-Context` headers on
 * every request — plus `store_id`, the pickup store an order is placed against. Read only
 * from the `courier_providers` row's encrypted `credentials`; the webhook secret is the row's
 * `webhook_secret`. Carrybee issues each business its own sandbox keys, so unlike Pathao
 * there is no shared test account and no env fallback.
 *
 * Sandbox unless BOTH the row (`settings.environment = production`) and env
 * (`CARRYBEE_SANDBOX=false`) say live — a half-configured switch stays safe.
 * Never logged: `__debugInfo` redacts every secret.
 */
final readonly class CarrybeeCredentials
{
    public function __construct(
        public string $clientId,
        #[SensitiveParameter] public string $clientSecret,
        #[SensitiveParameter] public string $clientContext,
        public ?string $storeId,
        #[SensitiveParameter] public ?string $webhookSecret,
        public bool $sandbox,
    ) {}

    public static function resolve(?CourierProvider $row = null): ?self
    {
        $row ??= CourierProvider::query()->where('code', CarrybeeGateway::CODE)->first();
        if ($row === null) {
            return null;
        }

        $stored = $row->credentials ?? [];
        $clientId = self::string($stored['client_id'] ?? null);
        $clientSecret = self::string($stored['client_secret'] ?? null);
        $clientContext = self::string($stored['client_context'] ?? null);
        if ($clientId === null || $clientSecret === null || $clientContext === null) {
            return null;
        }

        return new self(
            $clientId,
            $clientSecret,
            $clientContext,
            self::string($stored['store_id'] ?? null),
            self::string($row->webhook_secret),
            self::sandboxMode($row),
        );
    }

    /** One rule for every courier with a sandbox: {@see CourierEnvironment::isSandbox()}. */
    public static function sandboxMode(?CourierProvider $row): bool
    {
        return $row === null || CourierEnvironment::isSandbox($row);
    }

    public function host(): string
    {
        return rtrim((string) config('couriers.carrybee.hosts.'.($this->sandbox ? 'sandbox' : 'live')), '/');
    }

    /** @return array<string, string> */
    public function headers(): array
    {
        return [
            'Client-ID' => $this->clientId,
            'Client-Secret' => $this->clientSecret,
            'Client-Context' => $this->clientContext,
        ];
    }

    /** @return array<string, mixed> */
    public function __debugInfo(): array
    {
        return [
            'clientId' => $this->clientId,
            'clientSecret' => '[redacted]',
            'clientContext' => '[redacted]',
            'storeId' => $this->storeId,
            'webhookSecret' => '[redacted]',
            'sandbox' => $this->sandbox,
        ];
    }

    private static function string(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
