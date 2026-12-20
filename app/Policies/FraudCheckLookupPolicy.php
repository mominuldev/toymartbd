<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Risk\Models\FraudCheckLookup;
use App\Models\Enums\Permission;
use App\Models\User;

/**
 * Stored BD Courier answers (rule 24e): read with risk.view (phone lookup, create order) — an
 * order's own phone is also readable with orders.view, checked on the order route. Nobody edits
 * one: they are dated records of what BD Courier said.
 */
final class FraudCheckLookupPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::RiskView);
    }

    public function view(User $user, FraudCheckLookup $lookup): bool
    {
        return $this->allows($user, Permission::RiskView);
    }
}
