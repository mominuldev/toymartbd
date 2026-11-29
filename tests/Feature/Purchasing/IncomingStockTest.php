<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Purchasing\Actions\CancelPurchase;
use App\Domain\Purchasing\Actions\ClosePurchaseShort;
use App\Domain\Purchasing\Actions\CreatePurchase;
use App\Domain\Purchasing\Actions\PlacePurchaseOrder;
use App\Domain\Purchasing\DTOs\PurchaseData;
use App\Domain\Purchasing\DTOs\PurchaseLineData;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Services\IncomingStock;
use App\Models\Enums\Role;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Purchasing\PurchasingKit as Kit;

/*
 * Incoming stock = units on open POs (ordered / partially received) not yet received. A query
 * over purchase_items, never a stored projection: it must not move on_hand, reserved, available
 * or the stock-movement invariant (DATABASE-DESIGN §3.2).
 */

function openPo(ProductVariant $variant, int $quantity, ?int $locationId = null, ?string $expected = null, bool $place = true): Purchase
{
    $purchase = app(CreatePurchase::class)->handle(new PurchaseData(
        supplierId: Supplier::factory()->create()->id,
        lines: [new PurchaseLineData($variant->id, $quantity, '120', Money::zero())],
        orderDate: CarbonImmutable::parse('2026-11-20'),
        expectedDate: $expected === null ? null : CarbonImmutable::parse($expected),
        locationId: $locationId,
    ));

    return $place ? app(PlacePurchaseOrder::class)->handle($purchase) : $purchase;
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->variant = ProductVariant::factory()->create();
    Kit::open($this->variant->id, 5);
});

it('counts ordered and partly received units, never a draft, a cancelled or a closed-short PO', function (): void {
    $a = openPo($this->variant, 10, expected: '2026-12-05');
    openPo($this->variant, 4, expected: '2026-12-02');
    openPo($this->variant, 99, place: false);
    app(CancelPurchase::class)->handle(openPo($this->variant, 50));

    $short = openPo($this->variant, 8);
    Kit::receive($short, [$short->items[0]->id => 3]);
    app(ClosePurchaseShort::class)->handle($short->refresh(), 'Supplier out of stock');

    Kit::receive($a, [$a->items[0]->id => 6]);

    $incoming = app(IncomingStock::class)->forVariants([$this->variant->id]);
    expect($incoming[$this->variant->id])->toBe(['units' => 8, 'next_expected' => '2026-12-02']);

    // Fully received: nothing left.
    Kit::receive($a->refresh(), [$a->items[0]->id => 4]);
    expect(app(IncomingStock::class)->forVariants([$this->variant->id])[$this->variant->id]['units'])->toBe(4);
});

it('never moves on_hand, reserved or available, and keeps the stock ledger balanced', function (): void {
    $before = StockLevel::query()->where('variant_id', $this->variant->id)->sole()->only(['on_hand', 'reserved', 'incoming']);

    openPo($this->variant, 30);

    expect(StockLevel::query()->where('variant_id', $this->variant->id)->sole()->only(['on_hand', 'reserved', 'incoming']))->toBe($before)
        ->and(Kit::ledgerBalanced())->toBeTrue();
});

it('filters by the PO\'s delivery location', function (): void {
    $branch = StockLocation::query()->create(['code' => 'ctg', 'name' => 'Chattogram · Agrabad', 'is_active' => true]);
    openPo($this->variant, 7);
    openPo($this->variant, 3, $branch->id);

    $svc = app(IncomingStock::class);
    expect($svc->forVariants([$this->variant->id], StockLocation::defaultId())[$this->variant->id]['units'])->toBe(7)
        ->and($svc->forVariants([$this->variant->id], $branch->id)[$this->variant->id]['units'])->toBe(3)
        ->and($svc->forVariants([$this->variant->id])[$this->variant->id]['units'])->toBe(10)
        ->and($svc->forProduct($this->variant->product_id)[$this->variant->id]['units'])->toBe(10);
});

it('shows incoming on the inventory overview and on the product\'s variants, apart from available', function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->actingAs(User::factory()->withRole(Role::Manager)->create()->refresh(), 'web');
    openPo($this->variant, 12, expected: '2026-12-10');

    $this->getJson("/api/v1/admin/inventory/stock?filter[variant_id]={$this->variant->id}")
        ->assertOk()
        ->assertJsonPath('data.0.on_hand', 5)
        ->assertJsonPath('data.0.available', 5)
        ->assertJsonPath('data.0.incoming', 12)
        ->assertJsonPath('data.0.incoming_expected', '2026-12-10');

    $variants = collect($this->getJson("/api/v1/admin/products/{$this->variant->product_id}")->assertOk()->json('variants'))->keyBy('id');
    expect($variants[$this->variant->id]['stock'])->toBe(['on_hand' => 5, 'reserved' => 0, 'available' => 5, 'incoming' => 12]);
});
