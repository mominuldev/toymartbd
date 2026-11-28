<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Live chat (owner decisions 2026-11-28/29, docs/api/live-chat.md): one row per storefront visitor
 * session. The Next.js server keeps the visitor's opaque token in an httpOnly cookie and forwards it;
 * only its SHA-256 hash is stored here (`token_hash`), so a database read never yields a usable
 * token. The session maps to at most one `live_chat` conversation, created by the visitor's first
 * message (`external_thread_id = lc:{public_id}`).
 *
 * Presence (current page, pages this visit, source) is stored as a path and a source label only —
 * never a query string, never the IP address. The phone the visitor gives is E.164, shown masked
 * without customers.view_pii (rule 20); the customer it matches is an UNVERIFIED match.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_chat_sessions', function (Blueprint $table): void {
            $table->id();
            $table->char('public_id', 26)->unique()->comment('ULID; the conversation thread id is lc:{public_id}');
            $table->char('token_hash', 64)->unique()->comment('sha256 of the visitor token; the token itself is never stored');
            $table->foreignId('conversation_id')->nullable()->unique()->constrained('inbox_conversations')->nullOnDelete();
            $table->string('locale', 2)->default('bn');
            $table->string('visitor_name', 80)->nullable();
            $table->string('visitor_phone', 20)->nullable()->comment('E.164; masked without customers.view_pii');
            $table->foreignId('customer_id')->nullable()->comment('matched by phone; NOT verified')->constrained('customers')->nullOnDelete();
            $table->string('device', 16)->nullable()->comment('mobile|tablet|desktop, from the user agent; the agent is not stored');
            $table->unsignedInteger('visit_count')->default(1);
            $table->timestamp('visit_started_at')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->timestamp('visitor_typing_until')->nullable();
            $table->timestamp('shop_typing_until')->nullable();
            $table->timestamp('left_at')->nullable();
            $table->timestamp('left_message_at')->nullable()->comment('used the offline leave-a-message form');
            $table->string('current_path', 255)->nullable()->comment('path only, never a query string');
            $table->string('source', 40)->nullable()->comment('this visit: direct, google, facebook, a referrer host or a utm_source');
            $table->string('started_path', 255)->nullable();
            $table->string('started_source', 40)->nullable();
            $table->json('pages')->nullable()->comment('this visit, newest last, at most 10 {path, at}');
            $table->timestamp('expires_at')->comment('sliding: 30 days after the last activity');
            $table->timestamps();

            $table->index('expires_at');
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_chat_sessions');
    }
};
