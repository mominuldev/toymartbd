<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyMessage;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Support\CustomerBurst;
use App\Domain\Inbox\Support\ReplyText;
use App\Models\User;

/**
 * The composer's "Suggested" chips (F4; free, no AI): up to {@see self::MAX} saved replies the
 * viewer may send (the team's and their own, not archived), ranked by how many of the customer's
 * words — their latest burst, since our last reply — appear in a reply's name, trigger lines and
 * text. Words are {@see ReplyText::words}, without filler and shorter than {@see self::MIN_WORD}
 * letters dropped; a word matches by prefix either way, so Bangla suffixes still meet
 * ("চার্জটা" ~ "চার্জ"). Ties go to the most used reply. Only replies sharing a word are offered.
 */
final readonly class SavedReplySuggestions
{
    public const int MAX = 3;

    public const int MIN_WORD = 3;

    /** @return list<SavedReply> */
    public function for(User $user, Conversation $conversation): array
    {
        $asked = [];
        foreach (CustomerBurst::texts($conversation) as $text) {
            foreach (self::wordsOf($text) as $w) {
                $asked[$w] = true;
            }
        }
        if ($asked === []) {
            return [];
        }
        $asked = array_keys($asked);

        $scored = [];
        foreach (SavedReply::query()->visibleTo($user)->whereNull('archived_at')->with(['messages.product', 'messages.media', 'messages.mediaFile', 'triggers'])->get() as $reply) {
            $own = self::replyWords($reply);
            $score = 0;
            foreach ($asked as $w) {
                foreach ($own as $r) {
                    if (str_starts_with($w, $r) || str_starts_with($r, $w)) {
                        $score++;

                        break;
                    }
                }
            }
            if ($score >= 1) {
                $scored[] = ['reply' => $reply, 'score' => $score];
            }
        }
        usort($scored, static fn (array $a, array $b): int => [$b['score'], $b['reply']->use_count, $a['reply']->id] <=> [$a['score'], $a['reply']->use_count, $b['reply']->id]);

        return array_map(static fn (array $s): SavedReply => $s['reply'], array_slice($scored, 0, self::MAX));
    }

    /** @return list<string> */
    private static function wordsOf(string $text): array
    {
        $text = (string) preg_replace('/\{[a-z_]+\}/', ' ', $text); // a blank's key is not a word of the reply
        $out = [];
        foreach (ReplyText::words($text) as $w) {
            if (mb_strlen($w) >= self::MIN_WORD && ! in_array($w, ReplyText::FILLER, true) && ! ctype_digit($w)) {
                $out[$w] = true;
            }
        }

        return array_map(strval(...), array_keys($out));
    }

    /** @return list<string> */
    private static function replyWords(SavedReply $reply): array
    {
        $parts = [$reply->name];
        foreach ($reply->triggers as $t) {
            /** @var SavedReplyTrigger $t */
            $parts[] = str_replace('+', ' ', $t->raw);
        }
        foreach ($reply->messages as $m) {
            /** @var SavedReplyMessage $m */
            $parts[] = (string) $m->body;
        }

        return self::wordsOf(implode(' ', $parts));
    }
}
