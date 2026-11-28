<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\Actions\EarnPointsForOrder;
use App\Domain\Loyalty\Actions\RebuildLoyaltyAccounts;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Exceptions\LoyaltyLedgerViolation;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\LoyaltyInvariant;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Events\OrderReturned;
use App\Domain\Ordering\Events\RefundApproved;
use App\Domain\Ordering\Models\Order;
use App\Models\Exceptions\ImmutableRecordException;
use App\Support\DhakaDate;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Loyalty\LoyaltyKit;

/*
 * Earning (Figma B · 50; owner decision 2026-11-28: earn only). Points are earned on delivery
 * through OrderDelivered (rules 2 and 10), never twice, and taken back on a refund or a return.
 */

function balanceOf(int $customerId): int
{
    return (int) LoyaltyAccount::query()->whereKey($customerId)->value('points_balance');
}

it('earns nothing while the program is off — the placeholder default', function (): void {
    $order = LoyaltyKit::deliveredOrder();
    LoyaltyKit::deliver($order);

    expect(LoyaltyTransaction::query()->count())->toBe(0);
});

it('earns points per ৳100 of goods after discounts, delivery excluded, rounding down', function (): void {
    LoyaltyKit::programOn(['first_order_bonus_enabled' => false]);
    $order = LoyaltyKit::deliveredOrder('2050.00', discount: '100.00'); // goods after discount ৳1,950
    LoyaltyKit::deliver($order);

    $row = LoyaltyTransaction::query()->sole();
    expect($row->type)->toBe(LoyaltyEntryType::Earned)
        ->and($row->points)->toBe(19)
        ->and($row->basis_amount->toDecimal())->toBe('1950.00')
        ->and($row->order_id)->toBe($order->id)
        ->and($row->tier_code)->toBe('member')
        ->and($row->occurred_on->format('Y-m-d'))->toBe(DhakaDate::dayOf($order->delivered_at))
        ->and(balanceOf($order->customer_id))->toBe(19);
    expect(LoyaltyInvariant::violations())->toBe([]);
});

it('rounds to the nearest point when the owner chooses it', function (): void {
    LoyaltyKit::programOn(['first_order_bonus_enabled' => false, 'rounding' => 'nearest']);
    $order = LoyaltyKit::deliveredOrder('1950.00');
    LoyaltyKit::deliver($order);

    expect(LoyaltyTransaction::query()->sole()->points)->toBe(20);
});

it('does not double-earn when OrderDelivered is replayed', function (): void {
    LoyaltyKit::programOn();
    $order = LoyaltyKit::deliveredOrder('5000.00');
    LoyaltyKit::deliver($order);
    LoyaltyKit::deliver($order);
    app(EarnPointsForOrder::class)->handle($order->id);

    expect(LoyaltyTransaction::query()->where('type', 'earned')->count())->toBe(1)
        ->and(LoyaltyTransaction::query()->where('type', 'bonus')->count())->toBe(1)
        ->and(balanceOf($order->customer_id))->toBe(50 + 200);
    expect(LoyaltyInvariant::violations())->toBe([]);
});

it('credits the first-order bonus once, with the first delivered order only', function (): void {
    LoyaltyKit::programOn();
    $customer = Customer::factory()->create();
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('1000.00', $customer));
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('1000.00', $customer));

    expect(LoyaltyTransaction::query()->where('type', 'bonus')->count())->toBe(1)
        ->and(balanceOf($customer->id))->toBe(10 + 10 + 200);
});

it('multiplies by the tier the 12-month spend before the order reaches', function (): void {
    LoyaltyKit::programOn(['first_order_bonus_enabled' => false]);
    $customer = Customer::factory()->create();
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('8000.00', $customer)); // member: 80
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('1000.00', $customer)); // now silver 1.5×: 15

    $rows = LoyaltyTransaction::query()->orderBy('id')->get();
    expect($rows->pluck('points')->all())->toBe([80, 15])
        ->and($rows[1]->tier_code)->toBe('silver');
});

it('earns nothing on an order that is not delivered, a POS sale with POS off, or a walk-in', function (): void {
    LoyaltyKit::programOn();
    $pending = Order::factory()->status(OrderStatus::Shipped)->create(['delivered_at' => null]);
    LoyaltyKit::deliver($pending);
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder(source: OrderSource::Pos));
    $walkIn = Customer::factory()->create(['phone' => '+8801000000000']);
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder(customer: $walkIn));

    expect(LoyaltyTransaction::query()->count())->toBe(0);
});

it('earns on a POS sale once POS earning is on', function (): void {
    LoyaltyKit::programOn(['earn_pos' => true, 'first_order_bonus_enabled' => false]);
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('3000.00', source: OrderSource::Pos));

    expect(LoyaltyTransaction::query()->sole()->points)->toBe(30);
});

it('takes back a share of the points on a partial refund, and no more than is left', function (): void {
    LoyaltyKit::programOn(['first_order_bonus_enabled' => false]);
    $order = LoyaltyKit::deliveredOrder('4000.00'); // 40 points
    LoyaltyKit::deliver($order);

    event(new RefundApproved(91, $order->id, '1000.00', DhakaDate::today(), true));
    event(new RefundApproved(91, $order->id, '1000.00', DhakaDate::today(), true)); // replay
    expect(balanceOf($order->customer_id))->toBe(30);

    event(new RefundApproved(92, $order->id, '9000.00', DhakaDate::today(), true)); // more than the rest
    expect(balanceOf($order->customer_id))->toBe(0)
        ->and(LoyaltyTransaction::query()->where('type', 'reversed')->sum('basis_amount'))->toEqual(-4000);
    expect(LoyaltyInvariant::violations())->toBe([]);
});

it('ignores a refund on an order that was never delivered', function (): void {
    LoyaltyKit::programOn();
    $order = LoyaltyKit::deliveredOrder();
    event(new RefundApproved(93, $order->id, '500.00', DhakaDate::today(), false));

    expect(LoyaltyTransaction::query()->count())->toBe(0);
});

it('takes back everything left, and the first-order bonus, when the order is returned', function (): void {
    LoyaltyKit::programOn();
    $order = LoyaltyKit::deliveredOrder('4000.00'); // 40 + 200 bonus
    LoyaltyKit::deliver($order);
    event(new RefundApproved(94, $order->id, '1000.00', DhakaDate::today(), true)); // −10

    event(new OrderReturned($order->id, $order->customer_id, 'delivered', 'returned'));
    event(new OrderReturned($order->id, $order->customer_id, 'delivered', 'returned')); // replay

    expect(balanceOf($order->customer_id))->toBe(0)
        ->and(LoyaltyTransaction::query()->where('type', 'reversed')->pluck('points')->sort()->values()->all())->toBe([-200, -30, -10]);
    expect(LoyaltyInvariant::violations())->toBe([]);
});

it('keeps the ledger append-only (rule 8)', function (): void {
    LoyaltyKit::programOn();
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder());
    $row = LoyaltyTransaction::query()->firstOrFail();

    expect(fn () => $row->forceFill(['points' => 999])->save())->toThrow(LoyaltyLedgerViolation::class)
        ->and(fn () => $row->delete())->toThrow(LoyaltyLedgerViolation::class)
        ->and(fn () => LoyaltyTransaction::query()->update(['points' => 1]))->toThrow(ImmutableRecordException::class);
});

it('holds the invariant: balance = Σ ledger points, and a rebuild reproduces the projection', function (): void {
    LoyaltyKit::programOn();
    $a = Customer::factory()->create();
    $b = Customer::factory()->create();
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('2500.00', $a));
    LoyaltyKit::deliver(LoyaltyKit::deliveredOrder('9000.00', $b));
    $order = LoyaltyKit::deliveredOrder('1200.00', $a);
    LoyaltyKit::deliver($order);
    event(new RefundApproved(95, $order->id, '600.00', DhakaDate::today(), true));

    $before = LoyaltyAccount::query()->orderBy('customer_id')->pluck('points_balance', 'customer_id')->all();
    expect(LoyaltyInvariant::violations())->toBe([]);

    DB::table('loyalty_accounts')->update(['points_balance' => 0, 'points_earned' => 0]);
    expect(LoyaltyInvariant::violations())->not->toBe([]);

    app(RebuildLoyaltyAccounts::class)->handle();
    expect(LoyaltyAccount::query()->orderBy('customer_id')->pluck('points_balance', 'customer_id')->all())->toBe($before)
        ->and(LoyaltyInvariant::violations())->toBe([]);
});
