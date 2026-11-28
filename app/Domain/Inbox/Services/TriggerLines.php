<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Support\ReplyText;
use App\Domain\Inbox\Support\TeachableText;

/**
 * Adding one exact line to a saved reply from the learning loop (F4) — the same rules as the
 * editor's (SaveSavedReplyRequest): only a shared, unarchived reply answers by itself; a line that
 * is only greetings or punctuation matches nothing; a line another reply already answers is
 * refused (one customer message, one reply); at most {@see SavedReplyTrigger::MAX_EXACT} lines.
 * A line this reply already has is fine — adding it again changes nothing.
 */
final class TriggerLines
{
    /** The comparison key of a line as it would be stored. */
    public static function key(string $raw): string
    {
        return mb_substr(ReplyText::key($raw), 0, SavedReplyTrigger::MAX_LENGTH);
    }

    /** The line as stored (`raw`). */
    public static function raw(string $text): string
    {
        return TeachableText::sample($text, SavedReplyTrigger::MAX_LENGTH);
    }

    /** Why this line cannot be added to this reply (translated), or null when it can. */
    public static function problem(SavedReply $reply, string $raw): ?string
    {
        if (! $reply->isShared()) {
            return __('inbox_learning.not_shared');
        }
        if ($reply->archived_at !== null) {
            return __('inbox_learning.archived');
        }
        $key = self::key($raw);
        if ($key === '') {
            return __('inbox.saved_replies.trigger_empty');
        }
        $taken = SavedReplyTrigger::query()
            ->where('kind', SavedReplyTriggerKind::Exact->value)
            ->where('normalized', $key)
            ->with('savedReply:id,shortcut')
            ->first();
        if ($taken instanceof SavedReplyTrigger) {
            return $taken->saved_reply_id === $reply->id
                ? null
                : __('inbox.saved_replies.trigger_taken', ['shortcut' => '/'.$taken->savedReply->shortcut]);
        }
        $lines = SavedReplyTrigger::query()->where('saved_reply_id', $reply->id)->where('kind', SavedReplyTriggerKind::Exact->value)->count();
        if ($lines >= SavedReplyTrigger::MAX_EXACT) {
            return __('inbox_learning.full', ['max' => SavedReplyTrigger::MAX_EXACT]);
        }

        return null;
    }

    /** Does this reply already answer this line exactly? */
    public static function has(SavedReply $reply, string $raw): bool
    {
        $key = self::key($raw);

        return $key !== '' && SavedReplyTrigger::query()
            ->where('saved_reply_id', $reply->id)
            ->where('kind', SavedReplyTriggerKind::Exact->value)
            ->where('normalized', $key)
            ->exists();
    }
}
