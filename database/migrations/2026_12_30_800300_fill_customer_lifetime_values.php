<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Fills `customers.lifetime_value` from `order_financials` (audit FU-Q6), 500 customers per
 * statement. The definition is frozen here as it stands on 2026-12-21 (CustomerLedgerValues):
 * Σ revenue − Σ refund_amount over the customer's orders. A full recomputation per customer, so
 * a re-run changes nothing; the aggregate projection keeps it current from here on.
 */
return new class extends Migration
{
    public function up(): void
    {
        $value = 'COALESCE((SELECT SUM(order_financials.revenue) - SUM(order_financials.refund_amount)'
            .' FROM orders JOIN order_financials ON order_financials.order_id = orders.id'
            .' WHERE orders.customer_id = customers.id), 0)';

        DB::table('customers')->select('id')->orderBy('id')->chunkById(500, function ($customers) use ($value): void {
            $ids = $customers->pluck('id')->all();
            DB::table('customers')->whereIn('id', $ids)->update(['lifetime_value' => DB::raw($value)]);
        });
    }

    public function down(): void
    {
        // Nothing: the previous migration's down() drops the column.
    }
};
