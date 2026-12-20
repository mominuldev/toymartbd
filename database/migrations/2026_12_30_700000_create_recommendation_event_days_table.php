<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Daily counts of recommendation events (audit A-4/D-18, retention owner decision 2026-12-21):
 * raw `recommendation_events` older than `retention.recommendation_events_days` are rolled up
 * here per Dhaka day, placement and event, then deleted, in one transaction per day. The
 * recommendation funnel sums both, so its history survives the prune.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recommendation_event_days', function (Blueprint $table): void {
            $table->date('day')->comment('Dhaka date');
            $table->string('placement', 32)->comment('RecommendationPlacement');
            $table->string('event', 16)->comment('RecommendationEventType');
            $table->unsignedInteger('events_count');

            $table->primary(['day', 'placement', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recommendation_event_days');
    }
};
