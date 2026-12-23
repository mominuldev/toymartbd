<?php

declare(strict_types=1);

namespace App\Domain\Seo\Listeners;

use App\Domain\Catalog\Events\ProductDeleting;
use App\Domain\Seo\Events\SeoPagesStale;
use App\Domain\Seo\Models\SeoMeta;
use App\Domain\Seo\Models\SlugHistory;
use App\Domain\Seo\Services\RedirectMap;
use Illuminate\Support\Facades\DB;

/**
 * ProductDeleting → drop the product's SEO fields and its old-slug redirects, which would
 * otherwise send shoppers to a page that no longer exists. Runs inside the deleting
 * transaction: neither table has a foreign key to products.
 */
final class ForgetDeletedProduct
{
    public function handle(ProductDeleting $event): void
    {
        SeoMeta::forProduct($event->productId)->delete();

        $redirects = SlugHistory::query()
            ->where('sluggable_type', SeoMeta::TYPE_PRODUCT)
            ->where('sluggable_id', $event->productId)
            ->delete();

        if ($redirects > 0) {
            DB::afterCommit(static fn () => RedirectMap::forget());
            SeoPagesStale::dispatch(['redirects']);
        }
    }
}
