<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `refunds.gateway_checked_at` — when the refund poller (`toymart:payments:refunds`) last
 * asked the provider about a `processing` refund. The poller takes the least recently
 * checked first, so a refund the provider never settles cannot starve the others.
 * Expand-only: nullable, no default, no backfill.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->timestamp('gateway_checked_at')->nullable()->after('processed_at');
            $table->index(['status', 'gateway_checked_at']);
        });
    }

    public function down(): void
    {
        Schema::table('refunds', function (Blueprint $table): void {
            $table->dropIndex(['status', 'gateway_checked_at']);
            $table->dropColumn('gateway_checked_at');
        });
    }
};
