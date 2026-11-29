<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Contracts;

use App\Domain\Inbox\Exceptions\InboundMediaUnavailable;
use RuntimeException;

/**
 * A channel whose customers can send photos, videos, voice notes and files (F1c). Called only from the
 * queued {@see \App\Domain\Inbox\Jobs\StoreInboundMedia}, never inside a transaction (rule 4).
 */
interface FetchesInboundMedia
{
    /**
     * The file's bytes, at most `$maxBytes`.
     *
     * @param  string  $source  the provider's reference from the webhook: a CDN URL or a media id
     *
     * @throws InboundMediaUnavailable when it will never come (gone, too large, not configured)
     * @throws RuntimeException when it may come on a later try (transport error, 5xx, 429)
     */
    public function fetchMedia(string $source, int $maxBytes): string;
}
