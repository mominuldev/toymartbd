<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Seo\Models\SlugHistory;
use App\Domain\Seo\Services\RedirectMap;
use Illuminate\Support\Facades\DB;

/*
 * The redirect map at scale (audit A-7): renamed subjects are resolved in bulk, so building
 * the map costs the same handful of queries for 3 renamed products or 30; a miss is built
 * once and cached.
 */

/** Rename `$count` live products (each leaves a slug_history row) and return the query count of one build. */
function redirectBuildQueries(int $count): int
{
    foreach (Product::factory()->count($count)->create() as $product) {
        SlugHistory::query()->create(['sluggable_type' => 'product', 'sluggable_id' => $product->id, 'old_slug' => $product->slug.'-old', 'new_slug' => $product->slug, 'created_at' => now()]);
    }

    DB::flushQueryLog();
    DB::enableQueryLog();
    app(RedirectMap::class)->build();
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $queries;
}

it('builds the map in a constant number of queries, however many products were renamed', function (): void {
    $few = redirectBuildQueries(3);
    $many = redirectBuildQueries(30);

    expect($many)->toBe($few)
        ->and($few)->toBeLessThan(10);
});

it('serves every renamed subject\'s old path to its current one', function (): void {
    $product = Product::factory()->create(['slug' => 'wooden-train']);
    $brand = Brand::factory()->create(['slug' => 'hape']);
    SlugHistory::query()->create(['sluggable_type' => 'product', 'sluggable_id' => $product->id, 'old_slug' => 'toy-train', 'new_slug' => 'wooden-train', 'created_at' => now()]);
    SlugHistory::query()->create(['sluggable_type' => 'brand', 'sluggable_id' => $brand->id, 'old_slug' => 'hape-toys', 'new_slug' => 'hape', 'created_at' => now()]);
    SlugHistory::query()->create(['sluggable_type' => 'product', 'sluggable_id' => 999999, 'old_slug' => 'gone', 'new_slug' => 'gone-too', 'created_at' => now()]);

    expect(app(RedirectMap::class)->build())->toBe([
        ['id' => null, 'from' => '/brands/hape-toys', 'to' => '/brands/hape', 'status' => 301],
        ['id' => null, 'from' => '/products/toy-train', 'to' => '/products/wooden-train', 'status' => 301],
    ]);
});

it('builds a miss once and serves the cache until a write forgets it', function (): void {
    redirectBuildQueries(2);
    RedirectMap::forget();

    $first = app(RedirectMap::class)->entries();
    DB::flushQueryLog();
    DB::enableQueryLog();
    $second = app(RedirectMap::class)->entries();

    expect($second)->toBe($first)
        ->and(DB::getQueryLog())->toBe([]);
});
