<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Photos, videos, voice notes and files customers send (F1c, docs/_design/10-inbox-free-replies.md §20).
 * One row per attachment of an inbound message, written with the message (`pending`, holding the
 * provider's reference) and copied to our private disk by a queued job after commit (rule 4). Meta's
 * links expire (WhatsApp: 5 minutes per URL, 7 days per media id), so the thread never shows them.
 * `source` is cleared once the copy is stored.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_inbound_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_message_id')->constrained('inbox_messages')->cascadeOnDelete();
            $table->unsignedTinyInteger('position')->default(0);
            $table->string('type', 16)->comment('image | video | audio | file');
            $table->string('status', 16)->default('pending')->comment('pending | stored | failed');
            $table->string('failure', 32)->nullable()->comment('gone | too_large | not_configured | refused | transport | expired');
            $table->text('source')->nullable()->comment('provider CDN url or media id; null once stored');
            $table->string('disk', 32)->nullable()->comment('where path lives, so changing INBOX_INBOUND_DISK orphans nothing');
            $table->string('path', 191)->nullable();
            $table->string('mime', 100)->nullable();
            $table->string('filename', 191)->nullable();
            $table->unsignedInteger('size_bytes')->nullable();
            $table->boolean('voice')->default(false);
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('stored_at')->nullable();
            $table->timestamps();

            $table->unique(['conversation_message_id', 'position']);
            $table->index('status');
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_inbound_media');
    }
};
