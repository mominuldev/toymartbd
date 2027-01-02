<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\CategoryChanged;
use App\Domain\Catalog\Events\CategoryDeleting;
use App\Domain\Catalog\Exceptions\CatalogConflict;
use App\Domain\Catalog\Models\Category;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\CategoryTree;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use Illuminate\Support\Facades\DB;

/**
 * Delete a category for good (owner request 2027-01-02) — an empty one. Refused with a 409
 * while it has:
 * - subcategories, archived ones included: the nested set would delete them with it;
 * - products, drafts and archived ones included, as primary or as an extra category;
 * - a banner of its own: the foreign key would null the banner's category, and a banner
 *   without one shows on EVERY category page.
 *
 * The whole tree is locked first, as for every tree write; giving a product or a banner this
 * category needs a shared lock on the row (foreign key), so none can appear before the delete.
 *
 * Menus, page sections, coupons and promotions may still name the id; each already treats a
 * category that is gone as not there.
 */
final readonly class DeleteUnusedCategory
{
    public function __construct(private CategoryTree $tree) {}

    /** @throws CatalogConflict when the category is not empty */
    public function handle(Category $category, ?int $actorId): void
    {
        DB::transaction(function () use ($category, $actorId): void {
            $this->tree->lock();
            // Fresh: the delete closes the gap in the tree from this row's own `_lft`/`_rgt`.
            $category = Category::query()->findOrFail($category->id);

            $this->assertEmpty($category->id);

            AuditSensitive::query()->create([
                'user_id' => $actorId,
                'action' => AuditAction::CategoryDeleted,
                'model_type' => $category->getMorphClass(),
                'model_id' => $category->id,
                'before' => ['name' => $category->name, 'name_bn' => $category->name_bn, 'slug' => $category->slug, 'parent_id' => $category->parent_id],
                'after' => null,
            ]);

            CategoryDeleting::dispatch($category->id);

            // Read first: the nested set clears them on the deleted model.
            [$id, $slug, $parentId] = [$category->id, $category->slug, $category->parent_id];
            $category->forceDelete();
            $this->tree->renumber($parentId);

            CategoryChanged::dispatch($id, $slug);
        });
    }

    private function assertEmpty(int $id): void
    {
        $children = Category::withTrashed()->where('parent_id', $id)->count();
        if ($children > 0) {
            throw CatalogConflict::categoryInUse('subcategories', $children);
        }

        $products = Product::withTrashed()
            ->where(static fn ($q) => $q->where('primary_category_id', $id)
                ->orWhereIn('id', DB::table('category_product')->select('product_id')->where('category_id', $id)))
            ->count();
        if ($products > 0) {
            throw CatalogConflict::categoryInUse('products', $products);
        }

        $banners = DB::table('banners')->where('category_id', $id)->count();
        if ($banners > 0) {
            throw CatalogConflict::categoryInUse('banners', $banners);
        }
    }
}
