<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per conversation a broadcast reached or skipped (F9). Written when the broadcast starts: `queued`
 * for the audience, `skipped` + `skip_reason` for the chats the audience rules always exclude. A queued row
 * is re-checked when its chunk runs (`written_at` = its messages were written) and settles `sent`,
 * `skipped` or `failed` when the send job runs. `replied_at` (a customer message within 24 h) and
 * `ordered_at` (a linked customer's order within 7 days) are stamped by the runner for the stats.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_broadcast_recipients', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('broadcast_id')->constrained('inbox_broadcasts')->cascadeOnDelete();
            $table->foreignId('conversation_id')->constrained('inbox_conversations')->cascadeOnDelete();
            $table->string('status', 8)->default('queued')->comment('queued | sent | skipped | failed');
            $table->string('skip_reason', 24)->nullable();
            $table->json('message_ids')->nullable();
            $table->dateTime('written_at')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('replied_at')->nullable();
            $table->dateTime('ordered_at')->nullable();
            $table->timestamps();

            $table->unique(['broadcast_id', 'conversation_id']);
            $table->index(['conversation_id', 'written_at']);
            $table->index(['status', 'sent_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_broadcast_recipients');
    }
};
