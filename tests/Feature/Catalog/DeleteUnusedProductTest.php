<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductRelation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Reviews\Models\Review;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\StockLedger;
use App\Domain\Ordering\Models\OrderItem;
use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\Models\SlugHistory;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * DELETE /products/{product}/permanently — a never-used product goes for good with everything
 * it owns; one with any history is a 409 that names the reason, and nothing changes.
 */

beforeEach(function (): void {
    (new RolesAndPermissionsSeeder)->run();
    $this->owner = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();
    $this->actingAs($this->owner, 'web');
});

function deletePermanently(Product $product): Illuminate\Testing\TestResponse
{
    return test()->deleteJson("/api/v1/admin/products/{$product->id}/permanently");
}

it('deletes an unused product with its variants, images, SEO fields, redirects and empty stock rows', function (): void {
    $product = Product::factory()->create(['name' => 'Typo Toy', 'slug' => 'typo-toy']);
    $variant = $product->defaultVariant()->sole();
    ProductImage::factory()->create(['product_id' => $product->id]);
    $relation = ProductRelation::factory()->create(['related_product_id' => $product->id]);
    SeoMeta::query()->create(['seoable_type' => SeoMeta::TYPE_PRODUCT, 'seoable_id' => $product->id, 'title' => 'Typo']);
    SlugHistory::query()->create(['sluggable_type' => SeoMeta::TYPE_PRODUCT, 'sluggable_id' => $product->id, 'old_slug' => 'typpo-toy', 'new_slug' => 'typo-toy']);
    StockLevel::query()->where('variant_id', $variant->id)->delete();
    StockLevel::query()->forceCreate(['variant_id' => $variant->id, 'location_id' => StockLocation::defaultId(), 'on_hand' => 0, 'reserved' => 0, 'reorder_point' => 5]);
    Event::fake([ProductChanged::class]);

    deletePermanently($product)->assertNoContent();

    expect(Product::withTrashed()->find($product->id))->toBeNull()
        ->and(ProductVariant::query()->where('product_id', $product->id)->exists())->toBeFalse()
        ->and(ProductImage::query()->where('product_id', $product->id)->exists())->toBeFalse()
        ->and(StockLevel::query()->where('variant_id', $variant->id)->exists())->toBeFalse()
        ->and(SeoMeta::forProduct($product->id)->exists())->toBeFalse()
        ->and(SlugHistory::query()->where('sluggable_id', $product->id)->exists())->toBeFalse()
        ->and(ProductRelation::query()->find($relation->id))->toBeNull()
        ->and(Product::query()->find($relation->product_id))->not->toBeNull();
    Event::assertDispatched(ProductChanged::class, fn (ProductChanged $e): bool => $e->productId === $product->id && $e->slug === 'typo-toy');

    $audit = AuditSensitive::query()->where('action', AuditAction::ProductDeleted->value)->sole();
    expect($audit->user_id)->toBe($this->owner->id)->and($audit->before)->toMatchArray(['name' => 'Typo Toy', 'slug' => 'typo-toy']);

    // The activity log still names it.
    $row = collect($this->getJson('/api/v1/admin/audit?filter[area]=catalog')->assertOk()->json('data'))->firstWhere('kind', 'product_deleted');
    expect($row['subject']['label'])->toBe('Typo Toy');

    deletePermanently($product)->assertNotFound();
});

it('refuses a product with history, says why and changes nothing', function (string $reason, Closure $use): void {
    $product = Product::factory()->create();
    $use($product->defaultVariant()->sole());

    deletePermanently($product)->assertStatus(409)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/conflict')
        ->assertJsonPath('detail', __("catalog.delete_blocked.{$reason}"));

    expect(Product::query()->find($product->id)?->status)->toBe($product->status)
        ->and(ProductVariant::query()->where('product_id', $product->id)->exists())->toBeTrue()
        ->and(AuditSensitive::query()->where('action', AuditAction::ProductDeleted->value)->exists())->toBeFalse();
})->with([
    'an order' => ['orders', fn (ProductVariant $v) => OrderItem::factory()->create(['variant_id' => $v->id])],
    'an order whose variant is gone' => ['orders', fn (ProductVariant $v) => OrderItem::factory()->create(['variant_id' => $v->id])->forceFill(['variant_id' => null])->saveQuietly()],
    'stock' => ['stock', fn (ProductVariant $v) => DB::transaction(fn () => app(StockLedger::class)->recordOne($v->id, StockMovementType::OpeningBalance, 3))],
    'a review' => ['reviews', fn (ProductVariant $v) => Review::factory()->create(['product_id' => $v->product_id])],
    'a cart' => ['carts', fn (ProductVariant $v) => DB::table('cart_items')->insert(['cart_id' => Cart::factory()->create()->id, 'variant_id' => $v->id, 'quantity' => 1, 'unit_price' => '10.00', 'line_total' => '10.00', 'added_at' => now()])],
]);

it('knows every table that references a variant or product without cascading', function (): void {
    // A new history table must be added to DeleteUnusedProduct, or its products would be deletable
    // (nullOnDelete) or fail with a raw database error (restrictOnDelete).
    $known = [
        'cart_items', 'flash_sale_items', 'inventory_alerts', 'order_items', 'purchase_items', 'purchase_receipt_items', 'reviews',
        'stock_adjustment_items', 'stock_levels', 'stock_movements', 'stock_transfer_items',
        // Content that only loses its link to the product (null on delete).
        'inbox_posts', 'product_images', 'saved_reply_messages',
    ];

    $found = [];
    foreach (Illuminate\Support\Facades\Schema::getTables() as $table) {
        foreach (Illuminate\Support\Facades\Schema::getForeignKeys($table['name']) as $key) {
            if (in_array($key['foreign_table'], ['products', 'product_variants'], true) && $key['on_delete'] !== 'cascade') {
                $found[] = $table['name'];
            }
        }
    }

    expect(array_values(array_diff(array_unique($found), $known)))->toBe([]);
});
