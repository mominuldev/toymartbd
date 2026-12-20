<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Models\Shipment;
use App\Domain\Invoicing\Services\PrintSettings;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Tests\Feature\Orders\Support;
use Tests\Support\RoleMatrix;

/*
 * Courier parcel labels for orders (owner request 2026-12-19): printable from confirmed until
 * shipped, before or after booking; full phone and address, so orders.view + customers.view_pii.
 * The PDF is compressed, so what it says is asserted on the rendered template.
 */

beforeEach(function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
});

function labelOrder(OrderStatus $status = OrderStatus::Confirmed): Order
{
    return Order::factory()->status($status)->create([
        'shipping_name' => 'তানজিলা আক্তার',
        'shipping_address' => 'বাড়ি 12, রোড 5',
        'shipping_landmark' => 'জামে মসজিদের পাশে',
        'customer_note' => 'Call before coming',
    ]);
}

function bookedShipment(Order $order, array $overrides = []): Shipment
{
    return Shipment::query()->create([
        'order_id' => $order->id,
        'provider_id' => CourierProvider::query()->where('code', 'steadfast')->value('id'),
        'number' => 'SHP-26-'.str_pad((string) random_int(1, 999999), 6, '0', STR_PAD_LEFT),
        'status' => ShipmentStatus::Booked,
        'consignment_id' => '7654321',
        'weight_grams' => 920,
        'item_count' => 2,
        'cod_amount' => '2310.00',
        'declared_value' => '2810.00',
        'booked_at' => now(),
        ...$overrides,
    ]);
}

/** The template's HTML for one label, as CourierLabelPdf would hand it to mPDF. */
function labelHtml(Order $order, ?Shipment $shipment, array $settings = []): string
{
    $order->loadMissing('items');
    $shipment?->loadMissing('provider');

    return view('labels.courier', [
        'labels' => [['order' => $order, 'shipment' => $shipment]],
        'locale' => 'en',
        'settings' => [...PrintSettings::DEFAULTS['courier_label'], ...$settings],
        'small' => false,
        'shop' => 'Smart Junior',
        'hotline' => '09610-000000',
    ])->render();
}

it('prints a confirmed order that has no courier yet', function (): void {
    Support::actingAs(Role::OrderOperator);
    $order = labelOrder();

    $response = $this->get("/api/v1/admin/orders/{$order->id}/label")->assertOk();

    expect($response->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr((string) $response->getContent(), 0, 5))->toBe('%PDF-')
        ->and((string) $response->getContent())->toContain('HindSiliguri')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

it('uses our order number and the amount due before booking, the consignment and its COD after', function (): void {
    $order = labelOrder();
    $before = labelHtml($order, null);
    $after = labelHtml($order, bookedShipment($order));

    expect($before)->toContain('barcode code="'.$order->number.'"')
        ->and($before)->toContain('Not booked yet')
        ->and($before)->toContain('জামে মসজিদের পাশে') // the landmark always prints (rule 31)
        ->and($after)->toContain('barcode code="7654321"')
        ->and($after)->toContain('Steadfast')
        ->and($after)->toContain('2,310');
});

it('follows the courier label settings', function (): void {
    $order = labelOrder();

    expect(labelHtml($order, null, ['show_order_barcode' => false]))->not->toContain('<barcode')
        ->and(labelHtml($order, null, ['show_hotline' => false]))->not->toContain('09610-000000')
        ->and(labelHtml($order, null, ['show_note' => false]))->not->toContain('Call before coming')
        ->and(labelHtml($order, null))->toContain('Call before coming');
});

it('prints on the saved paper size', function (): void {
    Support::actingAs(Role::OrderOperator);
    Setting::put('print.courier_label', [...PrintSettings::DEFAULTS['courier_label'], 'paper' => '100x100'], SettingGroup::Store);
    $order = labelOrder();

    $pdf = (string) $this->get("/api/v1/admin/orders/{$order->id}/label")->assertOk()->getContent();

    // 100 mm = 283.46 pt: a square MediaBox.
    expect($pdf)->toMatch('/MediaBox \[0 0 283\.46\d* 283\.46\d*\]/');
});

it('refuses an order that is not confirmed yet or is already closed', function (OrderStatus $status): void {
    Support::actingAs(Role::OrderOperator);

    $this->getJson('/api/v1/admin/orders/'.labelOrder($status)->id.'/label')->assertStatus(409);
})->with([OrderStatus::Pending, OrderStatus::OnHold, OrderStatus::Cancelled, OrderStatus::Delivered]);

it('prints bulk labels in request order and lists the orders left out', function (): void {
    Support::actingAs(Role::OrderOperator);
    $a = labelOrder();
    $b = labelOrder(OrderStatus::ReadyToShip);
    $pending = labelOrder(OrderStatus::Pending);

    $response = $this->postJson('/api/v1/admin/orders/bulk/labels', ['order_ids' => [$b->id, $pending->id, 999999, $a->id]])->assertOk();

    expect($response->headers->get('X-Orders-Skipped'))->toBe($pending->id.',999999')
        ->and(substr_count((string) $response->getContent(), '/Type /Page'))->toBeGreaterThanOrEqual(2);
    $this->postJson('/api/v1/admin/orders/bulk/labels', ['order_ids' => [$pending->id]])->assertStatus(409);
});

it('tells the admin when a label can be printed', function (): void {
    Support::actingAs(Role::OrderOperator);

    $this->getJson('/api/v1/admin/orders/'.labelOrder()->id)->assertOk()->assertJsonPath('can_print_label', true);
    $this->getJson('/api/v1/admin/orders/'.labelOrder(OrderStatus::Pending)->id)->assertOk()->assertJsonPath('can_print_label', false);
});

it('guards labels with orders.view plus customers.view_pii', function (Role $role): void {
    $allowed = RoleMatrix::allows($role, Permission::OrdersView) && RoleMatrix::allows($role, Permission::CustomersViewPii);
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->get('/api/v1/admin/orders/'.labelOrder()->id.'/label', ['Accept' => 'application/json']));
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson('/api/v1/admin/orders/bulk/labels', ['order_ids' => [labelOrder()->id]]));
})->with(array_map(static fn (Role $r): array => [$r], Role::cases()));
