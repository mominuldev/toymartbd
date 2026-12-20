<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `retargeting_sends` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). A retargeting message's customer, its cart (expired carts are pruned; dedupe keys on `subject`, which keeps `cart:{id}`, so a null here changes no decision) and its log row.
 *
 *   - `customer_id` → `customers` (RESTRICT on delete)
 *   - `cart_id` → `carts` (SET NULL on delete)
 *   - `notification_log_id` → `notification_logs` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retargeting_sends', function (Blueprint $table): void {
            $table->foreign('customer_id')->references('id')->on('customers')->restrictOnDelete();
            $table->foreign('cart_id')->references('id')->on('carts')->nullOnDelete();
            $table->foreign('notification_log_id')->references('id')->on('notification_logs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('retargeting_sends', function (Blueprint $table): void {
            $table->dropForeign(['customer_id']);
            $table->dropForeign(['cart_id']);
            $table->dropForeign(['notification_log_id']);
        });
    }
};
