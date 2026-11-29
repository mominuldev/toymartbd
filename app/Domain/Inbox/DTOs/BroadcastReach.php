<?php

declare(strict_types=1);

namespace App\Domain\Inbox\DTOs;

use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Models\Conversation;

/**
 * A broadcast audience resolved now (F9): the chats that would receive it and, for the chats the audience
 * matched but the rules always exclude, why.
 */
final readonly class BroadcastReach
{
    /**
     * @param  list<Conversation>  $eligible
     * @param  array<int, BroadcastSkipReason>  $excluded  conversation id → reason
     */
    public function __construct(
        public array $eligible,
        public array $excluded,
    ) {}

    public function count(): int
    {
        return count($this->eligible);
    }

    /** @return array<string, int> reason → chats, every reason present (0 when none) */
    public function excludedCounts(): array
    {
        $counts = array_fill_keys([BroadcastSkipReason::NotCustomer->value, BroadcastSkipReason::OptedOut->value, BroadcastSkipReason::AutomationOff->value, BroadcastSkipReason::RecentlyBroadcast->value], 0);
        foreach ($this->excluded as $reason) {
            $counts[$reason->value] = ($counts[$reason->value] ?? 0) + 1;
        }

        return $counts;
    }
}
