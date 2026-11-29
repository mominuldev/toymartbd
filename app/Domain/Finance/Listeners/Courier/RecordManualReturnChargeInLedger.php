<?php

declare(strict_types=1);

namespace App\Domain\Finance\Listeners\Courier;

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Services\OrderLedgerSources;
use App\Domain\Ordering\Events\ManualReturnChargeEntered;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * ManualReturnChargeEntered → the staff-typed courier return charge on an order shipped
 * outside the system (owner decision 2026-11-29, DATABASE-DESIGN §4.4), dated the Dhaka day
 * of the return:
 *
 *   courier_return_charge  out, recognised, cash      source `order_courier_return` (= order id)
 *
 * Exactly the courier-return entry ({@see RecordCourierReturnInLedger::chargeEntry()}); there
 * is no shipment row to hang it on, so the order is the source. Nothing is reversed: a return
 * to origin only happens to a shipped, never-delivered order, so nothing was recognised.
 * Queued after commit; idempotent through the ledger key (one charge per order).
 */
final class RecordManualReturnChargeInLedger implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private readonly Ledger $ledger) {}

    public function viaQueue(): string
    {
        return 'critical';
    }

    public function handle(ManualReturnChargeEntered $event): void
    {
        $entry = RecordCourierReturnInLedger::chargeEntry(
            Money::of($event->returnCharge),
            LedgerEntry::dhakaDateOf(CarbonImmutable::parse($event->returnedAt)),
            OrderLedgerSources::ORDER_COURIER_RETURN,
            $event->orderId,
            "Courier return charge (entered by staff) {$event->orderNumber}",
        );

        if ($entry !== null) {
            $this->ledger->record($entry);
        }
    }
}
