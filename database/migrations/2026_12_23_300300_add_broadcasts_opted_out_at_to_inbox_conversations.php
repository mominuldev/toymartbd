<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Broadcast opt-out (F9): every broadcast ends with "Reply STOP to stop these"; a customer who replies STOP
 * (or "stop", "বন্ধ") gets this stamp and is left out of every broadcast audience from then on (skip reason
 * `opted_out`). Nullable, added in place; one concern.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dateTime('broadcasts_opted_out_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('inbox_conversations', function (Blueprint $table): void {
            $table->dropColumn('broadcasts_opted_out_at');
        });
    }
};
