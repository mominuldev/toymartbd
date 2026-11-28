<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox AI auto-reply, stage 1 (docs/_design/09-inbox-ai-auto-reply.md). Additive and nullable
 * (expand only), on `inbox_conversations` — never `orders`.
 *
 *  - `ai_mode` — `auto` follows Integrations › AI › Auto-reply; `off` = staff switched the AI off
 *    for this thread.
 *  - `ai_paused_until` — a staff reply pauses the AI for `resume_hours`.
 *  - `ai_handed_over_at` / `ai_handover_reason` — the AI (or Take over) handed the thread to a
 *    person; it stays silent until the thread is resolved or handed back.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->string('ai_mode', 8)->default('auto')->after('needs_human')->comment('auto|off');
            $table->timestamp('ai_paused_until')->nullable()->after('ai_mode');
            $table->timestamp('ai_handed_over_at')->nullable()->after('ai_paused_until');
            $table->string('ai_handover_reason', 32)->nullable()->after('ai_handed_over_at');
        });
    }

    public function down(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dropColumn(['ai_mode', 'ai_paused_until', 'ai_handed_over_at', 'ai_handover_reason']);
        });
    }
};
