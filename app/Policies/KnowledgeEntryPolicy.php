<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The AI auto-reply knowledge base (rule 21): read with settings.view, written with
 * settings.manage_integrations — like the auto-reply settings, since it changes what the shop
 * tells customers by itself.
 */
final class KnowledgeEntryPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::SettingsView);
    }

    public function view(User $user, Model $entry): bool
    {
        return $this->allows($user, Permission::SettingsView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::SettingsManageIntegrations);
    }

    public function update(User $user, Model $entry): bool
    {
        return $this->allows($user, Permission::SettingsManageIntegrations);
    }

    public function delete(User $user, Model $entry): bool
    {
        return $this->allows($user, Permission::SettingsManageIntegrations);
    }
}
