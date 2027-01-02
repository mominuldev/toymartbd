<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Models\ProductRelation;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Reviews\Models\Review;
use App\Domain\Inventory\Actions\ReconcileStockLevels;
use App\Domain\Inventory\Enums\StockMovementType;
use App\Domain\Inventory\Models\StockLevel;
use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Inventory\Services\StockLedger;
use App\Domain\Marketing\Enums\PromotionType;
use App\Domain\Marketing\Events\PromotionChanged;
use App\Domain\Marketing\Models\Promotion;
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
 * DELETE /products/{product}/permanently — a never-sold product goes for good with everything
 * it owns; one on an order or a purchase is a 409 that names the reason, and nothing changes.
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

function purchaseLine(ProductVariant $variant): void
{
    $supplier = DB::table('suppliers')->insertGetId(['name' => 'Toy Importer']);
    $purchase = DB::table('purchases')->insertGetId(['supplier_id' => $supplier, 'location_id' => StockLocation::defaultId(), 'order_date' => '2027-01-02']);
    DB::table('purchase_items')->insert(['purchase_id' => $purchase, 'variant_id' => $variant->id, 'quantity_ordered' => 5, 'unit_cost' => '10', 'line_total' => '50']);
}

function adjustmentLine(ProductVariant $variant, string $status): int
{
    $id = DB::table('stock_adjustments')->insertGetId(['location_id' => StockLocation::defaultId(), 'reason' => 'damage', 'status' => $status, 'created_at' => now()]);
    DB::table('stock_adjustment_items')->insert(['adjustment_id' => $id, 'variant_id' => $variant->id, 'requested_change' => -1, 'quantity_before' => 3, 'quantity_after' => 2]);

    return $id;
}

it('deletes a never-sold product with its stock, reviews, cart and flash-sale lines, and nothing of another product', function (): void {
    $product = Product::factory()->create();
    $other = Product::factory()->create();
    $variant = $product->defaultVariant()->sole();
    $kept = $other->defaultVariant()->sole();
    foreach ([$variant, $kept] as $v) {
        DB::transaction(fn () => app(StockLedger::class)->recordOne($v->id, StockMovementType::OpeningBalance, 3));
        Review::factory()->create(['product_id' => $v->product_id]);
    }
    $adjustment = adjustmentLine($variant, 'applied');

    $this->travel(-2)->days();
    $cart = Cart::factory()->create(['expires_at' => now()->addDays(30)]);
    $this->travelBack();
    $before = $cart->refresh()->only(['updated_at', 'expires_at']);
    foreach ([$variant, $kept] as $v) {
        $cart->items()->create(['variant_id' => $v->id, 'quantity' => 1, 'unit_price' => $v->price, 'line_total' => $v->price, 'added_at' => now()]);
    }
    $sale = Promotion::factory()->create(['type' => PromotionType::FlashSale]);
    foreach ([$variant, $kept] as $v) {
        $sale->flashItems()->create(['variant_id' => $v->id, 'sale_price' => '10.00', 'allotment' => 5]);
    }
    Event::fake([PromotionChanged::class]);

    deletePermanently($product)->assertNoContent();

    foreach (['stock_levels', 'stock_movements', 'stock_adjustment_items', 'cart_items', 'flash_sale_items'] as $table) {
        expect(DB::table($table)->where('variant_id', $variant->id)->count())->toBe(0, $table);
    }
    foreach (['stock_levels', 'stock_movements', 'cart_items', 'flash_sale_items'] as $table) {
        expect(DB::table($table)->where('variant_id', $kept->id)->count())->toBe(1, $table);
    }
    expect(DB::table('reviews')->pluck('product_id')->all())->toBe([$other->id])
        ->and(DB::table('stock_adjustments')->where('id', $adjustment)->exists())->toBeTrue()
        ->and(DB::table('promotions')->where('id', $sale->id)->exists())->toBeTrue();
    Event::assertDispatched(PromotionChanged::class, 1);

    // The cart's stored totals follow, and it looks no newer to the abandoned-cart follow-up.
    $cart->refresh();
    expect($cart->item_count)->toBe(1)
        ->and($cart->subtotal->toDecimal())->toBe($kept->price->toDecimal())
        ->and($cart->only(['updated_at', 'expires_at']))->toEqual($before);

    // The ledger still sums to the levels.
    expect(app(ReconcileStockLevels::class)->handle()['drift_count'])->toBe(0);
    expect(AuditSensitive::query()->where('action', AuditAction::ProductDeleted->value)->sole()->before)
        ->toMatchArray(['stock_units' => 3, 'stock_movements' => 1, 'stock_adjustment_lines' => 1, 'cart_lines' => 1, 'flash_sale_lines' => 1, 'reviews' => 1]);
});

it('refuses a product that was ordered or purchased, says why and changes nothing', function (string $reason, Closure $use): void {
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
    'a purchase' => ['purchases', fn (ProductVariant $v) => purchaseLine($v)],
    'an adjustment waiting for approval' => ['pending_adjustment', fn (ProductVariant $v) => adjustmentLine($v, 'pending')],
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
