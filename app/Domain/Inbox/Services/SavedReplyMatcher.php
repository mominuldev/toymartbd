<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\DTOs\TriggerMatch;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Support\ReplyText;
use Illuminate\Support\Collection;

/**
 * Finds the saved reply that answers a customer message for free (F2; no AI, no tokens): first an
 * exact line — one indexed lookup on the normalised key — then a word rule, which only a short
 * message can match ({@see ReplyText::MAX_RULE_WORDS}). Among word rules the one with the most
 * words wins, then the most used reply. Only shared, switched-on, unarchived replies answer.
 */
final class SavedReplyMatcher
{
    /** @var Collection<int, SavedReplyTrigger>|null word rules of the answering replies, loaded once */
    private ?Collection $rules = null;

    public function match(string $text): ?TriggerMatch
    {
        $key = ReplyText::key($text);
        if ($key === '') {
            return null;
        }

        $exact = SavedReplyTrigger::query()
            ->where('kind', SavedReplyTriggerKind::Exact->value)
            ->where('normalized', mb_substr($key, 0, SavedReplyTrigger::MAX_LENGTH))
            ->whereHas('savedReply', static fn ($q) => $q->autoAnswering())
            ->with('savedReply.messages.product')
            ->first();
        if ($exact instanceof SavedReplyTrigger) {
            return new TriggerMatch($exact->savedReply, SavedReplyTriggerKind::Exact, $exact->raw);
        }

        $best = null;
        foreach ($this->rules() as $rule) {
            $words = $rule->ruleWords();
            if (! ReplyText::matchesRule($words, $text)) {
                continue;
            }
            if ($best === null
                || count($words) > count($best->ruleWords())
                || (count($words) === count($best->ruleWords()) && $rule->savedReply->use_count > $best->savedReply->use_count)) {
                $best = $rule;
            }
        }

        return $best === null ? null : new TriggerMatch($best->savedReply, SavedReplyTriggerKind::Words, $best->raw);
    }

    /**
     * A burst of customer messages ("hi" · "delivery charge koto?"): every message must be answered
     * by a reply or be filler; one that is not means the whole burst goes to the AI or a person, so
     * a customer is never half-answered. Returns the distinct replies in order, or null.
     *
     * @param  list<string>  $texts
     * @return list<TriggerMatch>|null
     */
    public function matchBurst(array $texts): ?array
    {
        $matches = [];
        foreach ($texts as $text) {
            if (ReplyText::isFiller($text)) {
                continue;
            }
            $match = $this->match($text);
            if ($match === null) {
                return null;
            }
            $matches[$match->reply->id] ??= $match;
        }

        return $matches === [] ? null : array_values($matches);
    }

    /** @return Collection<int, SavedReplyTrigger> */
    private function rules(): Collection
    {
        return $this->rules ??= SavedReplyTrigger::query()
            ->where('kind', SavedReplyTriggerKind::Words->value)
            ->whereHas('savedReply', static fn ($q) => $q->autoAnswering())
            ->with('savedReply.messages.product')
            ->orderBy('id')
            ->get();
    }
}
