<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Unfinished orders (Figma B · 02b 789:76264, docs/api/unfinished-orders.md): the staff call
 * log for a checkout that captured a phone but never became an order. One row per call or
 * note. Insert-only — the list's follow-up status is the latest row, never a column that
 * gets overwritten. The cart may be purged after it expires; its log goes with it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cart_follow_ups', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('cart_id')->constrained('carts')->cascadeOnDelete();
            $table->string('outcome', 24)->comment('FollowUpOutcome');
            $table->string('note', 500)->nullable();
            $table->timestamp('callback_at')->nullable()->comment('UTC; only for call_back');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->index(['cart_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cart_follow_ups');
    }
};
