<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fills `product_listing_stats` from the current variants and stock, with the rule the
 * listing computed per request until now (audit A-2): a product with at least one active
 * variant gets a row; `price_min` is its lowest active variant price; `in_stock` is 1 when
 * an active variant has SUM(on_hand - reserved) > 0 across locations.
 *
 * A projection, not source data: it writes only its own new table, and
 * `toymart:catalog:listing-stats --repair` rebuilds it the same way at any time. The rule
 * is frozen here as SQL so a later change to the service cannot change what this did.
 */
return new class extends Migration
{
    public function up(): void
    {
        $stock = DB::table('stock_levels')
            ->select('variant_id')
            ->selectRaw('SUM(on_hand - reserved) as available')
            ->groupBy('variant_id');

        $rows = DB::table('product_variants')
            ->leftJoinSub($stock, 'variant_stock', 'variant_stock.variant_id', '=', 'product_variants.id')
            ->where('product_variants.status', 'active')
            ->groupBy('product_variants.product_id')
            ->select('product_variants.product_id')
            ->selectRaw('MIN(product_variants.price)')
            ->selectRaw('MAX(CASE WHEN COALESCE(variant_stock.available, 0) > 0 THEN 1 ELSE 0 END)')
            ->selectRaw('?', [now()->toDateTimeString()]);

        DB::table('product_listing_stats')->insertUsing(['product_id', 'price_min', 'in_stock', 'updated_at'], $rows);
    }

    public function down(): void
    {
        DB::table('product_listing_stats')->delete();
    }
};
