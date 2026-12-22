<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The one best-seller ranking, shared by search's "Popular right now" row
 * (Search\Services\BestSellers) and the homepage `best_sellers` product rail
 * (Content\Blocks\Services\LayoutResolver). It lives in Catalog because both domains may
 * depend on Catalog (deptrac) and neither may depend on the other.
 *
 * Units sold = Σ (`quantity` − `quantity_returned`) over `order_items` of orders created in the
 * last `$windowDays` days (UTC instant), excluding orders that ended `cancelled` or `returned`.
 * An unpaid online order whose payment window lapses is cancelled by ExpireOnlinePayment, so it
 * drops out here; a pending or held order still counts as demand. Ties — and a shop with no
 * orders yet — fall back to featured, then most reviewed, then most viewed, then newest id.
 *
 * Catalog may not depend on Ordering, so `orders`/`order_items` are read by table name — a
 * read, never a cross-domain write (rule 2), as RebuildProductCopurchases does. The two
 * statuses are the stored values of OrderStatus::Cancelled and OrderStatus::Returned.
 */
final readonly class SalesRanking
{
    public const int WINDOW_DAYS = 30;

    /** OrderStatus values whose lines are not sales. */
    private const array EXCLUDED_STATUSES = ['cancelled', 'returned'];

    /**
     * Orders a product query by units sold over the last `$windowDays` days, best first, with
     * the featured → rating_count → view_count → id tie-breaks. Left-joins an aggregate aliased
     * `sales`; select `products.*` when reading the result.
     *
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    public function rankBySales(Builder $query, int $windowDays = self::WINDOW_DAYS): Builder
    {
        $since = CarbonImmutable::now('UTC')->subDays(max(1, $windowDays));

        $sales = DB::table('order_items')
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereNotNull('order_items.product_id')
            ->whereNotIn('orders.status', self::EXCLUDED_STATUSES)
            ->where('orders.created_at', '>=', $since)
            ->groupBy('order_items.product_id')
            ->selectRaw('order_items.product_id as sold_product_id, SUM(order_items.quantity - order_items.quantity_returned) as units_sold');

        return $query->leftJoinSub($sales, 'sales', 'sales.sold_product_id', '=', 'products.id')
            ->orderByRaw('COALESCE(sales.units_sold, 0) DESC')
            ->orderByDesc('products.is_featured')
            ->orderByDesc('products.rating_count')
            ->orderByDesc('products.view_count')
            ->orderByDesc('products.id');
    }
}
