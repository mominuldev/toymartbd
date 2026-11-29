<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

use App\Domain\Inbox\Enums\InboxChannel;

/**
 * One message to send. `recipient` is the provider's thread id (wa_id / PSID) — never logged.
 *
 * `template` set: a WhatsApp template send (the body is only our rendered preview; the
 * provider renders its approved copy from the name, language and parameters). `tag` set: a
 * Messenger reply with that message tag (`HUMAN_AGENT`) instead of `messaging_type: RESPONSE`.
 * `messagingType` (Messenger / Instagram only): `UPDATE` for a proactive in-window message — a
 * follow-up (F8) or a broadcast (F9), per docs/_research/meta-messaging-policy-2026.md; null =
 * `RESPONSE`. Ignored when a tag is set. `attachment` set (F1b): send this photo, video or voice note
 * instead of the text; `body` is then only the text fallback (a driver with no file support sends it).
 */
final readonly class OutboundMessage
{
    public function __construct(
        public InboxChannel $channel,
        public int $messageId,
        public string $recipient,
        public string $body,
        public ?OutboundTemplate $template = null,
        public ?string $tag = null,
        public ?string $messagingType = null,
        public ?OutboundAttachment $attachment = null,
    ) {}
}
