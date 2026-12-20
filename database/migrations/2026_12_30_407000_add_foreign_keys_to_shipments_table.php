<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `shipments` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). The courier zone a shipment was booked to (rule 32). Courier locations are deactivated by a sync, never deleted, so a booked shipment always finds its zone.
 *
 *   - `courier_location_id` → `courier_locations` (RESTRICT on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->foreign('courier_location_id')->references('id')->on('courier_locations')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('shipments', function (Blueprint $table): void {
            $table->dropForeign(['courier_location_id']);
        });
    }
};
