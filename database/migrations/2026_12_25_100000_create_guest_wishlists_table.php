<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A signed-out shopper's wishlist (storefront spec §A22: saving works without login). Found by
 * its own opaque token, never the cart token — see DATABASE-DESIGN §3.3. Only the SHA-256 of the
 * token is stored. `expires_at` slides forward on every save/remove; `toymart:wishlists:prune`
 * deletes lists past it. Merged into `wishlist_items` and deleted when the shopper signs in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('guest_wishlists', function (Blueprint $table): void {
            $table->id();
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('guest_wishlists');
    }
};
