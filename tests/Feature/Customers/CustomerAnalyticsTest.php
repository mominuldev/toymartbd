<?php

declare(strict_types=1);

use App\Domain\Customer\Actions\RebuildCustomerAggregates;
use App\Domain\Customer\Enums\CustomerSegment;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Support\SegmentThresholds;
use App\Domain\Customer\Support\WalkInCustomer;
use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Enums\Direction;
use App\Domain\Finance\Enums\LedgerEntryType;
use App\Domain\Finance\Reports\Enums\ReportGranularity;
use App\Domain\Finance\Reports\LedgerTotals;
use App\Domain\Finance\Reports\ReportPeriod;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Reporting\Queries\Customers\CustomerAnalytics;
use App\Domain\Reporting\Queries\Customers\CustomerLedgerValues;
use App\Domain\Reporting\Queries\Dashboard\PlacedOrders as DashboardPlacedOrders;
use App\Domain\Reporting\Queries\Sales\SalesAnalytics;
use App\Domain\Reporting\Support\DateRange;
use App\Models\Enums\Permission as P;
use App\Models\Enums\Role;
use App\Support\DhakaDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Finance\FinanceKit;
use Tests\Support\RoleMatrix;

/*
 * Customer analytics (P8): lifetime value from the ledger (never placed value), Dhaka-month
 * cohorts, repeat-purchase rate, segments, and the 403 matrix.
 */

/** A delivered order for this customer through the real state machine, so the ledger is written. */
function caDelivered(Customer $customer): Order
{
    $order = FinanceKit::shippedOrder();
    $order->forceFill(['customer_id' => $customer->id])->saveQuietly();

    return FinanceKit::deliver($order->refresh());
}

it('guards the customer analytics endpoint: reports.view and customers.view', function (): void {
    foreach (Role::cases() as $role) {
        $allowed = RoleMatrix::allows($role, P::ReportsView) && RoleMatrix::allows($role, P::CustomersView);
        RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson('/api/v1/admin/reports/customers'));
    }
});

it('answers 400 to an unlisted parameter, an unknown preset or a malformed date', function (): void {
    FinanceKit::actingAs(Role::Manager);

    foreach (['filter[x]=1', 'range=forever', 'range=7d&from=2026-11-01', 'range=custom&from=2026-11-01', 'range=custom&from=2026-02-30&to=2026-03-01', 'sort=ltv'] as $query) {
        $this->getJson('/api/v1/admin/reports/customers?'.$query)->assertStatus(400);
    }
    $this->getJson('/api/v1/admin/reports/customers?range=this_month')->assertOk()->assertJsonPath('range.preset', 'this_month');
});

it('reports lifetime value equal to the ledger, to the poisha, for a seeded month', function (): void {
    $user = FinanceKit::actingAs(Role::SuperAdmin);
    $alice = Customer::factory()->create(['name' => 'Alice']);
    $bilkis = Customer::factory()->create(['name' => 'Bilkis']);
    $chaity = Customer::factory()->create(['name' => 'Chaity']);
    caDelivered($alice);
    caDelivered($alice);
    caDelivered($alice);
    caDelivered($bilkis);
    // Placed or shipped but not delivered: never part of lifetime value (rule 10).
    $pending = FinanceKit::shippedOrder();
    $pending->forceFill(['customer_id' => $chaity->id])->saveQuietly();
    Order::factory()->for($chaity)->total('9999.99')->create();
    app(RebuildCustomerAggregates::class)->handle();

    $period = ReportPeriod::of(substr(DhakaDate::today(), 0, 8).'01', DhakaDate::today());
    $ledger = app(LedgerTotals::class)->recognisedByType($period);
    $ledgerLtv = Money::zero();
    foreach (['sale_revenue', 'discount_given', 'refund'] as $type) {
        $ledgerLtv = $ledgerLtv->plus($ledger[$type] ?? Money::zero());
    }

    $values = app(CustomerAnalytics::class)->lifetimeValues();
    $sum = array_reduce($values, static fn (Money $c, Money $m): Money => $c->plus($m), Money::zero());
    expect($sum->toDecimal())->toBe($ledgerLtv->toDecimal())
        ->and($ledgerLtv->toDecimal())->toBe('4400.00') // 4 deliveries × (1200 − 100 discount); shipping excluded
        ->and($values[$alice->id]->toDecimal())->toBe('3300.00')
        ->and($values)->not->toHaveKey($chaity->id);

    $list = collect($this->getJson('/api/v1/admin/customers?sort=-lifetime_value')->assertOk()->json('data'))->keyBy('name');
    expect($list['Alice']['lifetime_value'])->toBe('3300.00')
        ->and($list['Bilkis']['lifetime_value'])->toBe('1100.00')
        ->and($list['Chaity']['lifetime_value'])->toBe('0.00');

    $profile = $this->getJson("/api/v1/admin/customers/{$alice->id}")->assertOk()->json('stats');
    expect($profile['lifetime_value'])->toBe('3300.00')
        ->and($profile['average_order_value'])->toBe('1100.00')
        ->and($profile['delivered_orders_count'])->toBe(3);

    $report = $this->getJson('/api/v1/admin/reports/customers')->assertOk();
    expect($report->json('lifetime_value.total'))->toBe('4400.00')
        ->and($report->json('lifetime_value.customers_with_value'))->toBe(2)
        ->and($report->json('lifetime_value.median'))->toBe('2200.00')
        ->and($report->json('top_customers.0.name'))->toBe('Alice')
        ->and($report->json('top_customers.0.phone_masked'))->toMatch('/^01\d\*{4}\d{4}$/')
        ->and($report->json('repeat_purchase'))->toBe(['customers_with_delivered' => 2, 'repeat_customers' => 1, 'rate' => '50.00']);
    FinanceKit::assertFinanceInvariant();
    expect($user)->not->toBeNull();
});

it('builds acquisition cohorts on Dhaka month edges, not UTC', function (): void {
    CarbonImmutable::setTestNow(CarbonImmutable::parse('2026-12-15 06:00:00', 'UTC'));
    $make = static function (string $utc, ?Customer $customer = null, OrderStatus $status = OrderStatus::Pending): Customer {
        $customer ??= Customer::factory()->create();
        Order::factory()->for($customer)->status($status)->create(['created_at' => $utc, 'placed_at' => $utc]);

        return $customer;
    };

    // 30 Sep 18:30 UTC is 1 Oct 00:30 in Dhaka → the October cohort.
    $oct1 = $make('2026-09-30 18:30:00');
    // 31 Oct 17:59 UTC is still 31 Oct 23:59 in Dhaka → October; it orders again on 1 Nov (Dhaka).
    $oct2 = $make('2026-10-31 17:59:00');
    $make('2026-10-31 18:00:00', $oct2);
    // 30 Sep 17:59 UTC is 30 Sep 23:59 Dhaka → September, outside the range.
    $sep = $make('2026-09-30 17:59:00');
    $make('2026-11-20 10:00:00', $sep);
    // A cancelled first order does not acquire anyone; the November order does.
    $nov = $make('2026-10-15 10:00:00', null, OrderStatus::Cancelled);
    $make('2026-11-05 10:00:00', $nov);

    $cohorts = app(CustomerAnalytics::class)->cohorts(DateRange::custom('2026-10-01', '2026-11-30'));

    expect(array_column($cohorts, 'month'))->toBe(['2026-10', '2026-11'])
        ->and($cohorts[0]['customers'])->toBe(2)
        ->and($cohorts[0]['retention'])->toBe([
            ['offset' => 0, 'month' => '2026-10', 'customers' => 2, 'rate' => '100.00'],
            ['offset' => 1, 'month' => '2026-11', 'customers' => 1, 'rate' => '50.00'],
            ['offset' => 2, 'month' => '2026-12', 'customers' => 0, 'rate' => '0.00'],
        ])
        ->and($cohorts[1]['customers'])->toBe(1)
        ->and($cohorts[1]['retention'][0]['rate'])->toBe('100.00');
    expect($oct1->id)->toBeInt();

    CarbonImmutable::setTestNow();
});

it('counts first-time and returning customers inside the range', function (): void {
    $old = Customer::factory()->create();
    Order::factory()->for($old)->create(['created_at' => now()->subDays(60), 'placed_at' => now()->subDays(60)]);
    Order::factory()->for($old)->create(['created_at' => now()->subDays(2)]);
    $new = Customer::factory()->create();
    Order::factory()->for($new)->create(['created_at' => now()->subDays(1)]);

    expect(app(CustomerAnalytics::class)->period(DateRange::fromPreset('7d')))
        ->toBe(['customers' => 2, 'new_customers' => 1, 'returning_customers' => 1, 'returning_share' => '50.00']);
});

it('assigns segments by the placeholder thresholds, in precedence order, the same in PHP and SQL', function (): void {
    $t = SegmentThresholds::fromConfig();
    $now = CarbonImmutable::now('UTC');
    expect($t->classify(0, null, Money::zero(), $now))->toBe(CustomerSegment::NoOrders)
        ->and($t->classify(5, $now->subDays(200), Money::of('90000.00'), $now))->toBe(CustomerSegment::Lapsed)
        ->and($t->classify(5, $now->subDays(100), Money::of('90000.00'), $now))->toBe(CustomerSegment::AtRisk)
        ->and($t->classify(1, $now->subDays(1), Money::of('15000.00'), $now))->toBe(CustomerSegment::Vip)
        ->and($t->classify(1, $now->subDays(1), Money::of('14999.99'), $now))->toBe(CustomerSegment::New)
        ->and($t->classify(2, $now->subDays(89), Money::zero(), $now))->toBe(CustomerSegment::Active);

    config(['customers.segments.at_risk_after_days' => 30]);
    $customer = Customer::factory()->create();
    Order::factory()->for($customer)->count(2)->create(['created_at' => now()->subDays(40), 'placed_at' => now()->subDays(40)]);
    app(RebuildCustomerAggregates::class)->handle();

    $segments = collect(app(CustomerAnalytics::class)->segments(CarbonImmutable::now('UTC')))->keyBy('segment');
    expect($segments['at_risk']['customers'])->toBe(1)
        ->and($segments->keys()->all())->toBe(['no_orders', 'lapsed', 'at_risk', 'vip', 'new', 'active'])
        ->and(DB::table('customers')->count())->toBe(1);
});

it('leaves the POS walk-in row out of every customer figure, but keeps its sales in revenue (audit FU-Q4)', function (): void {
    FinanceKit::actingAs(Role::SuperAdmin);
    $walkIn = Customer::factory()->create(['name' => 'Walk-in customer', 'phone' => WalkInCustomer::PHONE]);
    $alice = Customer::factory()->create(['name' => 'Alice']);
    // Three anonymous counter sales on the shared row, one real customer.
    caDelivered($walkIn);
    caDelivered($walkIn);
    caDelivered($walkIn);
    caDelivered($alice);
    app(RebuildCustomerAggregates::class)->handle();
    $range = DateRange::fromPreset('7d');

    $r = app(CustomerAnalytics::class)->report($range);
    expect(array_column($r['top_customers'], 'name'))->toBe(['Alice'])
        ->and(array_sum(array_column($r['segments'], 'customers')))->toBe(Customer::query()->count() - 1) // all but the walk-in row
        ->and($r['lifetime_value']['customers_with_value'])->toBe(1)
        ->and($r['lifetime_value']['total'])->toBe('1100.00')
        ->and($r['repeat_purchase'])->toBe(['customers_with_delivered' => 1, 'repeat_customers' => 0, 'rate' => '0.00'])
        ->and($r['period']['customers'])->toBe(1);

    $sales = app(SalesAnalytics::class)->report($range, ReportGranularity::Day, false);
    expect($sales['summary']['customers'])->toBe(['customers' => 1, 'returning' => 0, 'new' => 1, 'repeat_rate' => '0.00']);

    $placed = app(DashboardPlacedOrders::class)->scan($range, ReportGranularity::Day);
    expect($placed['customer_ids'])->toBe([$alice->id])
        ->and($placed['count'])->toBe(4); // the walk-in's sales still count as orders
});

it('calls a customer whose first order was cancelled new, on every screen and in the projection (audit FU-Q5)', function (): void {
    FinanceKit::actingAs(Role::SuperAdmin);
    $c = Customer::factory()->create();
    Order::factory()->for($c)->create(['status' => OrderStatus::Cancelled, 'placed_at' => now()->subDays(20), 'created_at' => now()->subDays(20)]);
    // Placed 2 days ago, its row written later (created_at differs from placed_at).
    Order::factory()->for($c)->create(['placed_at' => now()->subDays(2), 'created_at' => now()->subDays(2)]);
    app(RebuildCustomerAggregates::class)->handle();
    $range = DateRange::fromPreset('7d');

    expect(app(CustomerAnalytics::class)->period($range))->toMatchArray(['customers' => 1, 'new_customers' => 1, 'returning_customers' => 0])
        ->and(app(SalesAnalytics::class)->report($range, ReportGranularity::Day, false)['summary']['customers'])->toMatchArray(['customers' => 1, 'new' => 1, 'returning' => 0]);

    $placed = app(DashboardPlacedOrders::class);
    expect($placed->customers($range, ReportGranularity::Day, $placed->scan($range, ReportGranularity::Day)['customer_ids']))
        ->toMatchArray(['new' => 1, 'returning' => 0])
        ->and($c->refresh()->first_order_at?->toDateString())->toBe(now()->subDays(2)->toDateString());
});

it('stores lifetime value on the customer, kept equal to the ledger through delivery and refund (audit FU-Q6)', function (): void {
    FinanceKit::actingAs(Role::SuperAdmin);
    [$a, $b, $c] = [Customer::factory()->create(), Customer::factory()->create(), Customer::factory()->create()];
    $order = caDelivered($a);
    caDelivered($a);
    caDelivered($b);
    caDelivered($b);
    caDelivered($b);
    caDelivered($c);
    $stored = static fn (Customer $x): string => $x->refresh()->lifetime_value->toDecimal();

    // No rebuild: the delivery's ledger entries refreshed the stored value.
    expect([$stored($a), $stored($b), $stored($c)])->toBe(['2200.00', '3300.00', '1100.00']);

    // A recognised refund on one of A's orders lowers A's stored value at once.
    DB::transaction(fn () => app(Ledger::class)->record(new LedgerEntry(
        type: LedgerEntryType::Refund,
        direction: Direction::Out,
        amount: Money::of('300.00'),
        occurredOn: DhakaDate::todayDate(),
        sourceType: 'order_reversal',
        sourceId: $order->id,
        isCashMovement: false,
        isRecognisedRevenue: true,
    )));
    expect($stored($a))->toBe('1900.00');

    // Every stored value equals the ledger definition, and the page's SQL aggregates read it.
    $ledger = CustomerLedgerValues::subquery()->pluck('lifetime_value', 'orders.customer_id')
        ->map(static fn (mixed $v): string => CustomerLedgerValues::money($v)->toDecimal())->all();
    $values = array_map(static fn (Money $m): string => $m->toDecimal(), app(CustomerAnalytics::class)->lifetimeValues());
    ksort($ledger);
    ksort($values);
    expect($values)->toBe($ledger);

    $distribution = app(CustomerAnalytics::class)->distribution();
    expect($distribution['customers_with_value'])->toBe(3)
        ->and($distribution['total'])->toBe('6300.00')
        ->and($distribution['median'])->toBe('1900.00') // odd count: the middle value
        ->and(array_sum(array_column($distribution['buckets'], 'customers')))->toBe(3)
        ->and(array_column(app(CustomerAnalytics::class)->topCustomers(), 'id'))->toBe([$b->id, $a->id, $c->id]);
});
