<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Scheduled publishes of a layout (the homepage or one page). `blocks` is the draft frozen when
 * the editor scheduled it, so edits made afterwards are never published by accident. `status`
 * runs pending → published | cancelled | failed, once. `pending_placement` repeats the placement
 * while the row is pending and is null afterwards: its unique index allows one pending schedule
 * per layout on both MySQL and SQLite (neither needs a partial index). `publish_at` is UTC; the
 * admin enters Dhaka time.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_layout_schedules', function (Blueprint $table): void {
            $table->id();
            $table->string('placement', 32)->comment('LayoutKey: home | page:{id}');
            $table->string('pending_placement', 32)->nullable()->unique()->comment('placement while pending, else null');
            $table->json('blocks');
            $table->unsignedSmallInteger('block_count')->default(0);
            $table->char('content_hash', 64);
            $table->timestamp('publish_at')->nullable();
            $table->string('note', 191)->nullable();
            $table->string('status', 16)->default('pending')->comment('pending|published|cancelled|failed');
            $table->string('failure_reason', 1000)->nullable();
            $table->unsignedInteger('published_version')->nullable()->comment('the live version after it ran');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'publish_at']);
            $table->index(['placement', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_layout_schedules');
    }
};
