<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin\Inbox;

use App\Domain\Inbox\Models\InboxInboundMedia;
use App\Http\Controllers\Api\V1\ApiController;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use SplTempFileObject;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The bytes of a file a customer sent (F1c), for staff only. The content is the customer's choice and is
 * served from the admin's own origin, so only raster photos, video and sound (by what the bytes are, never
 * what the customer or Meta called them) may open in the browser. Everything else — SVG, HTML, PDF — is a
 * download with a neutral type, always with `nosniff` and a sandbox policy.
 */
final class InboxInboundMediaController extends ApiController
{
    /** `GET /inbox/inbound-media/{inboundMedia}` — a customer's photo, video, voice note or file. inbox.view. */
    #[OpenApiResponse(403, 'Missing inbox.view (`forbidden`)')]
    #[OpenApiResponse(404, 'Not saved yet, could not be saved, or gone (`not-found`)')]
    public function show(InboxInboundMedia $inboundMedia): Response
    {
        $this->authorize('view', $inboundMedia);
        if (! $inboundMedia->isStored()) {
            throw new NotFoundHttpException('This file is not available.');
        }

        $inline = $inboundMedia->inline();
        $path = (string) $inboundMedia->path;
        $name = $inboundMedia->filename ?? 'file-'.$inboundMedia->id;
        $disposition = $inline ? HeaderUtils::DISPOSITION_INLINE : HeaderUtils::DISPOSITION_ATTACHMENT;
        $headers = [
            'Content-Type' => $inline ? (string) $inboundMedia->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; frame-ancestors 'none'; sandbox",
            'Cache-Control' => 'private, no-store',
        ];

        $disk = Storage::disk($inboundMedia->storageDisk());
        $headers['Content-Disposition'] = HeaderUtils::makeDisposition($disposition, $name);

        // A file response answers Range requests, which Safari needs to play video and sound at all.
        if ($disk instanceof LocalFilesystemAdapter) {
            return new BinaryFileResponse($disk->path($path), 200, $headers, public: false);
        }

        // Cloudflare R2: through a temporary copy (25 MB at most) that PHP removes by itself. Never a link
        // to the bucket: that would skip the permission check and these headers.
        return new BinaryFileResponse(self::temporaryCopy($disk, $path), 200, $headers, public: false);
    }

    private static function temporaryCopy(Filesystem $disk, string $path): SplTempFileObject
    {
        $stream = $disk->readStream($path);
        if (! is_resource($stream)) {
            throw new NotFoundHttpException('This file is not available.');
        }

        $copy = new SplTempFileObject;
        try {
            while (! feof($stream)) {
                $chunk = fread($stream, 65536);
                // An empty read that is not the end is a stalled connection: never loop on it.
                if ($chunk === false || ($chunk === '' && ! feof($stream))) {
                    throw new RuntimeException('Could not read the inbound media file.');
                }
                $copy->fwrite($chunk);
            }
        } finally {
            fclose($stream);
        }
        $copy->rewind();

        return $copy;
    }
}
