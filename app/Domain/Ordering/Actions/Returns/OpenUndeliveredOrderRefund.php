<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions\Returns;

use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Enums\RefundType;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Money taken on an order the customer never received goes back (audit C-1, owner decision
 * 2026-12-21, option A). For an order that is closed without delivery — cancelled, or
 * returned to origin by the courier — every taka captured and not yet claimed by a refund
 * gets a `requested` refund (type `full`, no refund_items). Staff then approve and pay it
 * through the existing ApproveRefund → PayRefund → RefundPaid → ledger flow, unchanged:
 * no gateway is called here, and nothing is booked until approval (not recognised — the
 * order never delivered, §7.6) and payout (cash out, rule 10).
 *
 * Triggered after commit by OrderCancelled, OrderReturned (when never delivered) and
 * PaymentFlaggedForReview (`paid_after_close`). "Captured" includes an attempt the provider
 * reported paid, for exactly its amount, after we had closed it (Payment::isCaptured): it is
 * never written as paid, but the money was taken, and its refund goes back through that same
 * transaction.
 *
 * Idempotent: under the order lock, what is owed back is captured − Σ refunds not rejected,
 * so a replayed event, or a second trigger for the same money, opens nothing. One refund per
 * payment: late payments first (their own provider transaction), then the latest paid one.
 */
final readonly class OpenUndeliveredOrderRefund
{
    public const string CANCELLED = 'order_cancelled';

    public const string RETURNED_UNDELIVERED = 'returned_undelivered';

    public const string PAID_AFTER_CLOSE = 'paid_after_close';

    /** @return list<Refund> the refunds opened (none when nothing is owed back) */
    public function handle(int $orderId, string $origin, ?int $userId = null): array
    {
        return DB::transaction(function () use ($orderId, $origin, $userId): array {
            /** @var Order|null $order */
            $order = Order::query()->lockForUpdate()->find($orderId);
            if ($order === null || ! self::closedUndelivered($order)) {
                return [];
            }

            $captured = Payment::query()->where('order_id', $order->id)->orderBy('id')->get()
                ->filter(static fn (Payment $p): bool => $p->isCaptured());
            if ($captured->isEmpty()) {
                return [];
            }

            $refunds = Refund::query()->where('order_id', $order->id)
                ->where('status', '!=', RefundStatus::Rejected->value)
                ->get(['payment_id', 'amount']);
            $claimedBy = static fn (?int $paymentId): Money => $refunds
                ->filter(static fn (Refund $r): bool => $paymentId === null || (int) $r->payment_id === $paymentId)
                ->reduce(static fn (Money $c, Refund $r): Money => $c->plus($r->amount), Money::zero());

            $owing = $captured->reduce(static fn (Money $c, Payment $p): Money => $c->plus($p->amount), Money::zero())
                ->minus($claimedBy(null));

            // Late money first (it can only go back through its own transaction), then the
            // latest paid payment, as a return's refund does.
            $ordered = $captured->filter(static fn (Payment $p): bool => $p->isPaidAfterClose())->values()
                ->concat($captured->reject(static fn (Payment $p): bool => $p->isPaidAfterClose())->sortByDesc('id')->values());

            $opened = [];
            foreach ($ordered as $payment) {
                if (! $owing->greaterThan(Money::zero())) {
                    break;
                }
                $left = $payment->amount->minus($claimedBy($payment->id));
                $take = $left->greaterThan($owing) ? $owing : $left;
                if (! $take->greaterThan(Money::zero())) {
                    continue;
                }
                $opened[] = $this->open($order, $payment, $take, $origin, $userId);
                $owing = $owing->minus($take);
            }

            return $opened;
        });
    }

    /** Cancelled, or returned without ever being delivered (a courier return to origin). */
    public static function closedUndelivered(Order $order): bool
    {
        return $order->status === OrderStatus::Cancelled
            || ($order->status === OrderStatus::Returned && $order->delivered_at === null);
    }

    private function open(Order $order, Payment $payment, Money $amount, string $origin, ?int $userId): Refund
    {
        $refund = Refund::query()->create([
            'order_id' => $order->id,
            'payment_id' => $payment->id,
            'amount' => $amount,
            'shipping_amount' => Money::zero(),
            'reason' => mb_substr($order->number.' · '.$origin, 0, 500),
            'type' => RefundType::Full,
            'method' => $payment->method,
            'status' => RefundStatus::Requested,
            'restock' => false,
            'requested_by' => $userId,
            'note' => 'Opened automatically: money taken on an order that was not delivered ('.$origin.').',
        ]);

        AuditSensitive::query()->create([
            'user_id' => $userId,
            'action' => AuditAction::RefundCreated,
            'model_type' => $refund->getMorphClass(),
            'model_id' => $refund->id,
            'before' => null,
            'after' => ['order_id' => $order->id, 'amount' => $amount->toDecimal(), 'origin' => $origin, 'payment_id' => $payment->id],
        ]);
        OrderEvent::query()->create([
            'order_id' => $order->id,
            'type' => OrderEventType::Note,
            'description' => 'Refund requested: ৳'.$amount->toDecimal().' ('.$origin.')',
            'meta' => ['refund_id' => $refund->id, 'refund_amount' => $amount->toDecimal(), 'refund_origin' => $origin],
            'user_id' => $userId,
            'is_customer_visible' => false,
        ]);

        return $refund;
    }
}
