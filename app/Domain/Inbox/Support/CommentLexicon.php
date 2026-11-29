<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Support\PhoneNumber;
use Normalizer;

/**
 * The free comment rules' word lists and detectors (F6). Pure functions, no AI, normalised with
 * {@see ReplyText} (lower case, Bangla digits → Western, punctuation and emoji dropped). A stem of 4+
 * characters matches a word that starts with it (Bangla suffixes); a shorter one only the whole word.
 *
 * NEEDS NATIVE-SPEAKER REVIEW and growth from real comments, like the follow-up lexicons.
 */
final class CommentLexicon
{
    /** Blessings: a comment of only these gets a blessing back. */
    public const array BLESSINGS = [
        'mashallah', 'mashaallah', 'masha', 'mashalla', 'subhanallah', 'alhamdulillah', 'amin', 'ameen', 'amen', 'inshallah', 'insha',
        'মাশাআল্লাহ', 'মাশাল্লাহ', 'মাশা', 'সুবহানাল্লাহ', 'আলহামদুলিল্লাহ', 'আমিন', 'আমীন', 'ইনশাআল্লাহ',
    ];

    /** Praise words. */
    public const array PRAISE = [
        'nice', 'wow', 'beautiful', 'cute', 'awesome', 'great', 'good', 'love', 'lovely', 'excellent', 'amazing', 'super', 'best', 'pretty', 'sundor', 'shundor', 'darun', 'osadharon', 'valo', 'bhalo',
        'সুন্দর', 'দারুণ', 'দারুন', 'অসাধারণ', 'ভালো', 'ভাল', 'চমৎকার', 'অসম্ভব', 'কিউট', 'নাইস', 'ওয়াও', 'বাহ', 'ভালোবাসা',
    ];

    /** Words allowed beside praise without making it a question ("khub sundor", "so cute"). */
    public const array SOFT = [
        'khub', 'onek', 'very', 'so', 'really', 'too', 'much', 'all', 'the', 'is', 'it', 'this', 'product', 'products', 'apnader', 'tomader', 'page', 'shop', 'hoyeche', 'hoise', 'ta', 'ti',
        'খুব', 'অনেক', 'এত', 'হয়েছে', 'হইছে', 'আপনাদের', 'জিনিস', 'টা', 'টি', 'পেজ', 'সব', 'ই', 'তো',
    ];

    /** Emoji that read as praise on their own. */
    public const string PRAISE_EMOJI = '/[\x{2764}\x{2665}\x{1F496}\x{1F495}\x{1F497}\x{1F49E}\x{1F493}\x{1F60D}\x{1F970}\x{1F618}\x{1F44D}\x{1F44C}\x{1F64F}\x{1F932}\x{1F4AF}\x{1F339}\x{1F338}\x{2728}\x{1F525}\x{1F60A}\x{263A}]/u';

    /** Attacks on the business and complaints — never answered automatically. */
    public const array COMPLAINTS = [
        'fake', 'fraud', 'froud', 'scam', 'cheat', 'cheater', 'chiter', 'chitar', 'batpar', 'baje', 'faltu', 'vuya', 'bhuya', 'voya', 'dhoka', 'thokbaj', 'worst', 'bad', 'poor',
        'refund', 'complain', 'complaint', 'nosto', 'vanga', 'bhanga', 'broken', 'damaged', 'chor',
        'চিটার', 'বাটপার', 'প্রতারক', 'প্রতারণা', 'ভুয়া', 'ভূয়া', 'ফালতু', 'বাজে', 'ধোকা', 'ধোঁকা', 'চোর', 'নষ্ট', 'ভাঙা', 'ভাঙ্গা', 'অভিযোগ', 'ঠকবাজ', 'ঠকিয়ে',
    ];

    /** The fixed thank-you lines, rotated (F6 rule b). */
    public const array THANKS = ['ধন্যবাদ ❤️', 'অনেক ধন্যবাদ 🥰', 'ভালোবাসা নেবেন ❤️'];

    public const array BLESSING_THANKS = ['আমিন 🤲', 'জাযাকাল্লাহু খাইরান 🤲', 'আলহামদুলিল্লাহ, ধন্যবাদ 🤲'];

    /**
     * Emoji presentation selectors, skin tones and joiners removed. {@see ReplyText} keeps marks (`\p{M}`)
     * for Bangla, and U+FE0F is a mark — so "Mashallah ❤️" would otherwise keep a stray "word".
     */
    public static function clean(string $text): string
    {
        return (string) preg_replace('/[\x{FE0E}\x{FE0F}\x{200D}\x{1F3FB}-\x{1F3FF}\x{20E3}]/u', '', $text);
    }

    /** Only blessings, praise and the words that go with them — or only praise emoji. */
    public static function isPraise(string $text): bool
    {
        $text = self::clean($text);
        $words = ReplyText::core($text);
        if ($words === []) {
            return preg_match(self::PRAISE_EMOJI, $text) === 1;
        }
        $praise = false;
        foreach ($words as $word) {
            if (self::hits($word, self::BLESSINGS) || self::hits($word, self::PRAISE)) {
                $praise = true;

                continue;
            }
            if (! self::hits($word, self::SOFT) && ! in_array($word, ReplyText::FILLER, true)) {
                return false;
            }
        }

        return $praise;
    }

    /** The comment holds a blessing ("Amin", "মাশাআল্লাহ"): it is thanked with a blessing. */
    public static function isBlessing(string $text): bool
    {
        foreach (ReplyText::words(self::clean($text)) as $word) {
            if (self::hits($word, self::BLESSINGS)) {
                return true;
            }
        }

        return false;
    }

    public static function isComplaint(string $text): bool
    {
        foreach (ReplyText::words(self::clean($text)) as $word) {
            if (self::hits($word, self::COMPLAINTS)) {
                return true;
            }
        }

        return false;
    }

    /** Nothing but a greeting, punctuation or emoji that is not praise. */
    public static function isJunk(string $text): bool
    {
        return ReplyText::isFiller(self::clean($text)) && preg_match(self::PRAISE_EMOJI, $text) !== 1;
    }

    /** @param  list<string>  $blocked */
    public static function blockedWord(string $text, array $blocked): bool
    {
        $haystack = mb_strtolower(Normalizer::normalize($text, Normalizer::FORM_C) ?: $text);
        foreach ($blocked as $word) {
            $needle = mb_strtolower(trim(Normalizer::normalize($word, Normalizer::FORM_C) ?: $word));
            if ($needle !== '' && mb_strpos($haystack, $needle) !== false) {
                return true;
            }
        }

        return false;
    }

    /**
     * The first valid Bangladeshi mobile number written in the text (rule 30: 013–019 only, Bangla
     * digits, spaces and dashes allowed), or null.
     */
    public static function phone(string $text): ?PhoneNumber
    {
        $text = strtr($text, ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9']);
        preg_match_all('/\+?\d[\d\s\-.()]{8,20}\d/u', $text, $runs);
        foreach ($runs[0] as $run) {
            $digits = (string) preg_replace('/[^\d+]/', '', $run);
            preg_match_all('/(?:\+?880|0)1[3-9]\d{8}/', $digits, $m);
            foreach ($m[0] as $candidate) {
                $number = PhoneNumber::tryParse($candidate);
                if ($number !== null) {
                    return $number;
                }
            }
        }

        return null;
    }

    /** @param  list<string>  $stems */
    private static function hits(string $word, array $stems): bool
    {
        foreach ($stems as $stem) {
            if ($word === $stem || (mb_strlen($stem) >= 4 && str_starts_with($word, $stem))) {
                return true;
            }
        }

        return false;
    }
}
