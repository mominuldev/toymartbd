<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Actions\SetReorderLevels;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\Replenishment;
use App\Domain\Purchasing\Actions\CancelPurchase;
use App\Domain\Purchasing\Actions\CreatePurchase;
use App\Domain\Purchasing\Actions\PlacePurchaseOrder;
use App\Domain\Purchasing\DTOs\PurchaseData;
use App\Domain\Purchasing\DTOs\PurchaseLineData;
use App\Domain\Purchasing\Models\Purchase;
use App\Domain\Purchasing\Models\Supplier;
use App\Models\Enums\Role;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Inventory\InventoryOpsKit as Kit;
use Tests\Feature\Purchasing\PurchasingKit;

/*
 * Owner decision 2026-11-29: a purchase-order suggestion subtracts units already on open POs
 * (ordered / partially received) to the same location. Need, transfers, available and the stock
 * state stay on the shelf — incoming is never sellable and a transfer ignores it.
 */

const RIN_API = '/api/v1/admin/inventory';

function rinPo(ProductVariant $variant, int $quantity, ?int $locationId = null, bool $place = true): Purchase
{
    $purchase = app(CreatePurchase::class)->handle(new PurchaseData(
        supplierId: Supplier::factory()->create()->id,
        lines: [new PurchaseLineData($variant->id, $quantity, '120', Money::zero())],
        orderDate: CarbonImmutable::parse('2026-11-20'),
        expectedDate: CarbonImmutable::parse('2026-12-05'),
        locationId: $locationId,
    ));

    return $place ? app(PlacePurchaseOrder::class)->handle($purchase) : $purchase;
}

/** @return array<string, mixed> */
function rinRow(int $variantId, ?int $locationId = null): array
{
    $query = $locationId === null ? '' : '?filter[location_id]='.$locationId;

    return collect(test()->getJson(RIN_API.'/stock'.$query)->assertOk()->json('data'))->firstWhere('variant_id', $variantId);
}

/** @return array<string, mixed> */
function rinLine(int $variantId): array
{
    return collect(test()->postJson(RIN_API.'/replenishment/quote', ['variant_ids' => [$variantId]])->assertOk()->json('lines'))->sole();
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);

    Kit::user(Role::InventoryStaff);
    $this->main = StockLocation::defaultId();
    $this->ctg = Kit::branch()->id;

    // Dhaka: puzzle 6 available, point 12, reorder quantity 10 → need 16, order 16.
    $this->puzzle = Kit::variant('Wooden Alphabet Puzzle', '310.00');
    Kit::stock($this->puzzle->id, 6);
    app(SetReorderLevels::class)->handle($this->main, [$this->puzzle->id => ['point' => 12, 'quantity' => 10]]);
    // Chattogram has 30 spare.
    Kit::stock($this->puzzle->id, 30, $this->ctg);
});

it('nets incoming off the order quantity only', function (): void {
    expect(Replenishment::orderQuantity(16, 10))->toBe(16)        // nothing on order
        ->and(Replenishment::orderQuantity(16, 10, 10))->toBe(6)  // part: the batch less what is coming
        ->and(Replenishment::orderQuantity(16, 10, 16))->toBe(0)  // covers the need exactly
        ->and(Replenishment::orderQuantity(16, 10, 40))->toBe(0)  // more than enough
        ->and(Replenishment::orderQuantity(5, 0, 3))->toBe(2)     // no reorder quantity: the gap
        ->and(Replenishment::orderQuantity(5, 20, 3))->toBe(17)   // the batch less what is coming
        ->and(Replenishment::orderQuantity(0, 10))->toBe(10)      // healthy, nothing coming: unchanged
        ->and(Replenishment::orderQuantity(0, 10, 3))->toBe(0)    // healthy and something is coming
        ->and(Replenishment::orderQuantity(0, 0, 0))->toBe(0)
        ->and(Replenishment::coveredByIncoming(16, 10, 16))->toBeTrue()
        ->and(Replenishment::coveredByIncoming(16, 10, 10))->toBeFalse()
        ->and(Replenishment::coveredByIncoming(16, 10, 0))->toBeFalse()
        ->and(Replenishment::coveredByIncoming(0, 0, 5))->toBeFalse(); // nothing would be ordered anyway
});

it('suggests the full order when nothing is on order', function (): void {
    expect(rinRow($this->puzzle->id))->toMatchArray(['incoming' => 0, 'need' => 16, 'order_quantity' => 16, 'covered_by_incoming' => false])
        ->and(rinLine($this->puzzle->id))->toMatchArray(['incoming' => 0, 'need' => 16, 'order_quantity' => 16, 'covered_by_incoming' => false]);
});

it('orders only the rest when open POs cover part of the need', function (): void {
    rinPo($this->puzzle, 10);

    expect(rinRow($this->puzzle->id))->toMatchArray(['incoming' => 10, 'need' => 16, 'order_quantity' => 6, 'covered_by_incoming' => false])
        ->and(rinLine($this->puzzle->id))->toMatchArray(['incoming' => 10, 'need' => 16, 'order_quantity' => 6, 'covered_by_incoming' => false]);
});

it('suggests no purchase order when open POs cover the need, but still the transfer', function (): void {
    rinPo($this->puzzle, 9);
    rinPo($this->puzzle, 7);

    $row = rinRow($this->puzzle->id);
    expect($row)->toMatchArray([
        // The shelf is untouched: incoming is not available and not part of the state.
        'on_hand' => 6, 'reserved' => 0, 'available' => 6, 'state' => 'low',
        'incoming' => 16, 'need' => 16, 'order_quantity' => 0, 'covered_by_incoming' => true,
    ])
        // A PO unit is not on the shelf: the transfer suggestion stays on available.
        ->and($row['transfer_from'])->toBe(['location_id' => $this->ctg, 'code' => 'ctg', 'available' => 30, 'quantity' => 16])
        ->and(rinLine($this->puzzle->id))->toMatchArray(['incoming' => 16, 'need' => 16, 'order_quantity' => 0, 'covered_by_incoming' => true]);

    $quote = $this->postJson(RIN_API.'/replenishment/quote', ['variant_ids' => [$this->puzzle->id]])->json();
    expect($quote['short'])->toBe(1)
        ->and($quote['sources'][0]['lines'][0]['quantity'])->toBe(16)
        ->and($quote['suggested_source_id'])->toBe($this->ctg);

    Kit::assertInvariants();
});

it('counts what is still to come on a partly received PO', function (): void {
    $po = rinPo($this->puzzle, 20);
    PurchasingKit::receive($po, [$po->items[0]->id => 4]);

    // 10 on hand now (target 22 → need 12); 16 still to come covers it.
    expect(rinRow($this->puzzle->id))->toMatchArray(['on_hand' => 10, 'available' => 10, 'incoming' => 16, 'need' => 12, 'order_quantity' => 0, 'covered_by_incoming' => true]);

    Kit::assertInvariants();
});

it('ignores draft and cancelled purchase orders', function (): void {
    rinPo($this->puzzle, 50, place: false);
    app(CancelPurchase::class)->handle(rinPo($this->puzzle, 50));

    expect(rinRow($this->puzzle->id))->toMatchArray(['incoming' => 0, 'order_quantity' => 16, 'covered_by_incoming' => false])
        ->and(rinLine($this->puzzle->id))->toMatchArray(['incoming' => 0, 'order_quantity' => 16]);
});

it('ignores a purchase order delivering to another location', function (): void {
    rinPo($this->puzzle, 16, $this->ctg);

    expect(rinRow($this->puzzle->id))->toMatchArray(['incoming' => 0, 'order_quantity' => 16, 'covered_by_incoming' => false])
        ->and(rinLine($this->puzzle->id))->toMatchArray(['incoming' => 0, 'order_quantity' => 16])
        ->and(rinRow($this->puzzle->id, $this->ctg))->toMatchArray(['incoming' => 16]);
});

it('exports incoming and the net order quantity', function (): void {
    rinPo($this->puzzle, 10);

    $body = $this->get(RIN_API.'/stock/export?filter[state]=low')->assertOk()->baseResponse->getFile()->getContent();
    $body = str_starts_with($body, "\xEF\xBB\xBF") ? substr($body, 3) : $body;
    $lines = array_map(static fn (string $l): array => str_getcsv($l, escape: '\\'), array_values(array_filter(explode("\n", $body))));
    $header = $lines[0];
    $row = array_combine($header, array_slice($lines[1], 0, count($header)));

    expect($row)->toMatchArray(['incoming' => '10', 'need' => '16', 'order_quantity' => '6', 'transfer_from' => 'ctg', 'transfer_quantity' => '16']);
});
