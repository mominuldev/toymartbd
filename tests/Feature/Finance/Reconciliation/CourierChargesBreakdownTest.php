<?php

declare(strict_types=1);

use App\Domain\Finance\Reconciliation\OrderBreakdownRow;
use App\Domain\Finance\Reconciliation\OrderProfitBreakdown;
use App\Domain\Fulfilment\Actions\ApplyCourierStatus;
use App\Domain\Fulfilment\Actions\RequestShipment;
use App\Domain\Fulfilment\DTOs\CourierStatusResult;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Ordering\Actions\MarkOrderShipped;
use App\Domain\Ordering\Actions\TransitionOrder;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Models\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Ordering\Support\OrderFixtures;
use Tests\Feature\Orders\Support;
use Tests\Support\CourierFixtures;

/*
 * The profit breakdown's order side recomputes courier costs from the fulfilment tables
 * (shipments, settlement lines, the staff-typed return charge) and must agree with what the
 * courier listeners booked to the ledger. Before 2026-12-22 the order side held 0 "until
 * Phase 6", so every courier-booked order with a charge was reported as differing.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->variant = OrderFixtures::stockedVariant(10, '600.00', '350.00');
});

function ccRow(int $orderId): OrderBreakdownRow
{
    return collect(app(OrderProfitBreakdown::class)->rows([$orderId]))->sole();
}

/** A confirmed order booked with Steadfast (fixture rate card: charge 70.00, return charge 50.00). */
function ccBooked(int $variantId): array
{
    CourierFixtures::install('steadfast');
    Support::actingAs(Role::Manager);
    $order = app(TransitionOrder::class)->handle(OrderFixtures::place([$variantId => 2]), OrderStatus::Confirmed);
    $shipment = app(RequestShipment::class)->handle($order->id)->refresh();

    return [$order, $shipment];
}

it('agrees on the booking charge and COD fee of a courier-delivered order', function (): void {
    [$order, $shipment] = ccBooked($this->variant->id);
    app(ApplyCourierStatus::class)->handle($shipment, new CourierStatusResult(ShipmentStatus::Delivered, 'delivered'));

    $shipment->refresh();
    $expected = $shipment->charge->plus($shipment->cod_fee);
    expect($shipment->charge->toDecimal())->toBe('70.00')
        ->and($shipment->cod_fee->isZero())->toBeFalse();

    $row = ccRow($order->id);
    expect($row->recognised)->toBeTrue()
        ->and($row->order['courier_charges']->toDecimal())->toBe($expected->toDecimal())
        ->and($row->ledger['courier_charges']->toDecimal())->toBe($expected->toDecimal())
        ->and($row->mismatched)->toBe([])
        ->and($row->agrees())->toBeTrue();
    FinanceKit::assertFinanceInvariant();
});

it('counts the charge and the return charge of a courier return, though nothing was recognised', function (): void {
    [$order, $shipment] = ccBooked($this->variant->id);
    app(ApplyCourierStatus::class)->handle($shipment, new CourierStatusResult(ShipmentStatus::InTransit, 'in_transit'));
    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused'], ['Idempotency-Key' => 'cc-rto-1'])->assertOk();

    $row = ccRow($order->id);
    expect($row->recognised)->toBeFalse()
        ->and($row->order['courier_charges']->toDecimal())->toBe('120.00')
        ->and($row->ledger['courier_charges']->toDecimal())->toBe('120.00')
        ->and($row->agrees())->toBeTrue();
});

it('counts the return charge staff typed on an order shipped outside the system', function (): void {
    Support::actingAs(Role::OrderOperator);
    $order = app(MarkOrderShipped::class)->handle(
        app(TransitionOrder::class)->handle(OrderFixtures::place([$this->variant->id => 1]), OrderStatus::Confirmed),
        'Own rider',
    );
    $this->postJson("/api/v1/admin/orders/{$order->id}/return-to-origin", ['reason' => 'customer_refused', 'return_charge' => '60.00'], ['Idempotency-Key' => 'cc-rto-typed'])->assertOk();

    $row = ccRow($order->id);
    expect($row->order['courier_charges']->toDecimal())->toBe('60.00')
        ->and($row->ledger['courier_charges']->toDecimal())->toBe('60.00')
        ->and($row->agrees())->toBeTrue();
});

it('takes a charge the shipment row lacks from the settlement line', function (): void {
    [$order, $shipment] = ccBooked($this->variant->id);
    // The courier reported no charge at booking; its settlement statement carries one.
    Shipment::query()->whereKey($shipment->id)->update(['charge' => null]);
    $settlement = DB::table('courier_settlements')->insertGetId([
        'provider_id' => $shipment->provider_id, 'reference' => 'SFC-'.Str::random(6), 'received_at' => now('Asia/Dhaka')->toDateString(), 'source' => 'manual', 'status' => 'reconciled',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('courier_settlement_items')->insert([
        'settlement_id' => $settlement, 'consignment_id' => $shipment->consignment_id, 'shipment_id' => $shipment->id, 'order_id' => $order->id,
        'charges' => '85.00', 'cod_fee' => '0.00', 'booked_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);

    expect(ccRow($order->id)->order['courier_charges']->toDecimal())->toBe('85.00');
});

it('flags a courier charge the shipment holds but the ledger never booked', function (): void {
    $this->withoutFinanceInvariant('Builds a missing ledger row on purpose: the test proves it is reported.');
    $order = FinanceKit::deliver(FinanceKit::shippedOrder());
    // A shipment written without its ShipmentBooked event (a path that bypassed the listener).
    CourierFixtures::install('steadfast');
    $provider = (int) DB::table('courier_providers')->where('code', 'steadfast')->value('id');
    DB::table('shipments')->insert([
        'order_id' => $order->id, 'provider_id' => $provider, 'number' => 'SHP-'.Str::random(8), 'status' => 'delivered',
        'cod_amount' => '0.00', 'declared_value' => '0.00', 'charge' => '70.00', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $row = ccRow($order->id);
    expect($row->order['courier_charges']->toDecimal())->toBe('70.00')
        ->and($row->ledger['courier_charges']->toDecimal())->toBe('0.00')
        ->and($row->mismatched)->toBe(['courier_charges'])
        ->and($row->agrees())->toBeFalse();
});

it('keeps a manually shipped and delivered order at zero courier charges', function (): void {
    $order = FinanceKit::deliver(FinanceKit::shippedOrder());

    $row = ccRow($order->id);
    expect($row->order['courier_charges']->toDecimal())->toBe('0.00')
        ->and($row->agrees())->toBeTrue();
});
