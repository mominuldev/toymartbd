<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

/**
 * A photo, video, voice note or file a customer sent, as the channel's webhook names it (F1c) — before we
 * have the bytes. `source` is the provider's own reference: a CDN URL (Messenger, Instagram) or a media id
 * (WhatsApp, fetched through Graph with the access token). It is copied to our disk by a queued job after
 * the message commits ({@see \App\Domain\Inbox\Jobs\StoreInboundMedia}).
 */
final readonly class InboundMediaRef
{
    /** What the thread can show. A sticker is an image; anything else a file link. */
    public const array TYPES = ['image', 'video', 'audio', 'file'];

    public function __construct(
        /** image|video|audio|file */
        public string $type,
        public string $source,
        public ?string $mime = null,
        public ?string $filename = null,
        /** WhatsApp: the customer recorded it with the voice-note button. */
        public bool $voice = false,
    ) {}
}
