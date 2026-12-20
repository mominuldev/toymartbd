<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Contracts\ShippableOrders;
use App\Domain\Inventory\Actions\ReconcileStockLevels;
use App\Domain\Notification\Services\OrderMessageData;
use App\Domain\Ordering\Enums\OrderPaymentStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderReturn;
use App\Domain\Payment\DTOs\GatewayResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\Services\PaymentTransitions;
use App\Domain\Pos\Services\PosDues;
use App\Http\Controllers\Api\V1\Admin\BookingQueue\BookingQueueReadModel;
use App\Models\Enums\Role;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Ordering\Support\OrderFixtures;
use Tests\Feature\Orders\Support;
use Tests\Feature\Pos\PosKit;

/*
 * Audit C-3 (owner decision 2026-12-21, option A): returned goods reduce what is owed first.
 *
 *   due = max(0, grand_total − returned goods value − paid + refunded)
 *
 * A refund is owed only for what the customer paid beyond what they now owe; the rest of the
 * return is credited against the due (revenue reversed, no cash — rule 10). A partly returned
 * POS sale stays in the open-due list while it still owes, so CollectDue can collect the rest.
 * Every reader of due_total is checked against the new figure.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '', 'returns.approval_threshold' => '100000.00']);
    $this->branch = PosKit::branch();
    $this->manager = PosKit::cashier(Role::Manager);
    $this->session = PosKit::open($this->branch, $this->manager);
    $this->big = PosKit::variant($this->branch, 10, '800.00', '500.00');
    $this->small = PosKit::variant($this->branch, 10, '200.00', '120.00');
    $this->mid = PosKit::variant($this->branch, 10, '700.00', '400.00');
    $this->third = PosKit::variant($this->branch, 10, '300.00', '150.00');
});

function pdrInvariants(): void
{
    Support::assertStockInvariants();
    FinanceKit::assertFinanceInvariant();
    expect(app(ReconcileStockLevels::class)->handle())->toMatchArray(['drift_count' => 0]);
}

/** @param  array<int, int>  $lines */
function pdrSale(array $lines, string $total, string $cash, string $due = '0.00'): Order
{
    $tenders = [['method' => 'cash', 'amount' => $cash]];
    if (bccomp($due, '0', 2) > 0) {
        $tenders[] = ['method' => 'due', 'amount' => $due];
    }
    $id = PosKit::charge(test()->session, $lines, $tenders, $total, ['customer_phone' => PosKit::PHONE, 'customer_name' => 'Rahima Akter'])
        ->assertCreated()->json('order_id');

    return Order::query()->with('items')->findOrFail($id);
}

function pdrReturn(Order $order, int $variantId): ?Refund
{
    $line = $order->items->firstWhere('variant_id', $variantId);
    test()->postJson("/api/v1/admin/orders/{$order->id}/returns", ['items' => [['order_item_id' => $line->id, 'quantity' => 1]], 'reason' => 'defective'])->assertCreated();
    $return = OrderReturn::query()->latest('id')->firstOrFail();
    test()->postJson("/api/v1/admin/returns/{$return->id}/inspect", ['items' => [['order_item_id' => $line->id, 'resellable' => 1, 'damaged' => 0]]])->assertOk();

    return $return->refresh()->refund;
}

/** @return list<string> */
function pdrReturnLedger(Order $order): array
{
    $returnIds = OrderReturn::query()->where('order_id', $order->id)->pluck('id');

    return DB::table('financial_transactions')->where('source_type', 'order_return')->whereIn('source_id', $returnIds)
        ->orderBy('type')->get()
        ->map(fn ($r): string => "{$r->type}:{$r->direction}:".number_format((float) $r->amount, 2, '.', '').':'.($r->is_cash_movement ? 'cash' : 'nocash').':'.($r->is_recognised_revenue ? 'rec' : 'norec'))
        ->all();
}

it('৳1,000 sale with ৳600 on due, ৳200 returned → ৳400 due, no refund, still collectable', function (): void {
    $order = pdrSale([$this->big->id => 1, $this->small->id => 1], '1000.00', '400.00', '600.00');
    expect($order->due_total->toDecimal())->toBe('600.00');

    $refund = pdrReturn($order, $this->small->id);

    $order->refresh();
    expect($refund)->toBeNull()
        ->and(Refund::query()->where('order_id', $order->id)->exists())->toBeFalse()
        ->and($order->status)->toBe(OrderStatus::PartiallyReturned)
        ->and($order->due_total->toDecimal())->toBe('400.00')
        ->and($order->payment_status)->toBe(OrderPaymentStatus::PartiallyPaid);

    // Still in the open-due list and still using the customer's limit.
    $dues = app(PosDues::class);
    expect($dues->openDue($order->customer_id)->toDecimal())->toBe('400.00')
        ->and($dues->openDueFor([$order->customer_id])[$order->customer_id]->toDecimal())->toBe('400.00')
        ->and($dues->openOrders($order->customer_id)->pluck('id')->all())->toBe([$order->id]);

    // The ৳200 is credited against the due: revenue reversed, no cash (rule 10).
    expect(pdrReturnLedger($order))->toContain('refund:out:200.00:nocash:rec');
    pdrInvariants();

    // CollectDue takes the remaining ৳400 and the sale is settled.
    $this->withHeader('Idempotency-Key', 'pdr-'.Str::random(8))
        ->postJson("/api/v1/admin/pos/sessions/{$this->session->id}/due-collections", ['customer_phone' => PosKit::PHONE, 'tenders' => [['method' => 'cash', 'amount' => '400.00']]])
        ->assertSuccessful();
    $order->refresh();
    expect($order->due_total->toDecimal())->toBe('0.00')
        ->and($order->paid_total->toDecimal())->toBe('800.00')
        ->and($order->payment_status)->toBe(OrderPaymentStatus::Paid)
        ->and($dues->openDue($order->customer_id)->isZero())->toBeTrue();
    pdrInvariants();
});

it('৳1,000 paid, ৳300 refunded → due 0, and every due_total reader sees 0', function (): void {
    $order = pdrSale([$this->mid->id => 1, $this->third->id => 1], '1000.00', '1000.00');

    $refund = pdrReturn($order, $this->third->id);
    expect($refund)->not->toBeNull()->and($refund->amount->toDecimal())->toBe('300.00');
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/approve")->assertOk();
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/pay", ['method' => 'cash'], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()->assertJsonPath('status', 'completed');

    $order->refresh();
    expect($order->refunded_total->toDecimal())->toBe('300.00')
        ->and($order->due_total->toDecimal())->toBe('0.00') // was ৳300 under grand − paid + refunded
        ->and($order->payment_status)->toBe(OrderPaymentStatus::PartiallyRefunded);

    // Readers: the order-update message's COD amount and the booking queue's COD.
    expect(app(OrderMessageData::class)->variables($order, 'bn')['cod_amount'])->toBe(OrderMessageData::amount(Money::zero()))
        ->and(BookingQueueReadModel::cod($order)->isZero())->toBeTrue()
        ->and(app(PosDues::class)->openDue($order->customer_id)->isZero())->toBeTrue();

    // Fully refunded through the refund: no credit entry.
    expect(pdrReturnLedger($order))->not->toContain('refund:out:300.00:nocash:rec');
    pdrInvariants();
});

it('paid ৳900 of ৳1,000, ৳300 returned → ৳200 refunded, ৳100 credited, nothing owed', function (): void {
    $order = pdrSale([$this->mid->id => 1, $this->third->id => 1], '1000.00', '900.00', '100.00');

    $refund = pdrReturn($order, $this->third->id);

    expect($refund)->not->toBeNull()
        ->and($refund->amount->toDecimal())->toBe('200.00')
        ->and($order->refresh()->due_total->toDecimal())->toBe('0.00')
        ->and(pdrReturnLedger($order))->toContain('refund:out:100.00:nocash:rec');

    $this->postJson("/api/v1/admin/refunds/{$refund->id}/approve")->assertOk();
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/pay", ['method' => 'cash'], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    expect($order->refresh()->due_total->toDecimal())->toBe('0.00');
    pdrInvariants();
});

it('keeps the courier COD of an order still to ship: what is due, never negative', function (): void {
    $prepaid = OrderFixtures::place([OrderFixtures::stockedVariant(5)->id => 1], PaymentMethod::Bkash);
    $payment = Payment::query()->where('order_id', $prepaid->id)->sole();
    DB::transaction(fn () => app(PaymentTransitions::class)->apply($payment, new GatewayResult(PaymentStatus::Paid, amount: $payment->amount, transactionId: 'TRX-PDR')));
    $cod = OrderFixtures::place([OrderFixtures::stockedVariant(5)->id => 1]);

    expect(app(ShippableOrders::class)->find($prepaid->id)->codAmount->isZero())->toBeTrue()
        ->and(app(ShippableOrders::class)->find($cod->id)->codAmount->equals($cod->grand_total))->toBeTrue();
});
