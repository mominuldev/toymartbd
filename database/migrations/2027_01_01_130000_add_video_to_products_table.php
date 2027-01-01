<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** One video on the product page: a link, or an uploaded file (which is shown instead of the link). */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->string('video_url', 2048)->nullable()->after('warranty_months');
            $table->string('video_path')->nullable()->after('video_url');
            $table->string('video_name')->nullable()->after('video_path');
            $table->unsignedInteger('video_size')->nullable()->after('video_name');
        });
    }

    public function down(): void
    {
        Schema::table('products', function (Blueprint $table): void {
            $table->dropColumn(['video_url', 'video_path', 'video_name', 'video_size']);
        });
    }
};
