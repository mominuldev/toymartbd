<?php

declare(strict_types=1);

use App\Domain\Finance\Services\FinanceInvariant;
use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Ordering\Actions\CancelOrder;
use App\Domain\Ordering\Actions\MarkOrderShipped;
use App\Domain\Ordering\Actions\RecordReturnToOrigin;
use App\Domain\Ordering\Actions\Returns\OpenUndeliveredOrderRefund;
use App\Domain\Ordering\Actions\TransitionOrder;
use App\Domain\Ordering\Enums\CancellationReason;
use App\Domain\Ordering\Enums\OrderPaymentStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Payment\DTOs\GatewayResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Enums\RefundType;
use App\Domain\Payment\Gateways\NullGateway;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\Services\PaymentGatewayRegistry;
use App\Domain\Payment\Services\PaymentTransitions;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Ordering\Support\OrderFixtures;
use Tests\Feature\Orders\Support;
use Tests\Feature\Returns\ReturnsKit;

/*
 * Audit C-1 (owner decision 2026-12-21, option A): money taken on an order the customer never
 * received gets a `requested` refund — type full, no refund_items — when a paid order is
 * cancelled or comes back to origin undelivered (a payment that lands after close is in
 * Payment/Sslcommerz/OnlinePaymentFlowTest). Staff then approve and pay it through the existing
 * flow; nothing is recognised (never delivered), the payout is cash out (rule 10). Idempotent.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '', 'returns.approval_threshold' => '100000.00']);
    NullGateway::reset();
    app(PaymentGatewayRegistry::class)->register(PaymentMethod::Bkash, NullGateway::class);
    $this->variant = OrderFixtures::stockedVariant(10, '1000.00', '600.00');
});

/** A storefront order paid online by bKash (2 × ৳1,000 + ৳70 delivery = ৳2,070). */
function uorPaidOrder(): Order
{
    $order = OrderFixtures::place([test()->variant->id => 2], PaymentMethod::Bkash);
    $payment = Payment::query()->where('order_id', $order->id)->sole();
    DB::transaction(fn () => app(PaymentTransitions::class)->apply($payment, new GatewayResult(PaymentStatus::Paid, amount: $payment->amount, transactionId: 'TRX-UOR', gatewayReference: 'BK-UOR', payload: ['driver' => 'bkash'])));

    return $order->refresh();
}

function uorInvariants(): void
{
    Support::assertStockInvariants();
    expect(app(FinanceInvariant::class)->drift())->toBe([]);
}

it('opens a requested full refund when a paid order is cancelled, and pays it through the existing flow', function (): void {
    $order = uorPaidOrder();
    expect($order->payment_status)->toBe(OrderPaymentStatus::Paid);

    app(CancelOrder::class)->handle($order, CancellationReason::OutOfStock);

    $refund = Refund::query()->where('order_id', $order->id)->sole();
    expect($refund->status)->toBe(RefundStatus::Requested)
        ->and($refund->type)->toBe(RefundType::Full)
        ->and($refund->amount->toDecimal())->toBe('2070.00')
        ->and($refund->shipping_amount->toDecimal())->toBe('0.00')
        ->and($refund->payment_id)->toBe(Payment::query()->where('order_id', $order->id)->value('id'))
        ->and($refund->method)->toBe(PaymentMethod::Bkash)
        ->and($refund->items()->count())->toBe(0)
        ->and(AuditSensitive::query()->where('action', AuditAction::RefundCreated->value)->where('model_id', $refund->id)->exists())->toBeTrue();

    // A cancelled order owes nothing (§7.4), even before the refund is paid.
    expect($order->refresh()->due_total->toDecimal())->toBe('0.00');

    // A replayed event, or another trigger for the same money, opens nothing more.
    expect(app(OpenUndeliveredOrderRefund::class)->handle($order->id, OpenUndeliveredOrderRefund::CANCELLED))->toBe([])
        ->and(app(OpenUndeliveredOrderRefund::class)->handle($order->id, OpenUndeliveredOrderRefund::PAID_AFTER_CLOSE))->toBe([])
        ->and(Refund::query()->where('order_id', $order->id)->count())->toBe(1);

    ReturnsKit::actingAs(Role::Manager);
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/approve")->assertOk()->assertJsonPath('payout', 'gateway');
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/pay", [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()->assertJsonPath('status', 'completed');

    $order->refresh();
    expect(NullGateway::$refundCalls)->toHaveCount(1)
        ->and(NullGateway::$refundCalls[0]['amount'])->toBe('2070.00')
        ->and($order->payment_status)->toBe(OrderPaymentStatus::Refunded)
        ->and($order->refunded_total->toDecimal())->toBe('2070.00')
        ->and($order->due_total->toDecimal())->toBe('0.00');

    // Rule 10: never delivered, so nothing recognised; the payout is the only (cash) entry.
    $rows = DB::table('financial_transactions')->where('order_id', $order->id)->get(['type', 'source_type', 'is_cash_movement', 'is_recognised_revenue', 'amount']);
    expect($rows)->toHaveCount(1)
        ->and($rows[0]->source_type)->toBe('refund_payout')
        ->and((bool) $rows[0]->is_cash_movement)->toBeTrue()
        ->and((bool) $rows[0]->is_recognised_revenue)->toBeFalse();
    uorInvariants();
});

it('opens a refund when a prepaid order comes back to origin undelivered', function (): void {
    $order = uorPaidOrder();
    $order = app(TransitionOrder::class)->handle($order, OrderStatus::Confirmed);
    $order = app(MarkOrderShipped::class)->handle($order, 'Own rider');

    app(RecordReturnToOrigin::class)->handle($order, FailedDeliveryReason::CustomerRefused);

    $order->refresh();
    $refund = Refund::query()->where('order_id', $order->id)->sole();
    expect($order->status)->toBe(OrderStatus::Returned)
        ->and($order->delivered_at)->toBeNull()
        ->and($order->due_total->toDecimal())->toBe('0.00')
        ->and($refund->status)->toBe(RefundStatus::Requested)
        ->and($refund->type)->toBe(RefundType::Full)
        ->and($refund->amount->toDecimal())->toBe('2070.00')
        ->and($refund->reason)->toContain(OpenUndeliveredOrderRefund::RETURNED_UNDELIVERED);
    uorInvariants();
});

it('opens nothing for an unpaid COD order, nor for a refund already claimed', function (): void {
    $cod = OrderFixtures::place([$this->variant->id => 1]);
    app(CancelOrder::class)->handle($cod, CancellationReason::CustomerRequest);
    expect(Refund::query()->where('order_id', $cod->id)->exists())->toBeFalse()
        ->and($cod->refresh()->due_total->toDecimal())->toBe('0.00');

    // A rejected refund frees the money again: a later trigger re-opens exactly what is owed.
    $paid = uorPaidOrder();
    app(CancelOrder::class)->handle($paid, CancellationReason::CustomerRequest);
    Refund::query()->where('order_id', $paid->id)->update(['status' => RefundStatus::Rejected->value]);
    $again = app(OpenUndeliveredOrderRefund::class)->handle($paid->id, OpenUndeliveredOrderRefund::CANCELLED);
    expect($again)->toHaveCount(1)->and($again[0]->amount->toDecimal())->toBe('2070.00');
});
