<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;

/**
 * Unfinished orders and their call log: orders.view reads the list, orders.update logs a
 * call. Turning one into an order is the order composer (orders.create).
 */
final class CartFollowUpPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::OrdersView);
    }

    public function view(User $user): bool
    {
        return $this->allows($user, Permission::OrdersView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::OrdersUpdate);
    }
}
