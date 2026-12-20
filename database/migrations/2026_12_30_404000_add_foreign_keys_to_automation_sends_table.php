<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `automation_sends` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). An automated message's customer, the gift coupon it carried (coupons are never deleted while used) and its log row (logs will be pruned by retention, D-18).
 *
 *   - `customer_id` → `customers` (SET NULL on delete)
 *   - `coupon_id` → `coupons` (RESTRICT on delete)
 *   - `notification_log_id` → `notification_logs` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('automation_sends', function (Blueprint $table): void {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
            $table->foreign('coupon_id')->references('id')->on('coupons')->restrictOnDelete();
            $table->foreign('notification_log_id')->references('id')->on('notification_logs')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('automation_sends', function (Blueprint $table): void {
            $table->dropForeign(['customer_id']);
            $table->dropForeign(['coupon_id']);
            $table->dropForeign(['notification_log_id']);
        });
    }
};
