<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-23: foreign keys the `slug_history` references never got (docs/audits/full-review-2026-12,
 * DATABASE-DESIGN §13). The staff user who changed a slug.
 *
 *   - `user_id` → `users` (SET NULL on delete)
 *
 * An existing database must report no orphans first (`php artisan toymart:db:orphans`). On
 * MySQL an ADD FOREIGN KEY copies the table and blocks writes while it runs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('slug_history', function (Blueprint $table): void {
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('slug_history', function (Blueprint $table): void {
            $table->dropForeign(['user_id']);
        });
    }
};
