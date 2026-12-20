<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `cart_recoveries` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). An abandoned-cart recovery's customer, when known.
 *
 *   - `customer_id` → `customers` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cart_recoveries', function (Blueprint $table): void {
            $table->foreign('customer_id')->references('id')->on('customers')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('cart_recoveries', function (Blueprint $table): void {
            $table->dropForeign(['customer_id']);
        });
    }
};
