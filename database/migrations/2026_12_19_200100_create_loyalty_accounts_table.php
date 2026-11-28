<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per loyalty member: the projection of `loyalty_transactions` (rule 8). Written only
 * by LoyaltyLedger inside an Action's transaction, under this row's lock, and rebuildable at
 * any time by RebuildLoyaltyAccounts. Invariant: `points_balance` = Σ ledger points.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loyalty_accounts', function (Blueprint $table): void {
            $table->foreignId('customer_id')->primary()->constrained('customers')->restrictOnDelete();
            $table->integer('points_balance')->default(0);
            $table->unsignedInteger('points_earned')->default(0)->comment('earned + bonus, lifetime');
            $table->unsignedInteger('points_reversed')->default(0)->comment('taken back on refunds and returns, lifetime');
            $table->integer('points_adjusted')->default(0)->comment('net staff adjustments, lifetime');
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamps();

            $table->index('points_balance');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_accounts');
    }
};
