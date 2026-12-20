<?php

declare(strict_types=1);

use App\Domain\Catalog\Events\ProductListingChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Content\Jobs\RevalidateStorefrontTags;
use App\Domain\Content\Listeners\RevalidateListings;
use App\Domain\Content\Listeners\RevalidateStockPages;
use App\Domain\Inventory\Actions\ReserveStock;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Events\StockLevelChanged;
use App\Domain\Inventory\Services\StockLedger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;

/*
 * StockLevelChanged → storefront revalidation of the product page; the lists (`products`)
 * only when the product's listing row changes — its in-stock flag flips (audit A-3).
 */

/** @return list<list<string>> the tags of every queued revalidation, in order */
function stockPurges(): array
{
    return Queue::pushed(RevalidateStorefrontTags::class)->map(fn (RevalidateStorefrontTags $job): array => $job->tags)->values()->all();
}

it('wires StockLevelChanged and ProductListingChanged to their listeners', function (): void {
    Event::fake([StockLevelChanged::class, ProductListingChanged::class]);

    Event::assertListening(StockLevelChanged::class, RevalidateStockPages::class);
    Event::assertListening(ProductListingChanged::class, RevalidateListings::class);
});

it('purges products only when the in-stock flag flips, and the product page on every change', function (): void {
    $product = Product::factory()->create(['slug' => 'magnetic-tiles']);
    $variant = ProductVariant::factory()->for($product)->create();
    Queue::fake();

    // Out of stock → in stock: the flag flips.
    DB::transaction(fn () => app(StockLedger::class)->recordOne($variant->id, StockMovementType::OpeningBalance, 3));
    expect(stockPurges())->toBe([['products'], ['product:magnetic-tiles']]);

    // 3 → 2 available: still in stock, so the lists stay cached.
    app(ReserveStock::class)->handle([$variant->id => 1]);
    expect(stockPurges())->toBe([['products'], ['product:magnetic-tiles'], ['product:magnetic-tiles']]);

    // The last two units reserved: sold out, the flag flips back.
    app(ReserveStock::class)->handle([$variant->id => 2]);
    expect(stockPurges())->toBe([['products'], ['product:magnetic-tiles'], ['product:magnetic-tiles'], ['products'], ['product:magnetic-tiles']]);
});
