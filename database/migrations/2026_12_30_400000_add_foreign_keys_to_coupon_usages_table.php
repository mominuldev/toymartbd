<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `coupon_usages` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). A coupon use belongs to an order (never deleted, rule 12) and, when known, a customer.
 *
 *   - `order_id` → `orders` (RESTRICT on delete)
 *   - `customer_id` → `customers` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('coupon_usages', function (Blueprint $table): void {
            $table->foreign('order_id')->references('id')->on('orders')->restrictOnDelete();
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('coupon_usages', function (Blueprint $table): void {
            $table->dropForeign(['order_id']);
            $table->dropForeign(['customer_id']);
        });
    }
};
