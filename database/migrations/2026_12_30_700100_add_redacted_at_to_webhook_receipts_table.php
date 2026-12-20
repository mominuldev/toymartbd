<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When a webhook receipt's body and headers were blanked under `retention.webhook_payload_days`
 * (audit D-18, owner decision 2026-12-21). The row itself stays: its UNIQUE
 * (provider, external_event_id) is the replay guard.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('webhook_receipts', function (Blueprint $table): void {
            $table->timestamp('redacted_at')->nullable()->after('error');
        });
    }

    public function down(): void
    {
        Schema::table('webhook_receipts', function (Blueprint $table): void {
            $table->dropColumn('redacted_at');
        });
    }
};
