<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * A visit's follow-up plan (F8):
 *  - `watching`: the customer wrote; judged 3 hours after their last message;
 *  - `planned`: a reminder is due at `next_due_at` (after the first of two, still `planned`);
 *  - `sent`: the last reminder went;
 *  - `replied`: the customer wrote after a reminder — the plan ends;
 *  - `skipped`: not sent, with a {@see FollowUpSkipReason};
 *  - `cancelled`: nothing to remind about (judged `none`) or the visit ended unjudged.
 */
enum FollowUpStatus: string
{
    case Watching = 'watching';
    case Planned = 'planned';
    case Sent = 'sent';
    case Replied = 'replied';
    case Skipped = 'skipped';
    case Cancelled = 'cancelled';

    /** No further reminder in this visit. */
    public function isFinal(): bool
    {
        return in_array($this, [self::Sent, self::Replied, self::Skipped], true);
    }
}
