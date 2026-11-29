<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Purchasing\Models\SupplierPayment;
use App\Models\Enums\Permission;
use App\Models\User;

/**
 * Supplier payments (finance). Seeing them needs finance.view; recording one needs
 * finance.record_supplier_payments, and so does reversing a mistaken one (the same person who
 * may move this money may correct it; a stricter split is an open owner decision). Immutable:
 * no update or delete ability — a reversal is a new row.
 */
final class SupplierPaymentPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::FinanceView);
    }

    public function view(User $user, SupplierPayment $payment): bool
    {
        return $this->allows($user, Permission::FinanceView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::FinanceRecordSupplierPayments);
    }

    public function reverse(User $user, SupplierPayment $payment): bool
    {
        return $this->allows($user, Permission::FinanceRecordSupplierPayments);
    }
}
