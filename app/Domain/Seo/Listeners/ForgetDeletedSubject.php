<?php

declare(strict_types=1);

namespace App\Domain\Seo\Listeners;

use App\Domain\Catalog\Events\BrandDeleting;
use App\Domain\Catalog\Events\CategoryDeleting;
use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Seo\Enums\SeoableType;
use App\Domain\Seo\Events\SeoPagesStale;
use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\Models\SlugHistory;
use App\Domain\Seo\Services\RedirectMap;
use Illuminate\Support\Facades\DB;

/**
 * ProductDeleting / BrandDeleting / CategoryDeleting → drop its SEO fields and its old-slug redirects, which
 * would otherwise send shoppers to a page that no longer exists. Runs inside the deleting
 * transaction: neither table has a foreign key to what it describes.
 */
final class ForgetDeletedSubject
{
    public function onProduct(ProductDeleting $event): void
    {
        $this->forget(SeoableType::Product, $event->productId);
    }

    public function onBrand(BrandDeleting $event): void
    {
        $this->forget(SeoableType::Brand, $event->brandId);
    }

    public function onCategory(CategoryDeleting $event): void
    {
        $this->forget(SeoableType::Category, $event->categoryId);
    }

    private function forget(SeoableType $type, int $id): void
    {
        SeoMeta::for($type->value, $id)->delete();

        $redirects = SlugHistory::query()
            ->where('sluggable_type', $type->value)
            ->where('sluggable_id', $id)
            ->delete();

        if ($redirects > 0) {
            DB::afterCommit(static fn () => RedirectMap::forget());
            SeoPagesStale::dispatch(['redirects']);
        }
    }
}
