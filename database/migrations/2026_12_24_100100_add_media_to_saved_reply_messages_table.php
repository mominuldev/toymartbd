<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * F1b: a saved-reply message may be an `image` (a media-library image, `media_id`) or a `video` /
 * `audio` file (`inbox_media_file_id`). Additive and nullable on a small table; `kind` stays a
 * string (text | product | image | video | audio).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('saved_reply_messages', function (Blueprint $table): void {
            $table->foreignId('media_id')->nullable()->after('product_id')->constrained('media')->nullOnDelete();
            $table->foreignId('inbox_media_file_id')->nullable()->after('media_id')->constrained('inbox_media_files')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('saved_reply_messages', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('inbox_media_file_id');
            $table->dropConstrainedForeignId('media_id');
        });
    }
};
