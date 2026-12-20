<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The storefront listing projection (audit A-2, DATABASE-DESIGN §3.1): one row per product
 * that has at least one active variant, holding its listing price (lowest active variant
 * price) and whether an active variant has available stock. A projection of
 * `product_variants` and `stock_levels`, rebuilt by `toymart:catalog:listing-stats --repair`;
 * written only by Catalog's ListingStats service. Filled by the next migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('product_listing_stats', function (Blueprint $table): void {
            $table->foreignId('product_id')->primary()->constrained('products')->cascadeOnDelete();
            $table->decimal('price_min', 14, 2)->comment('MIN(price) over active variants');
            $table->boolean('in_stock')->comment('an active variant has SUM(on_hand - reserved) > 0');
            $table->timestamp('updated_at')->nullable();

            $table->index(['in_stock', 'price_min']);
            $table->index('price_min');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('product_listing_stats');
    }
};
