<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\StoreSettings;

use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;

/** `POST /settings/storefront-cache/clear` — no body. */
final class ClearStorefrontCacheRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsUpdate->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
