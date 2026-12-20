<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-17: `tracking_events (event_id)` is a left prefix of the UNIQUE
 * `tracking_events_idempotent (event_id, event_name, source)`, which serves every lookup by
 * `event_id`. One fewer B-tree on a high-volume insert path.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tracking_events', function (Blueprint $table): void {
            $table->dropIndex(['event_id']);
        });
    }

    public function down(): void
    {
        Schema::table('tracking_events', function (Blueprint $table): void {
            $table->index('event_id');
        });
    }
};
