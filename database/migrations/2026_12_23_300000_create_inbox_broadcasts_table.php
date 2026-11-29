<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcasts to recent chatters (F9, docs/_design/10-inbox-free-replies.md §14): one short, owner-initiated
 * message — a shared saved reply, filled in per recipient on the server — to everyone who wrote within the
 * last few hours, sent free inside Meta's 24-hour window. `audience` holds the "Who" section
 * (channels, inbound_within_hours ≤ 23, interests, bought_before, skip_recent_hours). `offer_note` /
 * `offer_valid_until` are a staff note only — there is no discount engine behind them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_broadcasts', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120)->comment('staff only, never sent');
            $table->string('status', 12)->default('draft')->comment('draft | scheduled | sending | sent | cancelled');
            $table->json('audience');
            $table->foreignId('saved_reply_id')->nullable()->constrained('saved_replies')->nullOnDelete();
            $table->text('offer_note')->nullable();
            $table->dateTime('offer_valid_until')->nullable();
            $table->dateTime('tested_at')->nullable();
            $table->foreignId('tested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('scheduled_at')->nullable();
            $table->dateTime('started_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['status', 'scheduled_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_broadcasts');
    }
};
