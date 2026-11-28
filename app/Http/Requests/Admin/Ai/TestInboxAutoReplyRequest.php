<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Ai;

use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;

/** `POST /settings/inbox-auto-reply/test` — settings.manage_integrations (each run is a paid AI call). */
final class TestInboxAutoReplyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsManageIntegrations->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** A message as a customer would write it (Bangla, Banglish or English). */
            'message' => ['required', 'string', 'max:1000'],
        ];
    }
}
