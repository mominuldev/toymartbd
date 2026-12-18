<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Instagram comments (2026-12-18): a post is a Facebook Page post or an Instagram media item. Existing rows
// are Facebook. Additive with a default, so no backfill and no lock beyond the metadata change.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inbox_posts', function (Blueprint $table): void {
            $table->string('platform', 16)->default('facebook')->after('external_id');
            $table->index('platform');
        });
    }

    public function down(): void
    {
        Schema::table('inbox_posts', function (Blueprint $table): void {
            $table->dropIndex(['platform']);
            $table->dropColumn('platform');
        });
    }
};
