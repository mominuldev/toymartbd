<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;

/**
 * Loyalty accounts and the points ledger (Figma B · 49–51; rule 21). Registered for
 * LoyaltyAccount and LoyaltyTransaction in LoyaltyServiceProvider. The ledger is append-only,
 * so there is no update or delete: a correction is an adjustment.
 */
final class LoyaltyPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::LoyaltyView);
    }

    public function view(User $user): bool
    {
        return $this->allows($user, Permission::LoyaltyView);
    }

    /** Add or deduct a customer's points (audited). */
    public function adjust(User $user): bool
    {
        return $this->allows($user, Permission::LoyaltyAdjust);
    }

    /** Save the program settings (Figma B · 50: "Owner and staff with settings.update"). */
    public function updateSettings(User $user): bool
    {
        return $this->allows($user, Permission::SettingsUpdate);
    }
}
