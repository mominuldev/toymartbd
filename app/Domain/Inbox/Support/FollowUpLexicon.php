<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Support;

use App\Domain\Inbox\Enums\FollowUpTemperature;

/**
 * The words follow-ups are judged by (F8) — rules, no AI. English, Banglish and Bangla, normalised the
 * same way as a customer message ({@see ReplyText::words()}: NFC, lower case, Bangla digits, no
 * punctuation, repeated letters once).
 *
 *  - A single word matches a message word that starts with it, so Bangla suffixes still match
 *    ("ঠিকানা" ⊂ "ঠিকানাটা", "dam" ⊂ "damta"). A phrase matches consecutive words the same way.
 *  - "No" phrases match whole words only, so "nibo" never reads as "nibo na".
 *
 * Temperature: HOT = asked about a product AND about delivery, an address, a quantity or ordering;
 * WARM = asked about a product or its price; otherwise NONE. A product is also recognised from a
 * product card we sent in the visit or a catalogue name — {@see \App\Domain\Inbox\Services\FollowUpJudge}.
 *
 * NEEDS NATIVE-SPEAKER REVIEW, like the rest of the Bangla copy: extend the lists as real chats show
 * what customers write.
 */
final class FollowUpLexicon
{
    /** Asking about a product. */
    public const array PRODUCT = [
        'product', 'prodakt', 'item', 'toy', 'khelna', 'khelona', 'lego', 'doll', 'puzzle', 'gari', 'available', 'stock',
        'size', 'color', 'colour', 'model', 'ache ki', 'ase ki', 'ache naki', 'ase naki', 'ei ta', 'eta ki',
        'খেলনা', 'প্রোডাক্ট', 'পণ্য', 'গাড়ি', 'পুতুল', 'পাজল', 'সাইজ', 'কালার', 'রং', 'স্টক', 'আছে কি', 'আছে কিনা', 'এটা কি', 'এইটা',
    ];

    /** Delivery, an address, a quantity or the intent to order — together with a product, hot. */
    public const array INTENT = [
        'deliver', 'delivary', 'address', 'adress', 'thikana', 'location', 'koyta', 'koita', 'koiti', 'pcs', 'piece', 'pis',
        'nibo', 'nebo', 'nimu', 'kinbo', 'kinte', 'order', 'ordar', 'oder', 'pathan', 'pathaben', 'pathiye', 'pathabo', 'cod', 'cash on',
        'home delivery', 'nite chai', 'kinte chai',
        'ঠিকানা', 'ডেলিভারি', 'ডেলিভারী', 'কয়টা', 'কয়টি', 'পিস', 'নিব', 'নেব', 'নিতে চাই', 'কিনব', 'কিনতে', 'অর্ডার', 'পাঠান', 'পাঠাবেন', 'পাঠিয়ে', 'ক্যাশ অন',
    ];

    /** Asking the price — on its own, warm. */
    public const array PRICE = [
        'dam', 'daam', 'price', 'prise', 'koto', 'rate', 'cost', 'taka', 'tk',
        'দাম', 'কত', 'মূল্য', 'প্রাইস', 'টাকা',
    ];

    /** The customer said no: no reminder in this visit. Whole words only. */
    public const array SAID_NO = [
        'lagbe na', 'lagbena', 'lagbe nah', 'dorkar nai', 'dorkar nei', 'dorkar nay', 'no thanks', 'no thank you', 'nothanks',
        'not interested', 'na thak', 'thak', 'nibo na', 'nebo na', 'kinbo na',
        'লাগবে না', 'লাগবেনা', 'দরকার নেই', 'দরকার নাই', 'না থাক', 'থাক', 'নিব না', 'নেব না', 'কিনব না',
    ];

    /** @var array<string, list<list<string>>> */
    private static array $compiled = [];

    public static function asksProduct(string $text): bool
    {
        return self::matches('product', self::PRODUCT, ReplyText::words($text), true);
    }

    public static function asksIntent(string $text): bool
    {
        return self::matches('intent', self::INTENT, ReplyText::words($text), true);
    }

    public static function asksPrice(string $text): bool
    {
        return self::matches('price', self::PRICE, ReplyText::words($text), true);
    }

    public static function saysNo(string $text): bool
    {
        return self::matches('no', self::SAID_NO, ReplyText::words($text), false);
    }

    /** The temperature from the visit's signals. */
    public static function temperature(bool $product, bool $intent, bool $price): FollowUpTemperature
    {
        return match (true) {
            $product && $intent => FollowUpTemperature::Hot,
            $product || $price => FollowUpTemperature::Warm,
            default => FollowUpTemperature::None,
        };
    }

    /** The temperature of a text alone (no product card, no catalogue look-up). */
    public static function judge(string $text): FollowUpTemperature
    {
        return self::temperature(self::asksProduct($text), self::asksIntent($text), self::asksPrice($text));
    }

    /**
     * @param  list<string>  $lexicon
     * @param  list<string>  $words
     */
    private static function matches(string $name, array $lexicon, array $words, bool $prefix): bool
    {
        $phrases = self::$compiled[$name] ??= array_values(array_filter(array_map(ReplyText::words(...), $lexicon), static fn (array $p): bool => $p !== []));
        $count = count($words);
        foreach ($phrases as $phrase) {
            $length = count($phrase);
            for ($i = 0; $i + $length <= $count; $i++) {
                $hit = true;
                foreach ($phrase as $j => $needle) {
                    $word = $words[$i + $j];
                    if ($prefix ? ! str_starts_with($word, $needle) : $word !== $needle) {
                        $hit = false;

                        break;
                    }
                }
                if ($hit) {
                    return true;
                }
            }
        }

        return false;
    }
}
