<?php

declare(strict_types=1);

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Enums\Direction;
use App\Domain\Finance\Enums\LedgerEntryType;
use App\Domain\Ordering\Models\Order;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Book what the online gateway kept of an order's captured payments (`payments.fee_amount`,
 * from the driver's authoritative re-query, never a webhook body): `gateway_fee`, out,
 * recognised, NOT cash — it is netted from a settlement we do not book yet (rule 10).
 *
 * Only once the order was delivered: DATABASE-DESIGN §7 invariant 6 allows no ledger row
 * before that except `courier_charge`. Dated the Dhaka day of the later of delivery and
 * capture, when both first hold. A paid order cancelled before delivery books nothing.
 *
 * Called after either event commits, so the later one always sees both. Keyed
 * (`payment`, payment id, `gateway_fee`): a replay writes nothing. The entries go in as one
 * INSERT through the Ledger, so no transaction is needed here.
 */
final readonly class RecordGatewayFees
{
    public const string SOURCE = 'payment';

    public function __construct(private Ledger $ledger) {}

    public function handle(int $orderId): void
    {
        $order = Order::query()->find($orderId);
        if ($order === null || $order->delivered_at === null || ! in_array($order->status, RecognizeOrderRevenue::RECOGNISABLE, true)) {
            return;
        }

        // Read-only, through the table: Finance does not depend on the Payment domain (deptrac).
        $payments = DB::table('payments')->where('order_id', $orderId)
            ->whereNotNull('paid_at')->where('fee_amount', '>', 0)
            ->orderBy('id')->get(['id', 'method', 'fee_amount', 'paid_at']);

        $entries = [];
        foreach ($payments as $payment) {
            $paidAt = CarbonImmutable::parse((string) $payment->paid_at, 'UTC');
            $entries[] = new LedgerEntry(
                type: LedgerEntryType::GatewayFee,
                direction: Direction::Out,
                amount: is_float($payment->fee_amount) ? Money::of(number_format($payment->fee_amount, 2, '.', '')) : Money::of((string) $payment->fee_amount),
                occurredOn: LedgerEntry::dhakaDateOf($paidAt->greaterThan($order->delivered_at) ? $paidAt : $order->delivered_at),
                sourceType: self::SOURCE,
                sourceId: (int) $payment->id,
                isCashMovement: false,
                isRecognisedRevenue: true,
                description: "Gateway fee ({$payment->method}) {$order->number}",
            );
        }

        $this->ledger->record(...$entries);
    }
}
