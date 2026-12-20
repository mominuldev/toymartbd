<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Seo;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The connection test's answer: `message` is a fixed, translated sentence (never Google's own
 * text); `reason` is the stable code behind it (`connected`, `demo_mode`, `no_credentials`,
 * `no_property`, `auth_failed`, `no_access`, `provider_error`, `unreachable`).
 *
 * @property array{success: bool, message: string, reason: string} $resource
 */
#[SchemaName('SearchConsoleTest')]
final class SearchConsoleTestResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var bool */
            'success' => $this->resource['success'],
            /** @var string */
            'message' => $this->resource['message'],
            /** @var string */
            'reason' => $this->resource['reason'],
        ];
    }
}
