<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-16: `(occurred_on, type)` is a strict left prefix of `ft_report_cover_idx`
 * `(occurred_on, is_recognised_revenue, is_cash_movement, type, direction, amount)`, which every
 * by-day ledger read already uses (EXPLAIN in 02-database.md §6). One fewer B-tree on every
 * ledger insert. Dropping a secondary index is an in-place, non-locking ALTER on InnoDB.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->dropIndex(['occurred_on', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->index(['occurred_on', 'type']);
        });
    }
};
