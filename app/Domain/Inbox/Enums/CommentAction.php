<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** What the free comment rules decided for one comment (F6) — the admin's "what we did" chip. */
enum CommentAction: string
{
    /** A saved reply's trigger matched: public line + one private reply. */
    case Answer = 'answer';
    /** Only praise or a blessing: a short public thank-you. */
    case Thanks = 'thanks';
    /** A phone number: hidden, the number kept; a private reply if a saved reply matched. */
    case HidePhone = 'hide_phone';
    case HideBlocked = 'hide_blocked';
    case DeleteBlocked = 'delete_blocked';
    /** A complaint or attack, hidden for the team (never answered automatically). */
    case HideComplaint = 'hide_complaint';
}
