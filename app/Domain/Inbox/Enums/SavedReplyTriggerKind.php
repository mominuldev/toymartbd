<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Enums;

/** What makes a saved reply answer by itself (F2): an `exact` line, or a `words` rule for short messages. */
enum SavedReplyTriggerKind: string
{
    case Exact = 'exact';
    case Words = 'words';
}
