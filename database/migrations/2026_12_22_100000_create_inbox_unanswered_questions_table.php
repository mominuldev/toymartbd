<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F4 learning loop (docs/_design/10-inbox-free-replies.md §10): the customer questions no saved
 * reply answered for free. A rebuildable projection of inbound text (`inbox:rebuild-unanswered`),
 * one row per comparison key (Inbox\Support\ReplyText::key), each customer message counted once. `sample` is the latest wording;
 * `count_at_dismiss` lets a dismissed question come back after 3 more asks. Only `dismissed_at`
 * is staff state, and the rebuild keeps it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_unanswered_questions', function (Blueprint $table): void {
            $table->id();
            $table->string('normalized', 200)->unique()->comment('ReplyText::key of the message');
            $table->string('sample', 500)->comment('the latest customer wording');
            $table->unsignedInteger('count')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->foreignId('last_conversation_id')->nullable()->constrained('inbox_conversations')->nullOnDelete();
            $table->unsignedBigInteger('last_message_id')->nullable()->comment('the newest inbox_messages row counted: a re-read burst is not counted twice');
            $table->timestamp('dismissed_at')->nullable();
            $table->unsignedInteger('count_at_dismiss')->nullable();

            $table->index(['dismissed_at', 'last_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_unanswered_questions');
    }
};
