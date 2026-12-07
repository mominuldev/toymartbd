<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Notification\DTOs\SmsBalance;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The SMS provider's account balance, read live. Only `available` carries an amount; every
 * other status is shown as itself and never as zero.
 *
 * @property array{driver: string, balance: SmsBalance} $resource
 */
#[SchemaName('SmsBalance')]
final class SmsBalanceResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $balance = $this->resource['balance'];

        return [
            /** @var string The SMS driver in use. */
            'driver' => $this->resource['driver'],
            /** @var 'available'|'unsupported'|'not_configured'|'unavailable' */
            'status' => $balance->status->value,
            /** @var string|null Decimal string, the provider's own figure (unit unconfirmed). Only when `available`. */
            'amount' => $balance->amount,
            /** @var string|null Why there is no figure, as the provider or the driver gave it. */
            'error' => $balance->error,
            /** @var string ISO 8601. */
            'checked_at' => $balance->checkedAt->toIso8601String(),
        ];
    }
}
