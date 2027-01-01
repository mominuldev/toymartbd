<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Catalog\Exceptions\CatalogConflict;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Delete a product for good (owner request 2026-12-23) — only one that was never used, such
 * as a duplicate or a mistake. Anything with history is refused with a 409 and can only be
 * archived: orders, stock, purchases, reviews, flash sales and shoppers' carts keep pointing
 * at a real product.
 *
 * The product and its variants are locked before the check. A new order line, stock movement
 * or cart line needs a shared lock on its variant (foreign key), so none can appear between
 * the check and the delete.
 */
final readonly class DeleteUnusedProduct
{
    /** Reason (lang/catalog.php `delete_blocked.*`) → the tables holding a `variant_id` that prove it. */
    private const array VARIANT_HISTORY = [
        'orders' => ['order_items'],
        'stock' => ['stock_movements', 'stock_adjustment_items', 'stock_transfer_items', 'inventory_alerts'],
        'purchases' => ['purchase_items', 'purchase_receipt_items'],
        'flash_sales' => ['flash_sale_items'],
        'carts' => ['cart_items'],
    ];

    public function __construct(
        private DeleteProductImage $deleteImage,
        private RemoveComplianceCertificate $removeCertificate,
        private RemoveProductVideo $removeVideo,
    ) {}

    /** @throws CatalogConflict when the product has any history */
    public function handle(Product $product, ?int $actorId): void
    {
        DB::transaction(function () use ($product, $actorId): void {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $variants = ProductVariant::query()->where('product_id', $product->id)->orderBy('id')->lockForUpdate()->get(['id', 'sku']);
            $variantIds = array_values($variants->map(static fn (ProductVariant $v): int => $v->id)->all());

            $this->assertUnused($product->id, $variantIds);

            AuditSensitive::query()->create([
                'user_id' => $actorId,
                'action' => AuditAction::ProductDeleted,
                'model_type' => $product->getMorphClass(),
                'model_id' => $product->id,
                'before' => ['name' => $product->name, 'slug' => $product->slug, 'sku' => $variants->pluck('sku')->all()],
                'after' => null,
            ]);

            ProductDeleting::dispatch($product->id, $variantIds);

            // Their own Actions, for the file clean-up that follows the commit.
            foreach ($product->images()->get() as $image) {
                $this->deleteImage->handle($image);
            }
            $this->removeCertificate->handle($product);
            $this->removeVideo->handle($product);

            // Variants, categories, relations and wishlist rows go by foreign key.
            $product->forceDelete();

            ProductChanged::dispatch($product->id, $product->slug);
        });
    }

    /** @param  list<int>  $variantIds */
    private function assertUnused(int $productId, array $variantIds): void
    {
        // Order lines keep the product even when their variant is gone.
        if (DB::table('order_items')->where('product_id', $productId)->exists()) {
            throw CatalogConflict::productInUse('orders');
        }

        foreach (self::VARIANT_HISTORY as $reason => $tables) {
            foreach ($tables as $table) {
                if (DB::table($table)->whereIn('variant_id', $variantIds)->exists()) {
                    throw CatalogConflict::productInUse($reason);
                }
            }
        }

        if (DB::table('reviews')->where('product_id', $productId)->exists()) {
            throw CatalogConflict::productInUse('reviews');
        }
    }
}
