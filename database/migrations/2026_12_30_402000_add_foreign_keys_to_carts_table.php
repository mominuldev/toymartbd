<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `carts` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). A cart's customer, the order it became, the order a recovery message won back, the chosen address (a customer may delete an address: the cart forgets it) and the cart a guest cart was merged into (expired carts are pruned).
 *
 *   - `customer_id` → `customers` (SET NULL on delete)
 *   - `order_id` → `orders` (RESTRICT on delete)
 *   - `recovered_order_id` → `orders` (RESTRICT on delete)
 *   - `shipping_address_id` → `addresses` (SET NULL on delete)
 *   - `merged_into_cart_id` → `carts` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('order_id')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('recovered_order_id')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('shipping_address_id')->references('id')->on('addresses')->nullOnDelete();
            $table->foreign('merged_into_cart_id')->references('id')->on('carts')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('carts', function (Blueprint $table): void {
            $table->dropForeign(['customer_id']);
            $table->dropForeign(['order_id']);
            $table->dropForeign(['recovered_order_id']);
            $table->dropForeign(['shipping_address_id']);
            $table->dropForeign(['merged_into_cart_id']);
        });
    }
};
