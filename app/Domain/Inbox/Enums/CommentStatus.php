<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/**
 * Where a Facebook comment stands (F6):
 *  - `to_check`: just arrived, or what the free rules decided has not been confirmed by Facebook yet
 *    (with no Page connected it stays here — nothing was sent);
 *  - `answered`: a public reply is up (free rule, thank-you or staff);
 *  - `needs_you`: nothing answered it — a person should look;
 *  - `hidden`: hidden on Facebook (phone, blocked word, complaint, staff);
 *  - `deleted`: removed from Facebook, by us or by its author;
 *  - `done`: a teammate marked it handled.
 */
enum CommentStatus: string
{
    case ToCheck = 'to_check';
    case Answered = 'answered';
    case NeedsYou = 'needs_you';
    case Hidden = 'hidden';
    case Deleted = 'deleted';
    case Done = 'done';
}
