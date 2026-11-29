<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

/**
 * A photo, video or voice note to send (F1b): `type` image | video | audio, a public `url` the
 * provider fetches, and its MIME type. Never logged with the URL (it is unguessable, not secret, but
 * it is the customer's message content).
 */
final readonly class OutboundAttachment
{
    public function __construct(
        public string $type,
        public string $url,
        public string $mime,
    ) {}
}
