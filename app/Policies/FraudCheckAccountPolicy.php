<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Models\Enums\Permission;
use App\Models\User;

/**
 * The BD Courier account (rule 24e): its masked description is read with risk.view; saving,
 * testing or removing the key needs risk.manage_rules, the same as the Risk rules form it sits on.
 * The key itself is never readable by anyone (rule 20).
 */
final class FraudCheckAccountPolicy extends Policy
{
    public function view(User $user, ?FraudCheckAccount $account = null): bool
    {
        return $this->allows($user, Permission::RiskView);
    }

    public function update(User $user, ?FraudCheckAccount $account = null): bool
    {
        return $this->allows($user, Permission::RiskManageRules);
    }
}
