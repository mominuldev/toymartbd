<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The product video chosen from the media library, instead of one uploaded on the product (`video_path`). */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->foreignId('video_media_id')->nullable()->after('video_size')->constrained('media')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('video_media_id');
        });
    }
};
