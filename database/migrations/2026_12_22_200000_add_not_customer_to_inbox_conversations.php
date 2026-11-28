<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox views, F5 (docs/_design/10-inbox-free-replies.md): "Not a customer" — a supplier, a
 * courier rider, a friend. Such a chat gets no welcome, no follow-ups and no Waiting count, but
 * stays in Open / Done / Unread. Additive and nullable (expand only, no data migration), on
 * `inbox_conversations` — never `orders`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->timestamp('not_customer_at')->nullable()->after('resolved_at');
            $table->foreignId('not_customer_by')->nullable()->after('not_customer_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('not_customer_by');
            $table->dropColumn('not_customer_at');
        });
    }
};
