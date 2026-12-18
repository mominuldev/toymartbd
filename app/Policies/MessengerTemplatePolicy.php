<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;

/**
 * Messenger utility templates on the Page (Admin › Integrations › Messaging): reading and
 * "Sync to Messenger" both need settings.manage_integrations, like the rest of that screen.
 * Rows are written only by the sync; nothing is ever edited or deleted through the API.
 */
final class MessengerTemplatePolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::SettingsManageIntegrations);
    }

    public function sync(User $user): bool
    {
        return $this->allows($user, Permission::SettingsManageIntegrations);
    }
}
