<?php

declare(strict_types=1);

use App\Domain\Catalog\Contracts\AvailableStockQuery;
use App\Domain\Catalog\Events\ProductListingChanged;
use App\Domain\Catalog\Jobs\RefreshListingStats;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Services\ListingStats;
use App\Domain\Inventory\Actions\ReserveStock;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Services\StockLedger;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/*
 * The listing projection product_listing_stats (audit A-2): one row per product with an active
 * variant — lowest active price, in stock when an active variant has available stock — kept
 * current after commit by the variant observer and the StockLevelChanged/ProductChanged
 * listeners. The build invariant (CorrectnessInvariants) also checks it after every test.
 */

/** @return array{price_min: string, in_stock: int}|null */
function listingRow(Product $product): ?array
{
    $row = DB::table('product_listing_stats')->where('product_id', $product->id)->first();

    return $row === null ? null : ['price_min' => bcadd((string) $row->price_min, '0', 2), 'in_stock' => (int) $row->in_stock];
}

function listingStockIn(ProductVariant $variant, int $units): void
{
    DB::transaction(fn () => app(StockLedger::class)->recordOne($variant->id, StockMovementType::OpeningBalance, $units));
}

it('keeps the lowest active price as variants are created, repriced and archived', function (): void {
    $product = Product::factory()->withoutVariants()->create();
    expect(listingRow($product))->toBeNull();

    $a = ProductVariant::factory()->for($product)->create(['price' => '900.00']);
    $b = ProductVariant::factory()->for($product)->create(['price' => '650.00']);
    expect(listingRow($product))->toBe(['price_min' => '650.00', 'in_stock' => 0]);

    $b->update(['price' => Money::of('1200.00')]);
    expect(listingRow($product))->toBe(['price_min' => '900.00', 'in_stock' => 0]);

    $a->update(['status' => 'archived']);
    expect(listingRow($product))->toBe(['price_min' => '1200.00', 'in_stock' => 0]);

    // No active variant left: the product is not listable, so it has no row.
    $b->update(['status' => 'archived']);
    expect(listingRow($product))->toBeNull();
});

it('flips in stock with available stock, and announces only rows that changed', function (): void {
    $product = Product::factory()->create();
    $variant = $product->variants()->sole();
    Event::fake([ProductListingChanged::class]);

    listingStockIn($variant, 2);
    expect(listingRow($product)['in_stock'])->toBe(1);
    Event::assertDispatchedTimes(ProductListingChanged::class, 1);

    app(ReserveStock::class)->handle([$variant->id => 1]); // 1 left: still in stock
    Event::assertDispatchedTimes(ProductListingChanged::class, 1);

    app(ReserveStock::class)->handle([$variant->id => 1]); // all reserved: sold out
    expect(listingRow($product)['in_stock'])->toBe(0);
    Event::assertDispatchedTimes(ProductListingChanged::class, 2);
    Event::assertDispatched(ProductListingChanged::class, fn (ProductListingChanged $e): bool => $e->productIds === [$product->id]);
});

it('ignores stock on an archived variant', function (): void {
    $product = Product::factory()->create();
    $archived = ProductVariant::factory()->for($product)->archived()->create();

    listingStockIn($archived, 5);

    expect(listingRow($product)['in_stock'])->toBe(0);
});

it('refreshes after commit, and not at all when the write rolls back', function (): void {
    $product = Product::factory()->withoutVariants()->create();

    DB::transaction(function () use ($product): void {
        ProductVariant::factory()->for($product)->create(['price' => '500.00']);
        expect(listingRow($product))->toBeNull(); // not yet: still inside the transaction
    });
    expect(listingRow($product))->toBe(['price_min' => '500.00', 'in_stock' => 0]);

    try {
        DB::transaction(function () use ($product): void {
            ProductVariant::factory()->for($product)->create(['price' => '100.00']);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }

    expect(listingRow($product))->toBe(['price_min' => '500.00', 'in_stock' => 0]);
});

it('queues a retry when the refresh fails, and never fails the write that triggered it', function (): void {
    $product = Product::factory()->withoutVariants()->create();
    Queue::fake();
    app()->instance(AvailableStockQuery::class, new class implements AvailableStockQuery
    {
        public function availableByVariant(): Builder
        {
            throw new RuntimeException('stock read failed');
        }
    });
    app()->forgetScopedInstances();

    ProductVariant::factory()->for($product)->create(['price' => '500.00']);

    expect(listingRow($product))->toBeNull();
    Queue::assertPushedOn('realtime', RefreshListingStats::class, fn (RefreshListingStats $job): bool => $job->productIds === [$product->id]);

    // The retry, once stock reads work again, writes the row.
    app()->forgetInstance(AvailableStockQuery::class);
    app()->forgetScopedInstances();
    app()->call([new RefreshListingStats([$product->id]), 'handle']);
    expect(listingRow($product))->toBe(['price_min' => '500.00', 'in_stock' => 0]);
});

it('fills from existing data exactly as the service computes it (the fill migration)', function (): void {
    $stocked = Product::factory()->create();
    listingStockIn($stocked->variants()->sole(), 3);
    $two = Product::factory()->withoutVariants()->create();
    ProductVariant::factory()->for($two)->create(['price' => '300.00']);
    ProductVariant::factory()->for($two)->create(['price' => '200.00']);
    Product::factory()->withoutVariants()->create(); // no variant → no row
    $expected = DB::table('product_listing_stats')->orderBy('product_id')->get(['product_id', 'price_min', 'in_stock'])->map(fn ($r): array => (array) $r)->all();

    DB::table('product_listing_stats')->delete();
    (require database_path('migrations/2026_12_30_600100_fill_product_listing_stats.php'))->up();

    expect(DB::table('product_listing_stats')->orderBy('product_id')->get(['product_id', 'price_min', 'in_stock'])->map(fn ($r): array => (array) $r)->all())->toBe($expected)
        ->and(app(ListingStats::class)->drift())->toBe([]);
});

it('reports drift and repairs it with --repair', function (): void {
    $product = Product::factory()->create();
    listingStockIn($product->variants()->sole(), 3);
    $this->withoutStockInvariant('Builds stock drift on purpose: a bulk write that bypasses the ledger.');
    DB::table('stock_levels')->update(['reserved' => 3]); // a bulk SQL write: no event, no refresh
    $gone = Product::factory()->withoutVariants()->create();
    DB::table('product_listing_stats')->insert(['product_id' => $gone->id, 'price_min' => '1.00', 'in_stock' => true]);

    $this->artisan('toymart:catalog:listing-stats')
        ->expectsOutputToContain('2 product(s) differ')
        ->assertFailed();
    expect(listingRow($product)['in_stock'])->toBe(1);

    Event::fake([ProductListingChanged::class]);
    $this->artisan('toymart:catalog:listing-stats --repair')->assertSuccessful();

    expect(listingRow($product)['in_stock'])->toBe(0)
        ->and(listingRow($gone))->toBeNull()
        ->and(app(ListingStats::class)->drift())->toBe([]);
    Event::assertDispatched(ProductListingChanged::class, fn (ProductListingChanged $e): bool => $e->productIds === [$product->id, $gone->id]);

    $this->artisan('toymart:catalog:listing-stats')->expectsOutputToContain('match')->assertSuccessful();
});

it('lists a product by its stored row: the listing reads the projection, not live stock', function (): void {
    $product = Product::factory()->priced('750.00')->create(['slug' => 'stacking-cups']);
    listingStockIn($product->variants()->sole(), 2);
    $this->withoutListingInvariant('Edits the projection row by hand to prove the listing reads it.');
    DB::table('product_listing_stats')->where('product_id', $product->id)->update(['price_min' => '700.00']);

    $token = User::factory()->create(['is_active' => false])->createToken('storefront', ['storefront:read'])->plainTextToken;
    $card = test()->withToken($token)->getJson('/api/v1/storefront/products?filter[availability]=in_stock&filter[price_max]=720')
        ->assertOk()->json('data');

    expect(array_column($card, 'slug'))->toBe(['stacking-cups']);
});
