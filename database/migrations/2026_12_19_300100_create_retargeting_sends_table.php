<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One retargeting message per (campaign, customer, subject), with its `notification_logs`
 * row. Only a queued message is recorded: a customer skipped for consent, an opt-out or the
 * frequency cap is re-checked on the next run, so a later opt-in still counts. UNIQUE on the triple, so a re-run,
 * a retried job or two schedulers can never message the same customer twice for the same
 * reason (subject: `once`, `last_order:Y-m-d`, `cart:{id}`, `child:{id}:{year}`).
 *
 * `phone_hash` (SHA-256, never the number — rule 20) lets the store-wide frequency cap count
 * this send. `recovered_order_id` is the first order placed within the attribution window
 * after the message; revenue is read from that order only once it is delivered (rule 10).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retargeting_sends', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('campaign_id')->constrained('retargeting_campaigns')->cascadeOnDelete();
            $table->unsignedBigInteger('customer_id');
            $table->string('subject', 60);
            $table->string('phone_hash', 64)->nullable();
            $table->unsignedBigInteger('cart_id')->nullable();
            $table->unsignedBigInteger('notification_log_id')->nullable();
            $table->foreignId('recovered_order_id')->nullable()->constrained('orders')->nullOnDelete();
            $table->timestamp('recovered_at')->nullable();
            $table->timestamps();

            $table->unique(['campaign_id', 'customer_id', 'subject']);
            $table->index(['customer_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retargeting_sends');
    }
};
