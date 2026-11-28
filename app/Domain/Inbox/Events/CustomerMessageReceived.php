<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;

/**
 * A customer's message was stored, or staff handed a thread back to the AI while the customer's
 * last message is unanswered. The AI auto-reply listens (Ai domain, rule 2: across domains
 * through events). Ids only; raised after commit.
 */
final readonly class CustomerMessageReceived implements ShouldDispatchAfterCommit
{
    public function __construct(public int $conversationId, public int $messageId) {}
}
