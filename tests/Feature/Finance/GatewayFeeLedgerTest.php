<?php

declare(strict_types=1);

use App\Domain\Finance\Actions\RecordGatewayFees;
use App\Domain\Finance\Reconciliation\OrderProfitBreakdown;
use App\Domain\Finance\Reports\ProfitAndLoss;
use App\Domain\Finance\Reports\ReportPeriod;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Services\OrderTransitions;
use App\Domain\Payment\DTOs\GatewayResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Events\PaymentStatusChanged;
use App\Domain\Payment\Gateways\Sslcommerz\SslcommerzGateway;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentTransitions;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Payment\Sslcommerz\Fixtures;

/*
 * The online gateway's fee in the ledger (DATABASE-DESIGN §3.7 "gateway fee"): booked once
 * the payment is captured and the order delivered (§7 invariant 6), as a recognised, NON-cash `gateway_fee` (rule 10) under the
 * payment, so the order's profit, order_financials and the P&L all carry it — and the
 * invariant "order financials equal the ledger" (§7.2) still holds.
 */

beforeEach(function (): void {
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
});

function gfPaidOnline(Order $order, ?Money $fee, string $amount = '1170.00'): Payment
{
    $payment = Payment::factory()->create([
        'order_id' => $order->id, 'method' => PaymentMethod::Sslcommerz, 'gateway' => 'sslcommerz', 'amount' => $amount,
        'status' => PaymentStatus::Initiated, 'transaction_id' => $order->number.'-P1',
    ]);

    return DB::transaction(static fn (): Payment => app(PaymentTransitions::class)->apply(
        $payment, new GatewayResult(PaymentStatus::Paid, amount: Money::of($amount), transactionId: $payment->transaction_id, gatewayReference: 'BANK-1', fee: $fee),
    ));
}

/** @return list<array<string, mixed>> */
function gfRows(int $paymentId): array
{
    return DB::table('financial_transactions')->where('source_type', 'payment')->where('source_id', $paymentId)
        ->get(['type', 'direction', 'amount', 'is_cash_movement', 'is_recognised_revenue', 'occurred_on'])
        ->map(static fn ($r): array => [
            'type' => $r->type, 'direction' => $r->direction, 'amount' => number_format((float) $r->amount, 2, '.', ''),
            'cash' => (bool) $r->is_cash_movement, 'recognised' => (bool) $r->is_recognised_revenue, 'on' => substr((string) $r->occurred_on, 0, 10),
        ])->all();
}

it('books nothing on capture, then one fee on delivery: out, recognised, not cash, dated the Dhaka delivery day', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'UTC'));
    $order = FinanceKit::shippedOrder('sslcommerz');
    $payment = gfPaidOnline($order, Money::of('29.25'));
    expect(gfRows($payment->id))->toBe([]);

    $this->travelTo(CarbonImmutable::parse('2026-11-22 19:30', 'UTC')); // 01:30 on the 23rd in Dhaka
    FinanceKit::deliver($order);
    $expected = [[
        'type' => 'gateway_fee', 'direction' => 'out', 'amount' => '29.25', 'cash' => false, 'recognised' => true, 'on' => '2026-11-23',
    ]];
    expect(gfRows($payment->id))->toBe($expected);

    // A replayed capture, replayed capture event and replayed delivery event add nothing.
    DB::transaction(fn () => app(PaymentTransitions::class)->apply($payment, new GatewayResult(PaymentStatus::Paid, amount: Money::of('1170.00'), fee: Money::of('29.25'))));
    PaymentStatusChanged::dispatch($payment->id, $order->id, 'sslcommerz', 'initiated', 'paid', '1170.00');
    app(RecordGatewayFees::class)->handle($order->id);
    expect(gfRows($payment->id))->toBe($expected);
    FinanceKit::assertFinanceInvariant();
});

it('books the fee on the capture day when the payment is captured after delivery', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-20 10:00', 'UTC'));
    $order = FinanceKit::deliver(FinanceKit::shippedOrder('sslcommerz'));
    $this->travelTo(CarbonImmutable::parse('2026-11-22 10:00', 'UTC'));
    $payment = gfPaidOnline($order, Money::of('29.25'));

    expect(gfRows($payment->id))->toHaveCount(1)->and(gfRows($payment->id)[0]['on'])->toBe('2026-11-22');
    FinanceKit::assertFinanceInvariant();
});

it('books nothing for a paid order cancelled before delivery: no ledger row, both sides zero (§7.6)', function (): void {
    $order = Order::factory()->status(OrderStatus::Confirmed)->create(['payment_method' => 'sslcommerz', 'grand_total' => '1170.00', 'due_total' => '1170.00']);
    $payment = gfPaidOnline($order, Money::of('29.25'));
    DB::transaction(fn () => app(OrderTransitions::class)->transition($order->refresh(), OrderStatus::Cancelled));
    app(RecordGatewayFees::class)->handle($order->id);

    $row = collect(app(OrderProfitBreakdown::class)->rows([$order->id]))->sole();
    expect($order->refresh()->status)->toBe(OrderStatus::Cancelled)
        ->and($payment->refresh()->fee_amount->toDecimal())->toBe('29.25')
        ->and(DB::table('financial_transactions')->count())->toBe(0)
        ->and($row->order['gateway_fees']->toDecimal())->toBe('0.00')
        ->and($row->mismatched)->toBe([])
        ->and($row->orderNet->toDecimal())->toBe('0.00')
        ->and($row->ledgerNet->toDecimal())->toBe('0.00')
        ->and($row->agrees())->toBeTrue();
    FinanceKit::assertFinanceInvariant();
});

it('carries the fee into the order breakdown, order_financials and the P&L — both sides agree', function (): void {
    $order = FinanceKit::shippedOrder('sslcommerz');
    gfPaidOnline($order, Money::of('29.25'));
    FinanceKit::deliver($order);

    $row = collect(app(OrderProfitBreakdown::class)->rows([$order->id]))->sole();
    // 1100 − 700 COGS + 70 shipping − 29.25 fee = 440.75 (discount is inside line_total: 1200 − 100).
    expect($row->order['gateway_fees']->toDecimal())->toBe('29.25')
        ->and($row->ledger['gateway_fees']->toDecimal())->toBe('29.25')
        ->and($row->mismatched)->toBe([])
        ->and($row->orderNet->toDecimal())->toBe('440.75')
        ->and($row->ledgerNet->toDecimal())->toBe('440.75')
        ->and($row->projectionNet?->toDecimal())->toBe('440.75')
        ->and($row->agrees())->toBeTrue();

    $day = now('Asia/Dhaka')->toDateString();
    $this->artisan('toymart:finance:rollup', ['--from' => $day, '--to' => $day])->assertSuccessful();
    $statement = app(ProfitAndLoss::class)->statement(ReportPeriod::of($day, $day), 'none');
    $line = collect($statement['blocks'])->flatMap(static fn (array $b): array => $b['rows'])->firstWhere('key', 'gateway_fees');
    expect($line['amount']->toDecimal())->toBe('-29.25')
        ->and($statement['totals']['net_profit']->toDecimal())->toBe('440.75')
        ->and(app(OrderProfitBreakdown::class)->period(ReportPeriod::of($day, $day))['agrees'])->toBeTrue()
        ->and(DB::table('daily_financial_summaries')->where('summary_date', $day)->value('gateway_fee'))->toEqual('29.25');

    FinanceKit::assertFinanceInvariant();
});

it('keeps the fee out of cash: no cash entry for the payment', function (): void {
    $order = FinanceKit::shippedOrder('sslcommerz');
    $payment = gfPaidOnline($order, Money::of('29.25'));
    FinanceKit::deliver($order);

    expect(gfRows($payment->id))->toHaveCount(1)
        ->and(DB::table('financial_transactions')->where('is_cash_movement', true)->count())->toBe(0);
});

it('books nothing for a zero or unknown fee (COD, a driver that reports none)', function (): void {
    $onlineOrder = FinanceKit::shippedOrder('sslcommerz');
    $online = gfPaidOnline($onlineOrder, null);
    FinanceKit::deliver($onlineOrder);
    $cod = FinanceKit::deliver(FinanceKit::shippedOrder());

    expect(gfRows($online->id))->toBe([])
        ->and(DB::table('financial_transactions')->where('type', 'gateway_fee')->count())->toBe(0)
        ->and(DB::table('order_financials')->where('order_id', $cod->id)->value('gateway_fee'))->toEqual('0.00');
    FinanceKit::assertFinanceInvariant();
});

it('books the SSLCommerz fee from the validation re-query (amount − store_amount)', function (): void {
    Fixtures::configure();
    $order = FinanceKit::shippedOrder('sslcommerz');
    $payment = Payment::factory()->create([
        'order_id' => $order->id, 'method' => PaymentMethod::Sslcommerz, 'gateway' => 'sslcommerz', 'amount' => '1170.00',
        'status' => PaymentStatus::Initiated, 'transaction_id' => $order->number.'-P1',
    ]);
    // 2.5% of 1170 = 29.25 → store_amount 1140.75.
    Http::fake([Fixtures::SANDBOX.'/*' => Http::response(Fixtures::load('query.valid', Fixtures::values($payment)))]);

    $result = app(SslcommerzGateway::class)->verify($payment);
    DB::transaction(fn () => app(PaymentTransitions::class)->apply($payment, $result));
    FinanceKit::deliver($order);

    expect(gfRows($payment->id))->toHaveCount(1)
        ->and(gfRows($payment->id)[0]['amount'])->toBe('29.25');
    FinanceKit::assertFinanceInvariant();
});
