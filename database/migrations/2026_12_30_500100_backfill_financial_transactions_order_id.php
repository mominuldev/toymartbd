<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Audit D-11, data step: fills `financial_transactions.order_id` on entries written before the
 * column existed. The one sanctioned write to existing ledger rows (DATABASE-DESIGN §13): it
 * sets a column that was NULL to the order the entry already belonged to — no amount, type,
 * date or flag changes — and only where it is still NULL, so it is safe to run twice.
 * `toymart:finance:verify` then proves every stored `order_id` matches its source.
 *
 * The source map is a frozen copy of OrderLedgerSources::MAP as of this migration, so a later
 * change to that class can never change what this did. Forward-only.
 */
return new class extends Migration
{
    /** source_type → null (the source id is the order id) or [table, column]. */
    private const array MAP = [
        'order' => null,
        'order_reversal' => null,
        'order_courier_return' => null,
        'shipment' => ['shipments', 'order_id'],
        'refund' => ['refunds', 'order_id'],
        'order_return' => ['order_returns', 'order_id'],
        'refund_payout' => ['refunds', 'order_id'],
        'payment' => ['payments', 'order_id'],
        'manual_cod_receipt' => ['manual_cod_receipts', 'order_id'],
        'courier_settlement_item' => ['courier_settlement_items', 'order_id'],
        'expense' => ['expenses', 'order_id'],
        'expense_void' => ['expenses', 'order_id'],
        'expense_payment' => ['expenses', 'order_id'],
    ];

    public function up(): void
    {
        foreach (self::MAP as $sourceType => $target) {
            if ($target === null) {
                // Only where the order exists: an entry naming a missing order stays NULL and
                // toymart:finance:verify keeps reporting it.
                DB::table('financial_transactions')
                    ->where('source_type', $sourceType)
                    ->whereNull('order_id')
                    ->whereExists(static fn ($q) => $q->selectRaw('1')->from('orders')->whereColumn('orders.id', 'financial_transactions.source_id'))
                    ->update(['order_id' => DB::raw('source_id')]);

                continue;
            }

            [$table, $column] = $target;
            DB::table('financial_transactions')
                ->where('source_type', $sourceType)
                ->whereNull('order_id')
                ->update(['order_id' => DB::raw("(SELECT {$table}.{$column} FROM {$table} WHERE {$table}.id = financial_transactions.source_id)")]);
        }
    }

    public function down(): void
    {
        // Forward-only: the column itself is dropped by the previous migration's down().
    }
};
