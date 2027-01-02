<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Catalog\Exceptions\CatalogConflict;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Catalog\Reviews\Models\Review;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Delete a product for good (owner request 2026-12-23) — one that was never sold (owner
 * decision 2027-01-02). An order line, a cancelled order's included, or a purchase line refuses
 * it with a 409: it can only be archived, so sales, supplier bills and the ledger keep pointing
 * at a real product. So does a stock adjustment still waiting for approval, until it is decided.
 *
 * Everything else goes with it: stock levels and movements, cart lines, flash-sale lines and
 * reviews, each through its own domain's ProductDeleting listener. The audit row says how much.
 *
 * The product and its variants are locked before the check. A new order, purchase or cart line
 * needs a shared lock on its variant (foreign key), so none can appear between the check and
 * the delete. A writer that held the stock rows first can deadlock with this; it is retried.
 */
final readonly class DeleteUnusedProduct
{
    /** Reason (lang/catalog.php `delete_blocked.*`) → the tables holding a `variant_id` that prove it. */
    private const array VARIANT_HISTORY = [
        'orders' => ['order_items'],
        'purchases' => ['purchase_items', 'purchase_receipt_items'],
    ];

    public function __construct(
        private DeleteProductImage $deleteImage,
        private RemoveComplianceCertificate $removeCertificate,
        private RemoveProductVideo $removeVideo,
    ) {}

    /** @throws CatalogConflict when the product was ever ordered or purchased, or has an adjustment to decide */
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
                'before' => ['name' => $product->name, 'slug' => $product->slug, 'sku' => $variants->pluck('sku')->all(), ...$this->erased($product->id, $variantIds)],
                'after' => null,
            ]);

            ProductDeleting::dispatch($product->id, $variantIds);

            // Their own Actions, for the file clean-up that follows the commit.
            foreach ($product->images()->get() as $image) {
                $this->deleteImage->handle($image);
            }
            Review::query()->where('product_id', $product->id)->delete();
            $this->removeCertificate->handle($product);
            $this->removeVideo->handle($product);

            // Variants, categories, relations and wishlist rows go by foreign key.
            $product->forceDelete();

            ProductChanged::dispatch($product->id, $product->slug);
        }, attempts: 3);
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

        $undecided = DB::table('stock_adjustment_items')
            ->join('stock_adjustments', 'stock_adjustments.id', '=', 'stock_adjustment_items.adjustment_id')
            ->whereIn('stock_adjustment_items.variant_id', $variantIds)
            ->where('stock_adjustments.status', 'pending')
            ->exists();
        if ($undecided) {
            throw CatalogConflict::productInUse('pending_adjustment');
        }
    }

    /**
     * What is about to be erased with the product, for the audit row; zeros are left out.
     *
     * @param  list<int>  $variantIds
     * @return array<string, int>
     */
    private function erased(int $productId, array $variantIds): array
    {
        $of = static fn (string $table): int => DB::table($table)->whereIn('variant_id', $variantIds)->count();

        return array_filter([
            'stock_units' => (int) DB::table('stock_levels')->whereIn('variant_id', $variantIds)->sum('on_hand'),
            'stock_movements' => $of('stock_movements'),
            'stock_adjustment_lines' => $of('stock_adjustment_items'),
            'stock_transfer_lines' => $of('stock_transfer_items'),
            'flash_sale_lines' => $of('flash_sale_items'),
            'cart_lines' => $of('cart_items'),
            'reviews' => DB::table('reviews')->where('product_id', $productId)->count(),
        ]);
    }
}
