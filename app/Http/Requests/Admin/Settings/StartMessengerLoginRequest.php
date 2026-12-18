<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;

/**
 * `POST /settings/inbox-channels/messenger/login` — start "Continue with Facebook"; needs
 * settings.manage_integrations. Optional body `{instagram: bool}` (F7): also ask Facebook for the
 * Instagram messaging permissions.
 */
final class StartMessengerLoginRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManageIntegrations->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Also ask for the Instagram permissions (`instagram_basic`, `instagram_manage_messages`, `instagram_manage_comments`). Default false. */
            'instagram' => ['sometimes', 'boolean'],
        ];
    }

    public function instagram(): bool
    {
        return $this->boolean('instagram');
    }
}
