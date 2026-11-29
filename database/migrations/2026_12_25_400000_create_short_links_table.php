<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * First-party short links for outbound SMS (P8 follow-up, docs/api/short-links.md). A Bangla SMS
 * is UCS-2 — 70 characters a segment — so a 70-character storefront URL costs a whole segment;
 * `tmbd.co/{code}` costs 18.
 *
 * `code` is 10 random characters from a lowercase, unambiguous alphabet (~49.5 bits), so it is
 * unique under any collation (utf8mb4_0900_ai_ci is case-insensitive). `target` is encrypted
 * (a cart-restore link carries a restore token that cart_recoveries keeps only as a hash).
 * Nothing about the recipient is stored — no phone, no customer id, no IP, no user agent
 * (rule 20); `notification_log_id` points at the log, whose recipient is masked. Expired rows are pruned daily.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('short_links', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 16)->unique();
            $table->text('target')->comment('encrypted absolute storefront URL');
            $table->string('purpose', 32)->index()->comment('ShortLinkPurpose');
            $table->foreignId('notification_log_id')->nullable()->constrained('notification_logs')->nullOnDelete();
            $table->unsignedInteger('clicks')->default(0);
            $table->timestamp('first_clicked_at')->nullable();
            $table->timestamp('last_clicked_at')->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('short_links');
    }
};
