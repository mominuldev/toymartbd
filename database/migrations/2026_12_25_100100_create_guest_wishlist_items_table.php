<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The toys on a guest wishlist. One row per (list, product), like `wishlist_items`; price and
 * stock are never copied — the list reads them live. Rows go with their list (cascade).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_wishlist_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('guest_wishlist_id')->constrained('guest_wishlists')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['guest_wishlist_id', 'product_id']);
            $table->index('product_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_wishlist_items');
    }
};
