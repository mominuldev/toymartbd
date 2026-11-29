<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\DTOs\TriggerMatch;
use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Support\ReplyText;
use Illuminate\Support\Collection;

/**
 * F6: which saved reply answers a Facebook comment for free — the F2 rules exactly
 * ({@see SavedReplyMatcher}: an exact line by its normalised key, then a word rule on a short comment,
 * most words then most used winning), over the replies with "Answer comments with this" on instead of
 * "Answer automatically". The two switches are independent: a reply may answer chats, comments or both.
 */
final class CommentReplyMatcher
{
    /** @var Collection<int, SavedReplyTrigger>|null */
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
            ->whereHas('savedReply', static fn ($q) => $q->commentAnswering())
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

    /** @return Collection<int, SavedReplyTrigger> */
    private function rules(): Collection
    {
        return $this->rules ??= SavedReplyTrigger::query()
            ->where('kind', SavedReplyTriggerKind::Words->value)
            ->whereHas('savedReply', static fn ($q) => $q->commentAnswering())
            ->with('savedReply.messages.product')
            ->orderBy('id')
            ->get();
    }
}
