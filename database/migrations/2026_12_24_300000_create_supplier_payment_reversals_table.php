<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * DATABASE-DESIGN §3.2 `supplier_payment_reversals` — a mistaken supplier payment undone.
 * `supplier_payments` is immutable and feeds an append-only ledger entry (rule 8), so a
 * reversal is a new row here plus a mirror `supplier_payment` ledger entry (direction in,
 * source `supplier_payment_reversal`), never an edit. `supplier_payment_id` is UNIQUE: a
 * payment is reversed at most once. `reversed_on` is the Dhaka date the correction was made
 * (rule 11); the original keeps its own day. Insert-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payment_reversals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('supplier_payment_id')->unique()->constrained('supplier_payments')->restrictOnDelete();
            $table->foreignId('supplier_id')->constrained('suppliers')->restrictOnDelete();
            $table->foreignId('purchase_id')->nullable()->constrained('purchases')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->date('reversed_on');
            $table->string('reason', 500);
            $table->foreignId('reversed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['supplier_id', 'reversed_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_payment_reversals');
    }
};
