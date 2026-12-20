<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `retargeting_campaigns` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). The coupon a campaign offers.
 *
 *   - `coupon_id` → `coupons` (RESTRICT on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('retargeting_campaigns', function (Blueprint $table): void {
            $table->foreign('coupon_id')->references('id')->on('coupons')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('retargeting_campaigns', function (Blueprint $table): void {
            $table->dropForeign(['coupon_id']);
        });
    }
};
