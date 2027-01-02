<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\BrandChanged;
use App\Domain\Catalog\Events\BrandDeleting;
use App\Domain\Catalog\Exceptions\CatalogConflict;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Delete a brand for good (owner request 2027-01-02) — one that no product uses. Any product
 * with the brand, a draft or archived one included, refuses it with a 409: give those products
 * another brand first, or archive the brand instead.
 *
 * The brand is locked before the check. Giving a product this brand needs a shared lock on
 * the row (foreign key), so none can appear between the check and the delete.
 *
 * Menus, page sections, coupons and promotions may still name the id; each already treats a
 * brand that is gone as not there, as for a deleted product.
 */
final readonly class DeleteUnusedBrand
{
    /** @throws CatalogConflict when a product uses the brand */
    public function handle(Brand $brand, ?int $actorId): void
    {
        DB::transaction(function () use ($brand, $actorId): void {
            $brand = Brand::query()->lockForUpdate()->findOrFail($brand->id);

            $products = Product::withTrashed()->where('brand_id', $brand->id)->count();
            if ($products > 0) {
                throw CatalogConflict::brandInUse($products);
            }

            AuditSensitive::query()->create([
                'user_id' => $actorId,
                'action' => AuditAction::BrandDeleted,
                'model_type' => $brand->getMorphClass(),
                'model_id' => $brand->id,
                'before' => ['name' => $brand->name, 'name_bn' => $brand->name_bn, 'slug' => $brand->slug],
                'after' => null,
            ]);

            BrandDeleting::dispatch($brand->id);

            $brand->delete();

            BrandChanged::dispatch($brand->id, $brand->slug);
        });
    }
}
