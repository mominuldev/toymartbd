<?php

declare(strict_types=1);

use App\Domain\Catalog\Enums\ProductStatus;
use App\Domain\Catalog\Models\Product;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderItem;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Content\CmsBlocks\CmsKit;

/*
 * "Popular right now" under a zero-result storefront search (GET /storefront/search,
 * meta.best_sellers, 4 cards): ranked by units sold in the last 30 days — quantity less
 * quantity_returned, cancelled and returned orders excluded — then featured, rating count,
 * view count, id. The homepage Bestsellers rail (rule best_sellers) ranks the same way.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
});

/** A listable product with stock and a Bangla name (rule 34). */
function bsProduct(string $slug, array $attributes = [], int $onHand = 5): Product
{
    return CmsKit::product($slug, $onHand, ['name_bn' => 'খেলনা '.$slug, ...$attributes]);
}

/** One order line for $product, placed $daysAgo days ago, in $status. */
function bsSell(Product $product, int $quantity, int $daysAgo = 2, OrderStatus $status = OrderStatus::Delivered, int $returned = 0): OrderItem
{
    $at = now()->subDays($daysAgo);
    $order = Order::factory()->status($status)->create(['created_at' => $at, 'placed_at' => $at]);

    return OrderItem::factory()->create([
        'order_id' => $order->id,
        'variant_id' => $product->variants()->value('id'),
        'quantity' => $quantity,
        'quantity_returned' => $returned,
        'line_total' => number_format(650 * $quantity, 2, '.', ''),
    ]);
}

/** Slugs of meta.best_sellers for a query that matches nothing. */
function bsPopular(): array
{
    /** @var TestResponse $response */
    $response = test()->withToken(CmsKit::storefrontToken())
        ->getJson('/api/v1/storefront/search?'.http_build_query(['q' => 'qzxwvjk']))
        ->assertOk();

    expect($response->json('meta.total') ?? $response->json('total') ?? 0)->toBe(0);

    return $response->json('meta.best_sellers.*.slug') ?? [];
}

it('ranks a product with units sold in the window above a featured product with none', function (): void {
    bsProduct('featured-idle', ['is_featured' => true, 'rating_count' => 50, 'view_count' => 900]);
    $seller = bsProduct('steady-seller');
    bsSell($seller, 2);

    expect(bsPopular())->toBe(['steady-seller', 'featured-idle']);
});

it('ranks by units sold, most first', function (): void {
    $one = bsProduct('one-unit');
    $five = bsProduct('five-units');
    $three = bsProduct('three-units');
    bsSell($one, 1);
    bsSell($five, 2);
    bsSell($five, 3, daysAgo: 10);
    bsSell($three, 3);

    expect(bsPopular())->toBe(['five-units', 'three-units', 'one-unit']);
});

it('ignores sales older than 30 days', function (): void {
    $old = bsProduct('old-hit');
    $recent = bsProduct('recent-hit');
    bsSell($old, 20, daysAgo: 45);
    bsSell($recent, 1, daysAgo: 1);

    expect(bsPopular())->toBe(['recent-hit', 'old-hit']);
});

it('ignores cancelled and returned orders', function (): void {
    $cancelled = bsProduct('cancelled-lot');
    $returned = bsProduct('returned-lot');
    $real = bsProduct('real-sale');
    bsSell($cancelled, 10, status: OrderStatus::Cancelled);
    bsSell($returned, 10, status: OrderStatus::Returned);
    bsSell($real, 1);

    expect(bsPopular()[0])->toBe('real-sale');
});

it('subtracts returned quantity from units sold', function (): void {
    $mostlyBack = bsProduct('mostly-back');
    $kept = bsProduct('kept');
    bsSell($mostlyBack, 5, status: OrderStatus::PartiallyReturned, returned: 4); // nets 1
    bsSell($kept, 3);                                                             // nets 3

    expect(bsPopular())->toBe(['kept', 'mostly-back']);
});

it('falls back to featured, then rating count, then view count, then newest id with no orders', function (): void {
    bsProduct('plain-old');
    bsProduct('viewed', ['view_count' => 500]);
    bsProduct('reviewed', ['rating_count' => 20]);
    bsProduct('featured', ['is_featured' => true]);
    bsProduct('plain-new');

    expect(bsPopular())->toBe(['featured', 'reviewed', 'viewed', 'plain-new']);
});

it('never shows unpublished, draft or archived products, however well they sold', function (): void {
    $draft = bsProduct('draft-hit', ['status' => ProductStatus::Draft]);
    $future = bsProduct('future-hit', ['published_at' => now()->addWeek()]);
    $archived = bsProduct('archived-hit');
    bsSell($draft, 9);
    bsSell($future, 9);
    bsSell($archived, 9);
    $archived->delete();
    bsProduct('listed');

    expect(bsPopular())->toBe(['listed']);
});

it('never shows a sold-out product, however well it sold', function (): void {
    $soldOut = bsProduct('sold-out-hit', onHand: 0);
    bsSell($soldOut, 9);
    bsProduct('in-stock-idle');

    expect(bsPopular())->toBe(['in-stock-idle']);
});

it('ranks the homepage Bestsellers rail the same way', function (): void {
    bsProduct('featured-idle', ['is_featured' => true]);
    $seller = bsProduct('steady-seller');
    $cancelled = bsProduct('cancelled-lot');
    bsSell($seller, 2);
    bsSell($cancelled, 10, status: OrderStatus::Cancelled);

    CmsKit::block('product_rail', ['title' => 'Bestsellers', 'rule' => 'best_sellers', 'window_days' => 30]);
    app(App\Domain\Content\Blocks\Actions\PublishLayout::class)
        ->handle(App\Domain\Content\Blocks\ValueObjects\LayoutKey::home(), null);

    expect(CmsKit::home()->json('blocks.0.products.*.slug'))->toBe(['steady-seller', 'featured-idle', 'cancelled-lot']);
});
