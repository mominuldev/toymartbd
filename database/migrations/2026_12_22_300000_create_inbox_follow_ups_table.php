<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Follow-ups inside Meta's 24-hour window (F8, docs/_design/10-inbox-free-replies.md §11): one row per
 * customer visit — a visit starts with a customer message after 24 hours of silence from them. Judged
 * hot / warm / none by rules 3 hours after their last message; at most 2 reminders, never after 23 hours.
 * `inbound_at` is the customer's last message the runner has seen; `step` the reminders written (0–2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id')->constrained('inbox_conversations')->cascadeOnDelete();
            $table->dateTime('visit_started_at');
            $table->dateTime('inbound_at')->comment("the customer's last message seen");
            $table->dateTime('judged_at')->nullable();
            $table->string('temperature', 8)->default('none')->comment('hot | warm | none');
            $table->string('status', 12)->default('watching')->comment('watching | planned | sent | replied | skipped | cancelled');
            $table->unsignedTinyInteger('step')->default(0)->comment('reminders written, 0–2');
            $table->dateTime('next_due_at')->nullable();
            $table->foreignId('last_sent_message_id')->nullable()->constrained('inbox_messages')->nullOnDelete();
            $table->dateTime('first_sent_at')->nullable();
            $table->dateTime('last_sent_at')->nullable();
            $table->string('skip_reason', 24)->nullable();
            $table->dateTime('replied_at')->nullable();
            $table->dateTime('ordered_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_id', 'visit_started_at']);
            $table->index(['status', 'next_due_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_follow_ups');
    }
};
