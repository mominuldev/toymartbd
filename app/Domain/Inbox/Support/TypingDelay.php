<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use DateTimeInterface;

/**
 * How long an automatic reply waits behind the "typing…" indicator (owner decision 2026-11-28: never
 * instant). Grows with the text, within `inbox.auto_reply.typing_*`, plus a little jitter. Shared by
 * the AI auto-reply and free saved-reply answers.
 */
final class TypingDelay
{
    public static function seconds(string $text): int
    {
        $min = self::int('inbox.auto_reply.typing_min_seconds', 4);
        $max = max($min, self::int('inbox.auto_reply.typing_max_seconds', 15));
        $cps = max(1, self::int('inbox.auto_reply.typing_chars_per_second', 14));
        $seconds = $min + intdiv(mb_strlen($text), $cps) + random_int(0, 2);

        return min($max, $seconds);
    }

    /**
     * A typing pause for a reply to a customer message, cut so the reply still goes out within
     * `inbox.auto_reply.reply_within_seconds` of that message (Messenger's 30-second rule for
     * automated replies). `$queuedAt` is how far into the reply the pause starts — e.g. the second
     * message of a free answer starts after the first one's pause.
     */
    public static function within(int $seconds, DateTimeInterface $customerAt, int $queuedAt = 0): int
    {
        $budget = self::int('inbox.auto_reply.reply_within_seconds', 25);
        $elapsed = max(0, now()->getTimestamp() - $customerAt->getTimestamp());

        return max(0, min($seconds, $budget - $elapsed - $queuedAt));
    }

    private static function int(string $key, int $default): int
    {
        $value = config($key, $default);

        return is_int($value) ? $value : $default;
    }
}
