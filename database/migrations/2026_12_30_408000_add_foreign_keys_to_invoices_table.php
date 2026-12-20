<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `invoices` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). The last order event an invoice snapshot reflects (order_events are append-only).
 *
 *   - `order_event_id` → `order_events` (RESTRICT on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->foreign('order_event_id')->references('id')->on('order_events')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table): void {
            $table->dropForeign(['order_event_id']);
        });
    }
};
