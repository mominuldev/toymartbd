<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Inbox\Models\KnowledgeEntry;

/**
 * Picks the knowledge-base articles that fit the customer's recent messages: each active article
 * scores 3 per customer word in its title or keywords and 1 per word in its text (words of 3+
 * letters, not filler); the best {@see self::LIMIT} with a title/keyword hit or two text hits go to
 * the AI. No embeddings, no external call — the owner's own words, matched plainly, in Bangla,
 * Banglish or English. A Bangla word matches with its suffix ("ডেলিভারিতে" → ডেলিভারি).
 */
final class KnowledgeBase
{
    public const int LIMIT = 3;

    private const array STOP = [
        'the', 'and', 'for', 'you', 'your', 'have', 'has', 'what', 'how', 'can', 'any', 'there', 'this', 'that', 'with', 'from',
        'hello', 'thanks', 'thank', 'please', 'want', 'need', 'ache', 'ase', 'hobe', 'apnar', 'amar', 'ami', 'vai', 'bhai', 'apu', 'kivabe', 'kemon', 'koto', 'kothay',
        'আছে', 'হবে', 'আমার', 'আপনার', 'আমি', 'ভাই', 'আপু', 'কি', 'কী', 'কত', 'কিভাবে', 'কোথায়', 'একটা', 'এটা', 'চাই',
    ];

    /**
     * @param  list<string>  $customerTexts
     * @return list<array{title: string, text: string}>
     */
    public function for(array $customerTexts): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower(implode(' ', $customerTexts)), $m);
        $words = array_values(array_filter(array_unique($m[0]), static fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, self::STOP, true)));
        if ($words === []) {
            return [];
        }

        $scored = [];
        foreach (KnowledgeEntry::query()->where('is_active', true)->get(['id', 'title', 'keywords', 'body']) as $entry) {
            $head = self::tokens($entry->title.' '.$entry->keywords);
            $body = self::tokens($entry->body);
            $score = 0;
            $headHit = false;
            foreach ($words as $word) {
                if (self::hit($word, $head)) {
                    $score += 3;
                    $headHit = true;
                } elseif (self::hit($word, $body)) {
                    $score += 1;
                }
            }
            if ($headHit || $score >= 2) {
                $scored[] = [$score, $entry];
            }
        }
        usort($scored, static fn (array $a, array $b): int => $b[0] <=> $a[0]);

        return array_map(static fn (array $s): array => ['title' => $s[1]->title, 'text' => $s[1]->body], array_slice($scored, 0, self::LIMIT));
    }

    /** @return list<string> */
    private static function tokens(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), $m);

        return array_values(array_filter(array_unique($m[0]), static fn (string $w): bool => mb_strlen($w) >= 3));
    }

    /**
     * The customer's word is an article word, or starts with one (a Bangla suffix), or vice versa.
     *
     * @param  list<string>  $tokens
     */
    private static function hit(string $word, array $tokens): bool
    {
        foreach ($tokens as $token) {
            if ($word === $token || str_starts_with($word, $token) || (mb_strlen($word) >= 4 && str_starts_with($token, $word))) {
                return true;
            }
        }

        return false;
    }
}
