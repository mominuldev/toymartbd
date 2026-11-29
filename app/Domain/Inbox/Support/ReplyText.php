<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use Normalizer;

/**
 * How a customer message is compared with a saved reply's trigger lines (F2, no AI). Pure functions,
 * the same for the stored line and the incoming message:
 *
 *  - Unicode NFC, zero-width joiners and emoji variation selectors removed (Bangla keyboards differ in ZWJ/ZWNJ);
 *  - lower case; Bangla digits → Western (rule 36);
 *  - everything but letters, marks and digits becomes a space (punctuation, `।`, emoji);
 *  - a letter repeated 3+ times counts once ("kotooo" = "koto", "???" disappears);
 *  - greeting and filler words at the start or end are dropped ("vai delivery charge koto?" =
 *    "delivery charge koto"), so a polite opener does not stop a match.
 *
 * The exact key joins the remaining words with no space: "delivery charge" = "deliverycharge".
 */
final class ReplyText
{
    /** A word rule matches only a message of at most this many words. */
    public const int MAX_RULE_WORDS = 8;

    /** Words that carry no question on their own (English, Banglish, Bangla). */
    public const array FILLER = [
        'hi', 'hii', 'hello', 'helo', 'hlw', 'hey', 'salam', 'assalamualaikum', 'asalamualaikum', 'assalamu', 'alaikum',
        'ok', 'okay', 'oky', 'k', 'ji', 'jii', 'vai', 'bhai', 'vaia', 'bhaiya', 'apu', 'apa', 'sir', 'madam', 'mam', 'plz', 'pls', 'please', 'dear',
        'হাই', 'হ্যালো', 'হেলো', 'আসসালামুআলাইকুম', 'আসসালামু', 'আলাইকুম', 'সালাম', 'ভাই', 'ভাইয়া', 'আপু', 'আপা', 'জি', 'জ্বি', 'স্যার', 'ম্যাডাম', 'প্লিজ', 'ওকে',
    ];

    private const array DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /** @return list<string> the message's words after normalisation, filler included */
    public static function words(string $text): array
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_C) ?: $text;
        // Zero-width characters, and emoji variation selectors (U+FE0E/FE0F inside "❤️"): they are marks,
        // so they would survive the letters-marks-digits filter and stop "দাম কত ❤️" matching "দাম কত".
        $text = (string) preg_replace('/[\x{200B}-\x{200D}\x{FEFF}\x{FE00}-\x{FE0F}\x{E0100}-\x{E01EF}]/u', '', $text);
        $text = strtr(mb_strtolower($text), self::DIGITS);
        $text = (string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', $text);
        $text = (string) preg_replace('/(\p{L})\1{2,}/u', '$1', $text);

        return array_values(array_filter(explode(' ', $text), static fn (string $w): bool => $w !== ''));
    }

    /** @return list<string> the words without greeting/filler at the start and the end */
    public static function core(string $text): array
    {
        $words = self::words($text);
        while ($words !== [] && in_array($words[0], self::FILLER, true)) {
            array_shift($words);
        }
        while ($words !== [] && in_array($words[count($words) - 1], self::FILLER, true)) {
            array_pop($words);
        }

        return $words;
    }

    /** The exact-match key: the core words joined with no space. "" = only filler, punctuation or emoji. */
    public static function key(string $text): string
    {
        return implode('', self::core($text));
    }

    /** Only a greeting, "ok", "?" or an emoji — nothing to answer on its own. */
    public static function isFiller(string $text): bool
    {
        return self::key($text) === '';
    }

    /**
     * A word rule as written ("delivery + charge", "ডেলিভারি + চার্জ"): its distinct words, sorted.
     * Null when it has no usable word (each needs 2+ characters).
     *
     * @return list<string>|null
     */
    public static function ruleWords(string $rule): ?array
    {
        $words = [];
        foreach (explode('+', $rule) as $part) {
            foreach (self::words($part) as $w) {
                if (mb_strlen($w) >= 2 && ! in_array($w, self::FILLER, true)) {
                    $words[$w] = true;
                }
            }
        }
        $words = array_keys($words);
        sort($words, SORT_STRING);

        return $words === [] ? null : array_map(strval(...), $words);
    }

    /**
     * Does a short message hold every word of a rule? A rule word matches a message word that
     * starts with it, so Bangla suffixes still match ("চার্জ" ⊂ "চার্জটা", "dam" ⊂ "damta").
     *
     * @param  list<string>  $rule
     */
    public static function matchesRule(array $rule, string $text): bool
    {
        $words = self::words($text);
        if ($words === [] || count($words) > self::MAX_RULE_WORDS) {
            return false;
        }
        foreach ($rule as $needle) {
            $found = false;
            foreach ($words as $word) {
                if (str_starts_with($word, $needle)) {
                    $found = true;

                    break;
                }
            }
            if (! $found) {
                return false;
            }
        }

        return true;
    }
}
