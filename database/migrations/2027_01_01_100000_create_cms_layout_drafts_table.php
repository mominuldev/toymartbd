<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The state of one placement's draft as a whole (docs/api/cms-blocks-draft.md); the blocks
 * themselves stay in `cms_blocks`. Created lazily by the first write, so a missing row reads as
 * version 1. `lock_version` goes up with every change and protects the data: a save made against
 * an older one is refused. The `lock*` columns are the advisory "someone is editing" lock.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cms_layout_drafts', function (Blueprint $table): void {
            $table->id();
            $table->string('placement', 24)->unique()->comment('LayoutKey: home | page:{id}');
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('saved_at')->nullable();
            $table->foreignId('locked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('lock_token')->nullable()->comment('The browser tab that holds the lock');
            $table->timestamp('locked_until')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cms_layout_drafts');
    }
};
