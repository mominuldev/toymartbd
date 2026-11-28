<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Models\UnansweredQuestion;

/**
 * Is a customer message a question worth teaching a saved reply (F4)? Pure: not only filler, at
 * most {@see UnansweredQuestion::MAX_WORDS} words, and its exact key fits a trigger line.
 */
final class TeachableText
{
    /** The message's exact key ({@see ReplyText::key}), or null when it is not teachable. */
    public static function key(string $text): ?string
    {
        $words = ReplyText::words($text);
        if ($words === [] || count($words) > UnansweredQuestion::MAX_WORDS) {
            return null;
        }
        $key = ReplyText::key($text);

        return $key === '' || mb_strlen($key) > SavedReplyTrigger::MAX_LENGTH ? null : $key;
    }

    /** The wording kept as the sample / the trigger line's `raw`. */
    public static function sample(string $text, int $max = UnansweredQuestion::MAX_SAMPLE): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, $max);
    }
}
