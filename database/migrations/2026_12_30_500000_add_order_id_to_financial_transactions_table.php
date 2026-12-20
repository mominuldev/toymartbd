<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Audit D-11: the order a ledger entry belongs to, stored with the entry. The source stays
 * polymorphic (`source_type`/`source_id`); `order_id` is resolved once by the writer
 * (EloquentLedger, through OrderLedgerSources) when the row is inserted and never changed
 * afterwards, so the ledger stays append-only (rule 8). NULL for an entry that belongs to no
 * order (a period expense, a supplier payment…).
 *
 * Per-order reads (the order_financials projection, receivables, the profit breakdown) become
 * one indexed query instead of one join per source type. RESTRICT: orders are never deleted
 * (rule 12). Existing rows are filled by the next migration.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->foreignId('order_id')->nullable()->after('source_id')->constrained('orders')->restrictOnDelete();
            $table->index(['order_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::table('financial_transactions', function (Blueprint $table): void {
            $table->dropForeign(['order_id']);
            $table->dropIndex(['order_id', 'type']);
            $table->dropColumn('order_id');
        });
    }
};
