<?php

declare(strict_types=1);

namespace App\Domain\Search\Services;

use App\Domain\Catalog\DTOs\ProductListingFilters;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductListing;
use App\Domain\Catalog\Services\SalesRanking;
use Illuminate\Database\Eloquent\Collection;

/**
 * "Popular right now" — the best-sellers row under zero search results (storefront spec B6.3,
 * Figma 161:16310): listable, in-stock products only (ProductListing, like the homepage rail
 * with `hide_sold_out`), card relations loaded, ranked by units sold over the last 30 days
 * ({@see SalesRanking}, the same ranking as the homepage `best_sellers` rail).
 */
final readonly class BestSellers
{
    public function __construct(private ProductListing $listing, private SalesRanking $ranking) {}

    /** @return Collection<int, Product> */
    public function top(int $limit = 4): Collection
    {
        return $this->ranking->rankBySales($this->listing->filtered(new ProductListingFilters(inStock: true)))
            ->with(ProductListing::RELATIONS)
            ->limit($limit)
            ->get(['products.*']);
    }
}
