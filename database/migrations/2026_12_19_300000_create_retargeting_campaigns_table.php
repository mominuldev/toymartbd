<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Retargeting campaigns (Figma B · 52 / B · 53, docs/api/retargeting.md). One row per
 * campaign: who (audience + filters), how (channel + a staff-made MARKETING template, an
 * optional coupon named by code), when (a trigger delay or one date, a Dhaka send window),
 * how often (frequency cap, store-wide) and when to stop. Every campaign starts as a `draft`;
 * only Schedule (marketing.send_campaigns) moves it on. Messages are `notification_logs`
 * rows; who was messaged is `retargeting_sends`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('retargeting_campaigns', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 120);
            $table->string('audience', 30);
            $table->json('filters')->nullable();
            $table->string('channel', 20);
            $table->string('template_key', 64)->nullable();
            $table->unsignedBigInteger('coupon_id')->nullable();
            $table->string('coupon_code', 40)->nullable();
            $table->string('utm_campaign', 60);
            $table->string('timing', 20);
            $table->unsignedSmallInteger('delay')->nullable();
            $table->timestamp('send_on')->nullable();
            $table->string('window_from', 5);
            $table->string('window_to', 5);
            $table->unsignedSmallInteger('frequency_cap_days');
            $table->boolean('stop_on_order')->default(true);
            $table->boolean('stop_on_reply')->default(true);
            $table->string('status', 20)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('scheduled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('scheduled_at')->nullable();
            $table->foreignId('paused_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('paused_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('last_run_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'audience']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('retargeting_campaigns');
    }
};
