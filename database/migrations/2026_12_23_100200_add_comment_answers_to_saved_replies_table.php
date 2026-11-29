<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F6 (docs/_design/10-inbox-free-replies.md §13): a shared saved reply may also answer Facebook comments,
 * free — a public line under the comment (rotated through `comment_variants` so Facebook never sees the
 * same sentence again and again) plus one private reply. `comment_use_count` drives the rotation. The
 * table is young (F1) and small (≤ 500 rows), so the columns are added with their defaults in one step.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_replies', function (Blueprint $table): void {
            $table->boolean('comment_enabled')->default(false)->after('auto_send')->comment('answer matching Facebook comments, free (shared only)');
            $table->string('comment_public_text', 500)->nullable()->after('comment_enabled');
            $table->json('comment_variants')->nullable()->after('comment_public_text')->comment('other wordings of the public line');
            $table->unsignedInteger('comment_use_count')->default(0)->after('comment_variants');
        });
    }

    public function down(): void
    {
        Schema::table('saved_replies', function (Blueprint $table): void {
            $table->dropColumn(['comment_enabled', 'comment_public_text', 'comment_variants', 'comment_use_count']);
        });
    }
};
