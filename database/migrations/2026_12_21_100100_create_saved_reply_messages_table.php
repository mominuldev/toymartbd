<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The messages of one saved reply, sent one after another in `position` order: `text` (a body
 * that may name allowlisted blanks such as {delivery_inside_dhaka}, filled on the server when it
 * is used) or `product` (a product card: name + storefront link, no price — rule 1). Replaced as a
 * whole on every save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_reply_messages', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('saved_reply_id')->constrained('saved_replies')->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->string('kind', 16)->comment('text | product');
            $table->text('body')->nullable();
            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();

            $table->unique(['saved_reply_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_reply_messages');
    }
};
