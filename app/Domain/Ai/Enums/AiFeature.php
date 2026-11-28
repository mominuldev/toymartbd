<?php

declare(strict_types=1);

namespace App\Domain\Ai\Enums;

/**
 * The four AI features (Figma "AI for growth" 536:82212). Every one only suggests — a person
 * approves each change, price and message — with ONE exception (owner decision 2026-11-28): the
 * Inbox auto-reply, when switched on, sends replies to customers by itself through the
 * `inbox_reply` route (docs/_design/09-inbox-ai-auto-reply.md, App\Domain\Ai\Inbox\AutoReply).
 */
enum AiFeature: string
{
    case Advisor = 'advisor';
    case ProductCopy = 'product_copy';
    case InboxReply = 'inbox_reply';
    case RestockNote = 'restock_note';

    /** Output ceiling per call — generous enough never to cut a draft mid-sentence. */
    public function maxTokens(): int
    {
        return match ($this) {
            self::Advisor => 8000,
            self::ProductCopy => 8000,
            self::InboxReply => 2000,
            self::RestockNote => 2000,
        };
    }
}
