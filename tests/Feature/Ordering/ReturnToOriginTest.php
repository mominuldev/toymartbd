<?php

declare(strict_types=1);

use App\Domain\Finance\Models\FinancialTransaction;
use App\Domain\Fulfilment\Actions\ApplyCourierStatus;
use App\Domain\Fulfilment\Actions\RequestShipment;
use App\Domain\Fulfilment\DTOs\CourierStatusResult;
use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Models\CourierTrackingEvent;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Inventory\Actions\ReconcileStockLevels;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Ordering\Actions\MarkOrderDelivered;
use App\Domain\Ordering\Actions\MarkOrderShipped;
use App\Domain\Ordering\Actions\RecordReturnToOrigin;
use App\Domain\Ordering\Actions\TransitionOrder;
use App\Domain\Ordering\Enums\FulfillmentStatus;
use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Enums\OrderPaymentStatus;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Events\ManualReturnChargeEntered;
use App\Domain\Ordering\Exceptions\InvalidOrderTransition;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Ordering\Support\OrderFixtures;
use Tests\Feature\Orders\Support;
use Tests\Support\CourierFixtures;
use Tests\Support\RoleMatrix;

/*
 * Manual failed delivery / return to origin: staff record that a shipped parcel came back
 * to the shop. It reuses the courier-return path — `courier_return_in` at the cost snapshot,
 * open COD cancelled, order and fulfilment `returned`, never revenue — and, for a courier
 * shipment the courier never reported, the shipment's own return with the provider's return
 * charge. Both invariants hold after every path.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->a = OrderFixtures::stockedVariant(10, '600.00', '350.00');
    $this->b = OrderFixtures::stockedVariant(5, '900.00', '500.00');
});

function rtoLevel(int $variantId): StockLevel
{
    return StockLevel::query()->where('variant_id', $variantId)->where('location_id', StockLocation::defaultId())->sole();
}

function rtoShipped(array $lines): Order
{
    $order = app(TransitionOrder::class)->handle(OrderFixtures::place($lines), OrderStatus::Confirmed);

    return app(MarkOrderShipped::class)->handle($order, 'Own rider');
}

function rtoInvariants(): void
{
    Support::assertStockInvariants();
    FinanceKit::assertFinanceInvariant();
    expect(app(ReconcileStockLevels::class)->handle())->toMatchArray(['drift_count' => 0, 'reserved_checked' => true]);
}

/** @return list<string> the order's and its shipments' ledger rows, compactly */
function rtoLedger(int $orderId): array
{
    $shipmentIds = Shipment::query()->where('order_id', $orderId)->pluck('id');

    return FinancialTransaction::query()
        ->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('source_type', ['order', 'order_reversal', 'order_courier_return'])->where('source_id', $orderId))
            ->orWhere(fn ($w) => $w->where('source_type', 'shipment')->whereIn('source_id', $shipmentIds)))
        ->orderBy('id')->get()
        ->map(fn (FinancialTransaction $t): string => "{$t->source_type}:{$t->type->value}:{$t->direction->value}:{$t->amount->toDecimal()}:".($t->is_cash_movement ? 'cash' : 'nocash').':'.($t->is_recognised_revenue ? 'rec' : 'norec'))
        ->all();
}

it('returns a manually shipped order: courier_return_in at the snapshot cost, COD cancelled, no ledger rows', function (): void {
    $user = Support::actingAs(Role::OrderOperator);
    $order = rtoShipped([$this->b->id => 1, $this->a->id => 3]);
    expect(rtoLevel($this->a->id)->on_hand)->toBe(7)->and(rtoLevel($this->b->id)->on_hand)->toBe(4);

    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused', 'note' => 'গ্রাহক পার্সেল নেননি'], ['Idempotency-Key' => 'rto-key-0001'])
        ->assertOk()
        ->assertJsonPath('status', 'returned')
        ->assertJsonPath('fulfillment_status', 'returned');

    $order->refresh()->load('items', 'payments');
    expect($order->status)->toBe(OrderStatus::Returned)
        ->and($order->returned_at)->not->toBeNull()
        ->and($order->fulfillment_status)->toBe(FulfillmentStatus::Returned)
        ->and($order->payment_status)->toBe(OrderPaymentStatus::Unpaid)
        ->and($order->payments->first()->status)->toBe(PaymentStatus::Cancelled)
        ->and($order->items->pluck('quantity_returned', 'variant_id')->all())->toEqual([$this->a->id => 3, $this->b->id => 1])
        ->and(rtoLevel($this->a->id)->on_hand)->toBe(10)
        ->and(rtoLevel($this->b->id)->on_hand)->toBe(5);

    $in = StockMovement::query()->where('type', StockMovementType::CourierReturnIn->value)->where('reference_id', $order->id)->orderBy('variant_id')->get();
    expect($in)->toHaveCount(2)
        ->and($in->pluck('quantity', 'variant_id')->all())->toEqual([$this->a->id => 3, $this->b->id => 1])
        ->and($in->firstWhere('variant_id', $this->a->id)->unit_cost)->toBe('350.0000');

    // Never delivered: nothing recognised, and a courier booked outside the system has no known charge.
    expect(rtoLedger($order->id))->toBe([]);

    /** @var OrderEvent $move */
    $move = OrderEvent::query()->where('order_id', $order->id)->where('type', OrderEventType::StatusChanged->value)->where('field', 'status')->where('to_status', 'returned')->sole();
    expect($move->user_id)->toBe($user->id)
        ->and($move->description)->toBe('গ্রাহক পার্সেল নেননি')
        ->and($move->meta)->toMatchArray(['courier_return' => true, 'manual' => true, 'failed_delivery_reason' => 'customer_refused'])
        ->and($move->meta)->not->toHaveKey('shipment_id');

    $this->getJson("/api/v1/admin/orders/{$order->id}")->assertOk()
        ->assertJsonFragment(['failed_delivery_reason' => 'customer_refused']);

    rtoInvariants();
});

it('returns a courier shipment the courier never reported, through the same path as a courier return', function (): void {
    CourierFixtures::install('steadfast');
    Support::actingAs(Role::Manager);
    $order = app(TransitionOrder::class)->handle(OrderFixtures::place([$this->a->id => 2]), OrderStatus::Confirmed);
    $shipment = app(RequestShipment::class)->handle($order->id)->refresh();
    app(ApplyCourierStatus::class)->handle($shipment, new CourierStatusResult(ShipmentStatus::InTransit, 'in_transit'));
    expect($order->refresh()->status)->toBe(OrderStatus::Shipped);

    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_unreachable'], ['Idempotency-Key' => 'rto-key-0002'])
        ->assertOk()->assertJsonPath('status', 'returned');

    $shipment->refresh();
    $order->refresh();
    expect($shipment->status)->toBe(ShipmentStatus::Returned)
        ->and($shipment->return_charge?->toDecimal())->toBe('50.00')
        ->and($shipment->provider_status_raw)->toBe('manual_return')
        ->and($order->status)->toBe(OrderStatus::Returned)
        ->and($order->fulfillment_status)->toBe(FulfillmentStatus::Returned)
        ->and(rtoLevel($this->a->id)->on_hand)->toBe(10)
        ->and(StockMovement::query()->where('type', StockMovementType::CourierReturnIn->value)->sole()->quantity)->toBe(2);
    expect(CourierTrackingEvent::query()->where('shipment_id', $shipment->id)->where('normalised_status', 'returned')->sole()->source)->toBe('manual');

    // Exactly the courier-return ledger: the outbound charge stays, the return charge is booked.
    expect(rtoLedger($order->id))->toEqualCanonicalizing([
        'shipment:courier_charge:out:70.00:cash:rec',
        'shipment:courier_return_charge:out:50.00:cash:rec',
    ]);

    $move = OrderEvent::query()->where('order_id', $order->id)->where('field', 'status')->where('to_status', 'returned')->sole();
    expect($move->meta)->toMatchArray([
        'courier_return' => true, 'manual' => true, 'failed_delivery_reason' => 'customer_unreachable', 'shipment_id' => $shipment->id,
    ]);

    // A late courier "returned" afterwards is a replay: nothing moves twice.
    app(ApplyCourierStatus::class)->handle($shipment, new CourierStatusResult(ShipmentStatus::Returned, 'returned'));
    expect(StockMovement::query()->where('type', StockMovementType::CourierReturnIn->value)->count())->toBe(1)
        ->and(rtoLedger($order->id))->toHaveCount(2);

    rtoInvariants();
});

it('refuses an order that is not shipped, and a second return, with a 409 that moves nothing', function (): void {
    Support::actingAs(Role::OrderOperator);
    $confirmed = app(TransitionOrder::class)->handle(OrderFixtures::place([$this->a->id => 1]), OrderStatus::Confirmed);
    $this->postJson("/api/v1/admin/orders/{$confirmed->id}/return-to-origin", ['reason' => 'other'], ['Idempotency-Key' => 'rto-early-1'])
        ->assertStatus(409)->assertJsonPath('type', fn (string $t): bool => str_contains($t, 'conflict'));

    // A delivered order coming back is a customer return, not a failed delivery.
    $delivered = app(MarkOrderDelivered::class)->handle(rtoShipped([$this->a->id => 1]));
    $this->postJson("/api/v1/admin/orders/{$delivered->id}/return-to-origin", ['reason' => 'other'], ['Idempotency-Key' => 'rto-deliv-1'])
        ->assertStatus(409);

    $shipped = rtoShipped([$this->b->id => 2]);
    $this->postJson("/api/v1/admin/orders/{$shipped->id}/return-to-origin", ['reason' => 'wrong_address'], ['Idempotency-Key' => 'rto-twice-1'])->assertOk();
    $this->postJson("/api/v1/admin/orders/{$shipped->id}/return-to-origin", ['reason' => 'wrong_address'], ['Idempotency-Key' => 'rto-twice-2'])->assertStatus(409);

    expect(StockMovement::query()->where('type', StockMovementType::CourierReturnIn->value)->count())->toBe(1)
        ->and(rtoLevel($this->b->id)->on_hand)->toBe(5)
        ->and($confirmed->refresh()->status)->toBe(OrderStatus::Confirmed)
        ->and($delivered->refresh()->status)->toBe(OrderStatus::Delivered);
    expect(fn () => app(RecordReturnToOrigin::class)->handle($confirmed, FailedDeliveryReason::Other))->toThrow(InvalidOrderTransition::class);

    rtoInvariants();
});

it('validates the reason and requires an Idempotency-Key', function (): void {
    Support::actingAs(Role::OrderOperator);
    $order = rtoShipped([$this->a->id => 1]);

    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'other'])->assertStatus(400);
    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", [], ['Idempotency-Key' => 'rto-val-1'])
        ->assertStatus(422)->assertJsonPath('errors.0.field', 'reason');
    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'lost_by_courier'], ['Idempotency-Key' => 'rto-val-2'])
        ->assertStatus(422);
    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'other', 'note' => str_repeat('x', 501)], ['Idempotency-Key' => 'rto-val-3'])
        ->assertStatus(422);

    expect($order->refresh()->status)->toBe(OrderStatus::Shipped);
});

it('offers return_to_origin only on a shipped order', function (): void {
    Support::actingAs(Role::OrderOperator);
    $confirmed = app(TransitionOrder::class)->handle(OrderFixtures::place([$this->a->id => 1]), OrderStatus::Confirmed);
    $shipped = rtoShipped([$this->a->id => 1]);

    expect($this->getJson("/api/v1/admin/orders/{$shipped->id}")->json('available_actions'))->toContain('return_to_origin')
        ->and($this->getJson("/api/v1/admin/orders/{$confirmed->id}")->json('available_actions'))->not->toContain('return_to_origin');
});

it('does not offer return_to_origin to a user without shipments.book', function (): void {
    Support::actingAs(Role::Viewer);
    $shipped = rtoShipped([$this->a->id => 1]);

    expect($this->getJson("/api/v1/admin/orders/{$shipped->id}")->json('available_actions') ?? [])->not->toContain('return_to_origin');
});

describe('the courier return charge staff type (owner decision 2026-11-29)', function (): void {
    it('books a typed charge on an order shipped outside the system once, as a courier return charge', function (): void {
        $user = Support::actingAs(Role::OrderOperator);
        $order = rtoShipped([$this->a->id => 2]);
        expect($this->getJson("/api/v1/admin/orders/{$order->id}")->json('accepts_return_charge'))->toBeTrue();

        $first = $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused', 'return_charge' => '60.00'], ['Idempotency-Key' => 'rto-charge-0001'])
            ->assertOk()->assertJsonPath('status', 'returned');

        // Exactly the courier-return treatment: out, recognised, cash — nothing reversed (never delivered).
        expect(rtoLedger($order->id))->toBe(['order_courier_return:courier_return_charge:out:60.00:cash:rec']);
        $row = FinancialTransaction::query()->where('source_type', 'order_courier_return')->sole();
        expect($row->source_id)->toBe($order->id)
            ->and($row->occurred_on->toDateString())->toBe(App\Support\DhakaDate::dayOf(now()));

        $move = OrderEvent::query()->where('order_id', $order->id)->where('field', 'status')->where('to_status', 'returned')->sole();
        expect($move->user_id)->toBe($user->id)
            ->and($move->meta)->toMatchArray(['manual' => true, 'failed_delivery_reason' => 'customer_refused', 'entered_return_charge' => '60.00']);
        $this->getJson("/api/v1/admin/orders/{$order->id}")->assertOk()
            ->assertJsonFragment(['entered_return_charge' => '60.00'])
            ->assertJsonPath('accepts_return_charge', false);

        // The same Idempotency-Key replays the answer; a replayed event books nothing more.
        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused', 'return_charge' => '60.00'], ['Idempotency-Key' => 'rto-charge-0001'])
            ->assertOk()->assertExactJson($first->json());
        ManualReturnChargeEntered::dispatch($order->id, $order->number, '60.00', now()->toIso8601String(), $user->id);
        expect(rtoLedger($order->id))->toHaveCount(1);

        // A second return with a new key is the usual 409 and books nothing.
        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused', 'return_charge' => '70.00'], ['Idempotency-Key' => 'rto-charge-0002'])
            ->assertStatus(409);
        expect(rtoLedger($order->id))->toHaveCount(1);

        rtoInvariants();
        expect(App\Domain\Ordering\Models\OrderFinancial::query()->where('order_id', $order->id)->first()?->courier_return_charge?->toDecimal())->toBe('60.00');
    });

    it('books nothing for a zero or absent charge', function (string $charge): void {
        Support::actingAs(Role::OrderOperator);
        $order = rtoShipped([$this->a->id => 1]);

        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'wrong_address', 'return_charge' => $charge], ['Idempotency-Key' => 'rto-zero-'.md5($charge)])
            ->assertOk();

        expect(rtoLedger($order->id))->toBe([])
            ->and(OrderEvent::query()->where('order_id', $order->id)->where('field', 'status')->where('to_status', 'returned')->sole()->meta['entered_return_charge'])->toBe('0.00');
        rtoInvariants();
    })->with(['0', '0.00']);

    it('refuses an invalid charge with a 422 that moves nothing', function (mixed $charge): void {
        Support::actingAs(Role::OrderOperator);
        $order = rtoShipped([$this->a->id => 1]);

        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'other', 'return_charge' => $charge], ['Idempotency-Key' => 'rto-bad-'.md5(json_encode($charge))])
            ->assertStatus(422)->assertJsonPath('errors.0.field', 'return_charge');

        expect($order->refresh()->status)->toBe(OrderStatus::Shipped)
            ->and(rtoLedger($order->id))->toBe([]);
    })->with(['negative' => '-5.00', 'text' => 'sixty', 'three decimals' => '12.345', 'over the cap' => '5000.01', 'too many digits' => '10000', 'a number' => 60, 'comma' => '60,00']);

    it('accepts the cap exactly', function (): void {
        Support::actingAs(Role::OrderOperator);
        $order = rtoShipped([$this->a->id => 1]);
        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'other', 'return_charge' => '5000.00'], ['Idempotency-Key' => 'rto-cap-1'])->assertOk();
        expect(rtoLedger($order->id))->toBe(['order_courier_return:courier_return_charge:out:5000.00:cash:rec']);
        rtoInvariants();
    });

    it('refuses a typed charge when the courier rate card already sets one, moving nothing', function (string $charge): void {
        CourierFixtures::install('steadfast');
        Support::actingAs(Role::Manager);
        $order = app(TransitionOrder::class)->handle(OrderFixtures::place([$this->a->id => 2]), OrderStatus::Confirmed);
        $shipment = app(RequestShipment::class)->handle($order->id)->refresh();
        app(ApplyCourierStatus::class)->handle($shipment, new CourierStatusResult(ShipmentStatus::InTransit, 'in_transit'));
        expect($this->getJson("/api/v1/admin/orders/{$order->id}")->json('accepts_return_charge'))->toBeFalse();

        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused', 'return_charge' => $charge], ['Idempotency-Key' => 'rto-rate-'.md5($charge)])
            ->assertStatus(422)
            ->assertJsonPath('errors.0.field', 'return_charge')
            ->assertJsonPath('errors.0.message', fn (string $m): bool => str_contains($m, '50.00'));

        expect($order->refresh()->status)->toBe(OrderStatus::Shipped)
            ->and($shipment->refresh()->status)->toBe(ShipmentStatus::InTransit)
            ->and(StockMovement::query()->where('type', StockMovementType::CourierReturnIn->value)->count())->toBe(0)
            ->and(rtoLedger($order->id))->toBe(['shipment:courier_charge:out:70.00:cash:rec']);

        // Without the field the rate card's charge is booked as before.
        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused'], ['Idempotency-Key' => 'rto-rate-ok'])->assertOk();
        expect(rtoLedger($order->id))->toEqualCanonicalizing(['shipment:courier_charge:out:70.00:cash:rec', 'shipment:courier_return_charge:out:50.00:cash:rec']);
        rtoInvariants();
    })->with(['60.00', '0']);

    it('uses a typed charge on a courier shipment whose rate card sets none', function (): void {
        CourierFixtures::install('steadfast');
        CourierProvider::query()->where('code', 'steadfast')->update(['return_charge' => '0.00']);
        $user = Support::actingAs(Role::Manager);
        $order = app(TransitionOrder::class)->handle(OrderFixtures::place([$this->a->id => 2]), OrderStatus::Confirmed);
        $shipment = app(RequestShipment::class)->handle($order->id)->refresh();
        app(ApplyCourierStatus::class)->handle($shipment, new CourierStatusResult(ShipmentStatus::InTransit, 'in_transit'));
        expect($this->getJson("/api/v1/admin/orders/{$order->id}")->json('accepts_return_charge'))->toBeTrue();

        $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_unreachable', 'return_charge' => '45.50'], ['Idempotency-Key' => 'rto-zero-card'])->assertOk();

        expect($shipment->refresh()->return_charge?->toDecimal())->toBe('45.50')
            ->and($shipment->total_cost?->toDecimal())->toBe('115.50')
            ->and(rtoLedger($order->id))->toEqualCanonicalizing(['shipment:courier_charge:out:70.00:cash:rec', 'shipment:courier_return_charge:out:45.50:cash:rec']);
        $move = OrderEvent::query()->where('order_id', $order->id)->where('field', 'status')->where('to_status', 'returned')->sole();
        expect($move->user_id)->toBe($user->id)
            ->and($move->meta)->toMatchArray(['shipment_id' => $shipment->id, 'entered_return_charge' => '45.50']);

        rtoInvariants();
    });
});

describe('role matrix', function (): void {
    it('guards return-to-origin with orders.update + shipments.book', function (Role $role): void {
        $allowed = RoleMatrix::allows($role, Permission::OrdersUpdate) && RoleMatrix::allows($role, Permission::ShipmentsBook);
        RoleMatrix::assertFor($this, $role, $allowed, function () {
            $order = rtoShipped([$this->a->id => 1]);

            return $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused'], ['Idempotency-Key' => 'rm-rto-'.$order->id]);
        });
    })->with(array_map(static fn (Role $r): array => [$r], Role::cases()));

    it('refuses a guest with 401', function (): void {
        $this->postJson('/api/v1/admin/orders/1/return-to-origin', ['reason' => 'other'], ['Idempotency-Key' => 'guest-rto-1'])->assertUnauthorized();
    });
});
