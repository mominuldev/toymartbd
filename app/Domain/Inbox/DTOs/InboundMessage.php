<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

use Illuminate\Support\Carbon;

/** A customer's message as a channel reported it, after signature verification. */
final readonly class InboundMessage
{
    public function __construct(
        public string $threadId,
        public string $providerMessageId,
        public ?string $body,
        public Carbon $sentAt,
        public ?string $contactName = null,
        /** E.164 when the channel gives a valid Bangladeshi mobile (rule 30), else null. */
        public ?string $phoneE164 = null,
        /** The provider's message type when it is not plain text (image, audio, …). */
        public ?string $unsupportedType = null,
        /** @var list<InboundMediaRef> F1c: the photos, videos, voice notes and files it carried (at most 10). */
        public array $media = [],
        /**
         * The words under a photo, video or document. Kept apart from `body` (stored in `meta.caption`) so no
         * automatic reply answers "this one, how much?" without seeing the photo: an attachment without a
         * body still goes to a person.
         */
        public ?string $caption = null,
    ) {}
}
