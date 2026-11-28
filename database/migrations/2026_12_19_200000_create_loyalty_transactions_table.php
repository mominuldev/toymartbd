<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The loyalty points ledger (Figma B · 49–51, owner decision 2026-11-28: earn only for now).
 * Append-only like `stock_movements` and `financial_transactions` (rule 8): a mistake is
 * corrected by a new reversing row, never an update or a delete. `loyalty_accounts` is the
 * rebuildable projection of it.
 *
 * `idempotency_key` makes every automatic entry safe to replay: `earn:order:{id}`,
 * `bonus:first_order:{customer}`, `reverse:refund:{refund}`, `reverse:return:{order}` — a
 * second OrderDelivered for the same order hits the unique key and writes nothing.
 *
 * `basis_amount` is the goods value the row counts toward a tier (delivered goods after
 * discounts, delivery charge excluded; negative on a reversal). `balance_after` is the
 * customer's points balance once this row applied, written under the account's row lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_transactions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('customers')->restrictOnDelete();
            $table->string('type', 20)->comment('earned | bonus | adjusted | reversed');
            $table->integer('points')->comment('signed: + credit, − debit');
            $table->integer('balance_after');
            $table->decimal('basis_amount', 14, 2)->default(0)->comment('goods value toward the tier; − on a reversal');
            $table->foreignId('order_id')->nullable()->constrained('orders')->restrictOnDelete();
            $table->string('source_type', 30)->nullable()->comment('order | refund | return | adjustment');
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('idempotency_key', 120)->unique();
            $table->string('tier_code', 30)->nullable()->comment('tier whose multiplier applied (earned rows)');
            $table->decimal('multiplier', 5, 2)->nullable();
            $table->string('reason', 40)->nullable()->comment('AdjustmentReason code (adjusted rows)');
            $table->string('note', 500)->nullable()->comment('staff-only note for the log');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('occurred_on')->comment('Dhaka date (rule 11)');
            $table->timestamp('created_at')->useCurrent();

            $table->index(['customer_id', 'id']);
            $table->index(['order_id', 'type']);
            $table->index(['occurred_on', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_transactions');
    }
};
