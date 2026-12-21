<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * `customers.lifetime_value` (audit FU-Q6): the ledger lifetime value — Σ order_financials.revenue
 * − Σ refund_amount over the customer's orders — kept on the row by the customer aggregate
 * projection, so the Customers list, segments, retargeting audiences and customer analytics stop
 * joining an unfiltered `orders ⋈ order_financials GROUP BY customer_id` on every request.
 *
 * Expand step: a column with a default is an instant metadata change on MySQL 8.4. The next
 * migration fills existing customers.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->decimal('lifetime_value', 14, 2)->default('0.00')->after('avg_order_value')
                ->comment('Ledger lifetime value: Σ order_financials.revenue − refund_amount (projection)');
            $table->index('lifetime_value');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropIndex(['lifetime_value']);
            $table->dropColumn('lifetime_value');
        });
    }
};
