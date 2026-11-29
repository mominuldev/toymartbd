<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Actions;

use App\Domain\Purchasing\Events\SupplierPaymentReversed;
use App\Domain\Purchasing\Exceptions\PurchaseConflict;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Models\SupplierPaymentReversal;
use App\Domain\Purchasing\Services\PurchaseTotals;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Support\DhakaDate;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;

/**
 * Reverse a mistaken supplier payment (P5 open item, 2026-11-29). The payment row is
 * immutable and its ledger entry append-only (rule 8), so this writes a
 * `supplier_payment_reversals` row (the full amount, the reason, today's Dhaka date) and,
 * after commit, Finance posts the exact mirror ledger entry from SupplierPaymentReversed:
 * `supplier_payment`, direction in, cash, not revenue (rule 10). The payment keeps its own day.
 *
 * In the same transaction the PO it paid against (if any) gets its `paid_amount` back down
 * and `due_amount` refreshed; the supplier balance (SupplierBalances) subtracts reversals.
 * Once only: the payment is locked and checked, and `supplier_payment_id` is UNIQUE.
 * Lock order: the payment row, then its purchase.
 */
final readonly class ReverseSupplierPayment
{
    /** @throws PurchaseConflict */
    public function handle(Supplier $supplier, SupplierPayment $payment, string $reason, ?int $userId): SupplierPaymentReversal
    {
        return DB::transaction(static function () use ($supplier, $payment, $reason, $userId): SupplierPaymentReversal {
            $original = SupplierPayment::query()->lockForUpdate()->findOrFail($payment->id);
            if ($original->supplier_id !== $supplier->id) {
                throw (new ModelNotFoundException)->setModel(SupplierPayment::class, [$original->id]);
            }
            if (SupplierPaymentReversal::query()->where('supplier_payment_id', $original->id)->exists()) {
                throw PurchaseConflict::paymentAlreadyReversed($original->id);
            }

            if ($original->purchase_id !== null) {
                $purchase = Purchase::query()->lockForUpdate()->findOrFail($original->purchase_id);
                $purchase->paid_amount = $purchase->paid_amount->minus($original->amount);
                PurchaseTotals::refresh($purchase);
                $purchase->save();
            }

            $today = DhakaDate::todayDate()->toDateString();
            $reversal = SupplierPaymentReversal::query()->create([
                'supplier_payment_id' => $original->id,
                'supplier_id' => $original->supplier_id,
                'purchase_id' => $original->purchase_id,
                'amount' => $original->amount,
                'reversed_on' => $today,
                'reason' => $reason,
                'reversed_by' => $userId,
            ]);

            AuditSensitive::query()->create([
                'user_id' => $userId,
                'action' => AuditAction::SupplierPaymentReversed,
                'model_type' => $original->getMorphClass(),
                'model_id' => $original->id,
                'before' => ['reversed' => false],
                'after' => [
                    'reversed' => true,
                    'reversal_id' => $reversal->id,
                    'amount' => $original->amount->toDecimal(),
                    'paid_at' => $original->paid_at->toDateString(),
                    'reason' => $reason,
                ],
            ]);

            SupplierPaymentReversed::dispatch(
                $reversal->id,
                $original->id,
                $supplier->id,
                $original->amount->toDecimal(),
                $today,
                $supplier->name,
            );

            return $reversal;
        });
    }
}
