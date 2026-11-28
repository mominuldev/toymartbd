<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReply;

/** A customer message matched a saved reply's trigger: which reply, by an exact line or a word rule, and which one. */
final readonly class TriggerMatch
{
    public function __construct(
        public SavedReply $reply,
        public SavedReplyTriggerKind $kind,
        public string $trigger,
    ) {}
}
