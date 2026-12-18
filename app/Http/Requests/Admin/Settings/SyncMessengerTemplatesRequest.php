<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Settings;

use App\Domain\Notification\Models\MessengerTemplate;
use App\Http\Requests\ApiFormRequest;

/** `POST /settings/messaging/messenger-templates/sync` — needs settings.manage_integrations. No body. */
final class SyncMessengerTemplatesRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('sync', MessengerTemplate::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
