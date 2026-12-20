<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-24: the nightly `DailySummaryRollup` counts cancellations and returns per Dhaka day
 * (`cancelled_at`, `returned_at` ranges), and the verification queue filters on
 * `verification_status` newest first; all three scanned `orders` (EXPLAIN in 02-database.md §6).
 * Adding a secondary index is an online ALTER on InnoDB (in place, concurrent writes allowed), so
 * it does not lock `orders`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->index('cancelled_at');
            $table->index('returned_at');
            $table->index(['verification_status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex(['cancelled_at']);
            $table->dropIndex(['returned_at']);
            $table->dropIndex(['verification_status', 'created_at']);
        });
    }
};
