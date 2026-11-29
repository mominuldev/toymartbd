<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcasts (F9) and follow-ups (F8) select "customers who wrote within the last N hours" per channel;
 * without this index each is a full scan of inbox_conversations. MySQL 8 adds a secondary index in place
 * without locking writes. One concern: this index only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->index(['channel', 'last_inbound_at'], 'inbox_conversations_channel_last_inbound_index');
        });
    }

    public function down(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dropIndex('inbox_conversations_channel_last_inbound_index');
        });
    }
};
