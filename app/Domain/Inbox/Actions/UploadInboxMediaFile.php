<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Catalog\Services\MediaUrls;
use App\Domain\Inbox\Enums\InboxMediaKind;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Support\ChatMedia;
use finfo;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Stores a voice note or video for saved replies (F1b) — uploaded, or recorded in the browser.
 *
 *  - The type is sniffed from the bytes (finfo), never the extension or the client's MIME, and must be
 *    one {@see ChatMedia} knows: audio M4A, MP3, AAC, Ogg, WebM, WAV or AMR; video MP4 only. ≤ 16 MB
 *    (`inbox.media.max_bytes`, WhatsApp's cap). Anything else is a 422 on `file`.
 *  - With `inbox.media.ffmpeg` set, a WebM, Ogg or WAV recording is converted to mono AAC in M4A — the one
 *    audio format WhatsApp, Instagram and Messenger all take. Unset (the default), it is kept as recorded
 *    and a channel that refuses the format simply cannot send it ({@see ChatMedia::accepts()}).
 *  - A photo (F1c, the composer's one-off attachment) — JPEG, PNG, WebP or GIF — is stored as a JPEG, at most
 *    `image_max_px`, with its metadata (location) removed: every channel takes that. More than
 *    `image_max_pixels` is refused before it is decoded.
 *  - The file goes to the public media disk as `inbox/media/{ulid}.{ext}`: Meta and WhatsApp fetch an
 *    attachment by URL. One insert, no transaction; disk writes never happen inside one (rule 4).
 */
final readonly class UploadInboxMediaFile
{
    public function handle(string $path, string $clientName, InboxMediaKind $kind, ?int $durationMs, bool $recorded, ?int $userId): InboxMediaFile
    {
        $max = (int) config('inbox.media.max_bytes', 16 * 1048576);
        $size = (int) @filesize($path);
        if ($size <= 0 || $size > $max) {
            throw ValidationException::withMessages(['file' => __('inbox.media.too_large', ['limit' => intdiv($max, 1048576)])]);
        }

        $sniffed = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        if ($kind === InboxMediaKind::Image) {
            return $this->storePhoto($path, is_string($sniffed) ? $sniffed : '', $clientName, $userId);
        }
        $mime = is_string($sniffed) ? ChatMedia::normalise($kind->value, $sniffed) : null;
        if ($mime === null) {
            throw ValidationException::withMessages(['file' => __($kind === InboxMediaKind::Audio ? 'inbox.media.wrong_audio' : 'inbox.media.wrong_video')]);
        }

        $converted = null;
        if ($kind === InboxMediaKind::Audio && in_array($mime, ['audio/webm', 'audio/ogg', 'audio/wav'], true)) {
            $converted = $this->toM4a($path);
            if ($converted !== null) {
                $path = $converted;
                $mime = 'audio/mp4';
                $size = (int) filesize($converted);
            }
        }

        $ext = ($kind === InboxMediaKind::Audio ? ChatMedia::AUDIO : ChatMedia::VIDEO)[$mime];
        $stored = 'inbox/media/'.Str::lower((string) Str::ulid()).'.'.$ext;
        $disk = Storage::disk(MediaUrls::disk());

        try {
            $stream = fopen($path, 'rb');
            $disk->put($stored, $stream === false ? '' : $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }
        } finally {
            if ($converted !== null) {
                @unlink($converted);
            }
        }

        try {
            return InboxMediaFile::query()->create([
                'kind' => $kind,
                'path' => $stored,
                'mime' => $mime,
                'filename' => self::displayName($clientName, $kind, $ext, $recorded),
                'size_bytes' => $size,
                'duration_ms' => $durationMs === null ? null : max(0, min($durationMs, (int) config('inbox.media.max_seconds', 300) * 1000)),
                'recorded' => $recorded,
                'uploaded_by' => $userId,
            ]);
        } catch (Throwable $e) {
            $disk->delete($stored);

            throw $e;
        }
    }

    private function storePhoto(string $path, string $sniffed, string $clientName, ?int $userId): InboxMediaFile
    {
        $size = in_array($sniffed, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) ? @getimagesize($path) : false;
        if ($size === false || (int) config('inbox.media.image_max_pixels', 40_000_000) < $size[0] * $size[1]) {
            throw ValidationException::withMessages(['file' => __('inbox.media.wrong_image')]);
        }

        try {
            $max = (int) config('inbox.media.image_max_px', 1600);
            $image = (new ImageManager(new GdDriver, autoOrientation: true, decodeAnimation: false, strip: true))->decodePath($path);
            $image->scaleDown($max, $max);
            $jpeg = $image->encode(new JpegEncoder(quality: (int) config('inbox.media.image_quality', 82), strip: true))->toString();
        } catch (Throwable) {
            throw ValidationException::withMessages(['file' => __('inbox.media.wrong_image')]);
        }

        $stored = 'inbox/media/'.Str::lower((string) Str::ulid()).'.jpg';
        $disk = Storage::disk(MediaUrls::disk());
        $disk->put($stored, $jpeg);

        try {
            return InboxMediaFile::query()->create([
                'kind' => InboxMediaKind::Image,
                'path' => $stored,
                'mime' => 'image/jpeg',
                'filename' => self::displayName($clientName, InboxMediaKind::Image, 'jpg', false),
                'size_bytes' => strlen($jpeg),
                'uploaded_by' => $userId,
            ]);
        } catch (Throwable $e) {
            $disk->delete($stored);

            throw $e;
        }
    }

    /** Mono AAC in M4A through ffmpeg; null when ffmpeg is not configured or the conversion failed. */
    private function toM4a(string $path): ?string
    {
        $ffmpeg = config('inbox.media.ffmpeg');
        if (! is_string($ffmpeg) || $ffmpeg === '' || ! is_executable($ffmpeg)) {
            return null;
        }
        $base = tempnam(sys_get_temp_dir(), 'inbox-audio-');
        if ($base === false) {
            return null;
        }
        @unlink($base);
        $out = $base.'.m4a';

        $result = Process::timeout(60)->run([$ffmpeg, '-nostdin', '-hide_banner', '-loglevel', 'error', '-y', '-i', $path, '-vn', '-ac', '1', '-c:a', 'aac', '-b:a', '64k', $out]);
        if (! $result->successful() || ! is_file($out) || (int) filesize($out) === 0) {
            Log::warning('inbox.media.convert_failed', ['exit' => $result->exitCode()]);
            @unlink($out);

            return null;
        }

        return $out;
    }

    /** The client's basename, ASCII-folded, with the stored extension; "voice-note-…" for a recording. */
    private static function displayName(string $clientName, InboxMediaKind $kind, string $ext, bool $recorded): string
    {
        if ($recorded) {
            return 'voice-note-'.now()->setTimezone('Asia/Dhaka')->format('Ymd-His').'.'.$ext;
        }
        $stem = (string) preg_replace('/[^A-Za-z0-9._-]+/', '-', Str::ascii(pathinfo($clientName, PATHINFO_FILENAME)));
        $stem = mb_substr(trim((string) preg_replace('/-{2,}/', '-', $stem), '-.'), 0, 120);

        return ($stem === '' ? $kind->value : $stem).'.'.$ext;
    }
}
