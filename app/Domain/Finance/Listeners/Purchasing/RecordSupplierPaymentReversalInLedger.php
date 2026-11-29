<?php

declare(strict_types=1);

namespace App\Domain\Finance\Listeners\Purchasing;

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Enums\Direction;
use App\Domain\Finance\Enums\LedgerEntryType;
use App\Domain\Purchasing\Events\SupplierPaymentReversed;
use App\Support\DhakaDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A reversed supplier payment becomes the exact mirror of the original ledger entry: type
 * `supplier_payment`, direction **in** (the cash comes back onto the books),
 * `is_cash_movement = 1`, `is_recognised_revenue = 0` (rule 10) — so the cash position nets
 * to zero and the P&L never sees it. Dated the reversal's Dhaka day; the original entry stays
 * on its own day, untouched (rule 8). Source `supplier_payment_reversal` / the reversal's id,
 * so a replayed event writes nothing (the ledger is idempotent on source + type).
 */
final readonly class RecordSupplierPaymentReversalInLedger
{
    /** Mirrors SupplierPaymentReversal::SOURCE_TYPE without importing Purchasing. */
    public const string SOURCE_TYPE = 'supplier_payment_reversal';

    public function __construct(private Ledger $ledger) {}

    public function handle(SupplierPaymentReversed $event): void
    {
        $this->ledger->record(new LedgerEntry(
            type: LedgerEntryType::SupplierPayment,
            direction: Direction::In,
            amount: Money::of($event->amount),
            occurredOn: CarbonImmutable::createFromFormat('!Y-m-d', $event->reversedOn, DhakaDate::zone()) ?: throw new InvalidArgumentException('Unparseable reversal date.'),
            sourceType: self::SOURCE_TYPE,
            sourceId: $event->reversalId,
            isCashMovement: true,
            isRecognisedRevenue: false,
            description: mb_substr('Supplier payment reversed · '.$event->supplierName.' · reverses #'.$event->paymentId, 0, 255),
        ));
    }
}
