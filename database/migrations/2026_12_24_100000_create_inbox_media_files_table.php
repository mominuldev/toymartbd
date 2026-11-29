<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Voice notes and videos for saved replies (F1b, docs/_design/10-inbox-free-replies.md §19). The media
 * library holds images and PDFs only (docs/api/media-library.md decision 4: no video, no audio), so an
 * audio or video file sits here, on the same public media disk (`inbox/media/{ulid}.{ext}`, an
 * unguessable name — Meta and WhatsApp fetch it by URL). Images stay in the media library (`media`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inbox_media_files', function (Blueprint $table): void {
            $table->id();
            $table->string('kind', 16)->comment('audio | video');
            $table->string('path', 191)->unique();
            $table->string('mime', 64);
            $table->string('filename', 191);
            $table->unsignedInteger('size_bytes');
            $table->unsignedInteger('duration_ms')->nullable();
            $table->boolean('recorded')->default(false)->comment('recorded in the browser');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inbox_media_files');
    }
};
