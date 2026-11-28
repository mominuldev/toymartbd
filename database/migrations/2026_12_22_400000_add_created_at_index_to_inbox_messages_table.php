<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox analytics (F10) reads a Dhaka-date range of messages by `created_at`; without this index
 * every report is a full scan of inbox_messages. MySQL 8 adds a secondary index in place without
 * locking writes. One concern: this index only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->index('created_at', 'inbox_messages_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('inbox_messages', function (Blueprint $table): void {
            $table->dropIndex('inbox_messages_created_at_index');
        });
    }
};
