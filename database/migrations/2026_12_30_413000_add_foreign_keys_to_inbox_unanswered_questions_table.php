<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `inbox_unanswered_questions` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). The newest message a question's count reflects (a rebuildable projection; a failed outbound message row may be deleted).
 *
 *   - `last_message_id` → `inbox_messages` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_unanswered_questions', function (Blueprint $table): void {
            $table->foreign('last_message_id')->references('id')->on('inbox_messages')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_unanswered_questions', function (Blueprint $table): void {
            $table->dropForeign(['last_message_id']);
        });
    }
};
