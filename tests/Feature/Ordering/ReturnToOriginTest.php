<?php

declare(strict_types=1);

use App\Domain\Finance\Models\FinancialTransaction;
use App\Domain\Fulfilment\Actions\ApplyCourierStatus;
use App\Domain\Fulfilment\Actions\RequestShipment;
use App\Domain\Fulfilment\DTOs\CourierStatusResult;
use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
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
        ->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('source_type', ['order', 'order_reversal'])->where('source_id', $orderId))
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
