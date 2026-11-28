<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inbox saved replies (docs/_design/10-inbox-free-replies.md, F1; Figma B · 48): answers staff send
 * from any chat by typing `/` and the shortcut. A reply is shared with the team (`owner_user_id`
 * null) or private to one staff member. Archived, never deleted, so a shortcut stays taken and a
 * restore never collides. `use_count`/`last_used_at` order the composer picker.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('saved_replies', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->string('shortcut', 40)->unique()->comment('typed after / in the composer; lower-case letters, digits, dashes');
            $table->string('folder', 40)->nullable();
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete()->comment('null = shared with the team');
            $table->unsignedInteger('use_count')->default(0);
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['archived_at', 'owner_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_replies');
    }
};
