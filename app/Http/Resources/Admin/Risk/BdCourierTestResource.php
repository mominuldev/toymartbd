<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Risk;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The result of "Test connection": whether BD Courier accepted the key, why not, and — when it
 * did — the plan and usage BD Courier reports. Never echoes the key (rule 20).
 *
 * @property array{ok: bool, reason: string|null, plan: array<string, mixed>|null} $resource
 */
#[SchemaName('BdCourierTest')]
final class BdCourierTestResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ok' => (bool) $this->resource['ok'],
            /** @var 'no_key'|'unreachable'|'credentials_rejected'|'limit_reached'|'provider_error'|null */
            'reason' => $this->resource['reason'],
            /** @var array{active: bool, name: string|null, calls_used: int|null, call_limit: int|null, calls_left: int|null, expires_at: string|null}|null */
            'plan' => $this->resource['plan'],
            'tested_at' => now()->toIso8601String(),
        ];
    }
}
