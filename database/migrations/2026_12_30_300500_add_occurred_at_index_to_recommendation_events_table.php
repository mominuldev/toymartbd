<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-25: `RecommendationFunnel` reads a date range on `occurred_at` grouped by placement and
 * event, and the first measured event, ordered by `occurred_at`. The only index led with
 * `placement`, so both scanned the largest analytics table. `(occurred_at, event, placement)`
 * covers the range query and lets the first-event read stop at its first row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('recommendation_events', function (Blueprint $table): void {
            $table->index(['occurred_at', 'event', 'placement'], 'reco_events_occurred_event_placement_index');
        });
    }

    public function down(): void
    {
        Schema::table('recommendation_events', function (Blueprint $table): void {
            $table->dropIndex('reco_events_occurred_event_placement_index');
        });
    }
};
