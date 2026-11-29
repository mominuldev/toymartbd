<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;

/**
 * `PUT /settings/inbox-channels/instagram` — "Also answer Instagram messages" (F7); needs
 * settings.manage_integrations.
 */
final class UpdateInstagramChannelRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManageIntegrations->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** On: replies, the welcome, free answers and the AI may go out on Instagram (driver `instagram`). Off: `log`. */
            'enabled' => ['required', 'boolean'],
        ];
    }

    public function enabled(): bool
    {
        return $this->boolean('enabled');
    }
}
