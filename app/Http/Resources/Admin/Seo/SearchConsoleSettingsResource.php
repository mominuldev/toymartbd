<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Seo;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * SEO › Search Console settings, without the key itself (only whether one is saved and the
 * service account's masked e-mail).
 *
 * @property array{enabled: bool, property_url: ?string, verification_code: ?string, has_credentials: bool, client_email_hint: ?string, is_connected: bool, demo_mode: bool} $resource
 */
#[SchemaName('SearchConsoleSettings')]
final class SearchConsoleSettingsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var bool */
            'enabled' => $this->resource['enabled'],
            /** @var string|null */
            'property_url' => $this->resource['property_url'],
            /** @var string|null */
            'verification_code' => $this->resource['verification_code'],
            /** @var bool */
            'has_credentials' => $this->resource['has_credentials'],
            /** @var string|null */
            'client_email_hint' => $this->resource['client_email_hint'],
            /** @var bool */
            'is_connected' => $this->resource['is_connected'],
            /** @var bool */
            'demo_mode' => $this->resource['demo_mode'],
        ];
    }
}
