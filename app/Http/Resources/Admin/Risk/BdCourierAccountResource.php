<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Risk;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The BD Courier account as the Risk rules page shows it: connected or not, the key's last four
 * characters, the base URL, and the fallback switch. The key itself is never sent (rule 20).
 *
 * @property array{connected: bool, key_hint: string|null, base_url: string|null, default_base_url: string, updated_at: string|null, use_courier_checks: bool} $resource
 */
#[SchemaName('BdCourierAccount')]
final class BdCourierAccountResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'connected' => (bool) $this->resource['connected'],
            /** @var string|null */
            'key_hint' => $this->resource['key_hint'],
            /** @var string|null */
            'base_url' => $this->resource['base_url'],
            'default_base_url' => $this->resource['default_base_url'],
            /** @var string|null */
            'updated_at' => $this->resource['updated_at'],
            /** When BD Courier gives no answer (plan limit, down, no key), show the connected couriers' own checks. */
            'use_courier_checks' => (bool) $this->resource['use_courier_checks'],
        ];
    }
}
