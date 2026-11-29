<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Facebook Page comments, F6 (docs/_design/10-inbox-free-replies.md §13): one row per Page post that
 * received a comment. `external_id` is Graph's `{page-id}_{post-id}`. The caption is read once from
 * Graph in a queued job (rule 4) — `fetched_at` — and a product SKU or slug found in it links
 * `product_id` (free, no image recognition); staff correct it with "Fix product" (`product_source`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_posts', function (Blueprint $table): void {
            $table->id();
            $table->string('external_id', 191)->unique()->comment('Graph post id, {page-id}_{post-id}');
            $table->string('caption', 500)->nullable()->comment('the post message, cut to 500 characters');
            $table->string('permalink', 500)->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->string('product_source', 8)->nullable()->comment('caption | staff');
            $table->foreignId('product_set_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('fetched_at')->nullable()->comment('caption read from Graph');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_posts');
    }
};
