<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Catalog\Enums\ImageProcessingStatus;
use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Services\MediaUrls;
use App\Domain\Inbox\DTOs\OutboundAttachment;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\SavedReplyMessageKind;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Models\SavedReplyMessage;
use App\Domain\Inbox\Support\ChatMedia;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Photos, videos and voice notes in chat messages (F1b). A file message is an ordinary outbound `text`
 * message whose `meta.attachment` names the file — `{type: image, media_id}` (a library photo) or
 * `{type: image|audio|video, file_id}` (an uploaded file; a one-off composer photo is a JPEG `image` file, F1c) — and whose `body` is the text fallback ({@see ChatMedia::fallbackBody()}). Only ids are
 * stored: the URL is resolved when the message is shown or sent, so nothing stale sits in the queue.
 *
 *  - `forMessage()`: what a saved-reply message would send in a chat, and whether it can go there.
 *  - `describe()`: what the admin thread and the live-chat widget show.
 *  - `outbound()`: what the driver sends — for an image, a JPEG copy of the library master
 *    (`inbox/images/{media id}-{version}.jpg` on the public media disk, made once per Replace), since
 *    Instagram takes PNG/JPEG only and the library keeps WebP. Called from the queued send job, outside
 *    any transaction (rule 4).
 */
final class ChatAttachments
{
    /**
     * @return array{type: string, media_id: int|null, file_id: int|null, url: string|null, name: string, mime: string|null, duration_ms: int|null, available: bool}
     */
    public function forMessage(SavedReplyMessage $message, InboxChannel $channel): array
    {
        $type = $message->kind->value;
        if ($message->kind === SavedReplyMessageKind::Image) {
            $media = $message->media;
            $ready = $media instanceof Media && $media->isRaster() && $media->processing_status === ImageProcessingStatus::Ready;

            return [
                'type' => $type, 'media_id' => $message->media_id, 'file_id' => null,
                'url' => $ready ? $media->url(800) : null, 'name' => $media instanceof Media ? $media->filename : '',
                'mime' => $ready ? 'image/jpeg' : null, 'duration_ms' => null,
                'available' => $ready && ChatMedia::accepts($channel, 'image', 'image/jpeg'),
            ];
        }

        $file = $message->mediaFile;
        $ok = $file instanceof InboxMediaFile && $file->kind->value === $type;

        return [
            'type' => $type, 'media_id' => null, 'file_id' => $message->inbox_media_file_id,
            'url' => $ok ? $file->url() : null, 'name' => $ok ? $file->filename : '',
            'mime' => $ok ? $file->mime : null, 'duration_ms' => $ok ? $file->duration_ms : null,
            'available' => $ok && ChatMedia::accepts($channel, $type, $file->mime),
        ];
    }

    /**
     * The `meta.attachment` of a message that sends this file.
     *
     * @param  array{type: string, media_id: int|null, file_id: int|null}  $attachment
     * @return array{type: string, media_id?: int, file_id?: int}
     */
    public static function meta(array $attachment): array
    {
        return $attachment['type'] === 'image'
            ? ['type' => 'image', 'media_id' => (int) $attachment['media_id']]
            : ['type' => $attachment['type'], 'file_id' => (int) $attachment['file_id']];
    }

    /**
     * What a reader sees of a stored `meta.attachment`: type, a URL a browser can show or play, the
     * file's name and type. Null when the message has none or the file is gone.
     *
     * @return array{type: 'image'|'video'|'audio', url: string, name: string, mime: string, duration_ms: int|null}|null
     */
    public function describe(mixed $meta): ?array
    {
        [$type, $media, $file] = $this->load($meta);
        if ($media instanceof Media) {
            $url = $media->url(800);

            return $url === null ? null : ['type' => 'image', 'url' => $url, 'name' => $media->filename, 'mime' => 'image/webp', 'duration_ms' => null];
        }
        if ($file instanceof InboxMediaFile && ($type === 'image' || $type === 'video' || $type === 'audio')) {
            return ['type' => $type, 'url' => $file->url(), 'name' => $file->filename, 'mime' => $file->mime, 'duration_ms' => $file->duration_ms];
        }

        return null;
    }

    /** What the driver sends; null when the file is gone or the channel cannot take it (the send fails). */
    public function outbound(mixed $meta, InboxChannel $channel): ?OutboundAttachment
    {
        [$type, $media, $file] = $this->load($meta);
        if ($media instanceof Media) {
            $url = $this->jpegCopy($media);

            return $url === null ? null : new OutboundAttachment('image', $url, 'image/jpeg');
        }
        if (! $file instanceof InboxMediaFile || ($type !== 'image' && $type !== 'video' && $type !== 'audio') || ! ChatMedia::accepts($channel, $type, $file->mime) || ! $file->exists()) {
            return null;
        }

        return new OutboundAttachment($type, $file->url(), $file->mime);
    }

    /** @return array{0: string|null, 1: Media|null, 2: InboxMediaFile|null} */
    private function load(mixed $meta): array
    {
        if (! is_array($meta) || ! is_string($meta['type'] ?? null)) {
            return [null, null, null];
        }
        $type = $meta['type'];
        if ($type === 'image' && ! is_int($meta['file_id'] ?? null)) {
            $media = is_int($meta['media_id'] ?? null) ? Media::query()->find($meta['media_id']) : null;

            return [$type, $media instanceof Media && $media->isRaster() ? $media : null, null];
        }
        $file = is_int($meta['file_id'] ?? null) ? InboxMediaFile::query()->find($meta['file_id']) : null;
        $ok = $file instanceof InboxMediaFile && $file->kind->value === $type;

        return [$ok ? $type : null, null, $ok ? $file : null];
    }

    /** The public URL of the image's JPEG chat copy, made on first use; null when the master cannot be read. */
    private function jpegCopy(Media $media): ?string
    {
        if ($media->processing_status !== ImageProcessingStatus::Ready) {
            return null;
        }
        $path = 'inbox/images/'.$media->id.'-'.$media->version().'.jpg';
        $public = Storage::disk(MediaUrls::disk());
        if ($public->exists($path)) {
            return MediaUrls::url($path);
        }

        try {
            $master = Storage::disk(MediaUrls::originalsDisk())->get($media->originalPath());
            if (! is_string($master) || $master === '') {
                return null;
            }
            $max = (int) config('inbox.media.image_max_px', 1600);
            $image = (new ImageManager(new GdDriver, autoOrientation: true, decodeAnimation: false, strip: true))->decodeBinary($master);
            $image->scaleDown($max, $max);
            $public->put($path, $image->encode(new JpegEncoder(quality: (int) config('inbox.media.image_quality', 82), strip: true))->toString());
        } catch (Throwable $e) {
            Log::warning('inbox.media.jpeg_copy_failed', ['media_id' => $media->id, 'error' => $e::class]);

            return null;
        }

        return MediaUrls::url($path);
    }
}
