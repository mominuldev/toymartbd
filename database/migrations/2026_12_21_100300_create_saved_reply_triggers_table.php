<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What makes a saved reply answer by itself (F2): an `exact` line ("delivery charge koto") or a
 * `words` rule ("delivery + charge"). `normalized` is the comparison key — spacing, punctuation,
 * case and Bangla vs Western digits removed (Inbox\Support\ReplyText) — and is unique per kind, so
 * one customer message can never point at two replies. Replaced as a whole on every save.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_reply_triggers', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('saved_reply_id')->constrained('saved_replies')->cascadeOnDelete();
            $table->string('kind', 8)->comment('exact | words');
            $table->string('raw', 200)->comment('as the owner wrote it');
            $table->string('normalized', 200);

            $table->unique(['kind', 'normalized']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_reply_triggers');
    }
};
