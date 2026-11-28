<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Inbox\Enums\HandoverReason;

/** What the AI decided for one customer message: a reply to send, or a handover to a person. */
final readonly class AutoReplyDecision
{
    private function __construct(
        public ?string $reply,
        public ?HandoverReason $handover,
        public int $confidence,
        public string $language,
        public string $model,
    ) {}

    public static function reply(string $text, int $confidence, string $language, string $model): self
    {
        return new self($text, null, $confidence, $language, $model);
    }

    public static function handover(HandoverReason $reason, int $confidence, string $language, string $model = ''): self
    {
        return new self(null, $reason, $confidence, $language, $model);
    }
}
