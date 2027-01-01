<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use finfo;
use Illuminate\Validation\ValidationException;

/**
 * Content checks for an uploaded video (a product's, or the media library's). The type is sniffed from the bytes, never the
 * name or the client's MIME type: MP4 or WebM, the two every browser plays. H.264 in a
 * QuickTime container (CapCut's .mp4, an iPhone's "most compatible" .mov) is the same to a browser
 * and is taken as MP4; HEVC is refused, because many browsers cannot play it. At most `media.video_max_bytes`. The file is stored as uploaded, not re-encoded.
 */
final class ProductVideoFiles
{
    /** Stored type → extension. */
    private const array TYPES = ['video/mp4' => 'mp4', 'application/mp4' => 'mp4', 'video/x-m4v' => 'mp4', 'video/webm' => 'webm'];

    /** A video by content — whichever type, so that an unsupported one is refused as a video. */
    public static function looksLikeVideo(string $path): bool
    {
        $mime = is_file($path) ? (new finfo(FILEINFO_MIME_TYPE))->file($path) : false;

        return is_string($mime) && (str_starts_with($mime, 'video/') || isset(self::TYPES[$mime]) || self::isH264($path));
    }

    /**
     * @return array{extension: string, size: int}
     *
     * @throws ValidationException on `file`
     */
    public function inspect(string $path): array
    {
        $size = (int) @filesize($path);
        $max = self::maxBytes();

        if ($size <= 0) {
            throw ValidationException::withMessages(['file' => __('catalog.video.empty')]);
        }
        if ($size > $max) {
            throw ValidationException::withMessages(['file' => __('catalog.video.too_large', ['limit' => intdiv($max, 1048576)])]);
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        $extension = is_string($mime) ? (self::TYPES[$mime] ?? null) : null;
        if ($extension === null && self::isH264($path)) {
            $extension = 'mp4';
        }
        if ($extension === null) {
            throw ValidationException::withMessages(['file' => __('catalog.video.wrong_type')]);
        }

        return ['extension' => $extension, 'size' => $size];
    }

    /**
     * An MP4-family file (starts with an `ftyp` box) whose `moov` box declares an H.264 track and no
     * HEVC one. The boxes are walked, so the video data itself is never read.
     */
    private static function isH264(string $path): bool
    {
        $file = is_file($path) ? fopen($path, 'rb') : false;
        if ($file === false) {
            return false;
        }

        try {
            for ($offset = 0, $box = 0; $box < 1000 && fseek($file, $offset) === 0; $box++) {
                $head = (string) fread($file, 16);
                if (strlen($head) < 8) {
                    return false;
                }
                $type = substr($head, 4, 4);
                $size = (int) hexdec(bin2hex(substr($head, 0, 4)));
                if ($size === 1) {
                    $size = (int) hexdec(bin2hex(substr($head, 8, 8)));
                }
                if (($box === 0 && $type !== 'ftyp') || $size < 8) {
                    return false;
                }
                if ($type === 'moov') {
                    fseek($file, $offset);
                    $moov = (string) fread($file, min($size, 8 * 1024 * 1024));

                    return preg_match('/avc[13]/', $moov) === 1 && preg_match('/hvc1|hev1|dvh1/', $moov) === 0;
                }
                $offset += $size;
            }

            return false;
        } finally {
            fclose($file);
        }
    }

    public static function maxBytes(): int
    {
        return (int) config('media.video_max_bytes', 50 * 1024 * 1024);
    }

    /** A safe display name: the client's basename, ASCII-folded, with the stored extension. */
    public static function displayName(string $clientName, string $extension): string
    {
        $safe = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', pathinfo($clientName, PATHINFO_FILENAME)), '-.');

        return mb_substr($safe === '' ? 'video' : $safe, 0, 180).'.'.$extension;
    }
}
