<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `notification_preferences` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). A customer's messaging preferences belong to the customer.
 *
 *   - `customer_id` → `customers` (CASCADE on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            $table->foreign('customer_id')->references('id')->on('customers')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('notification_preferences', function (Blueprint $table): void {
            $table->dropForeign(['customer_id']);
        });
    }
};
