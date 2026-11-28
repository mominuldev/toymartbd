<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Models\UnansweredQuestion;
use Illuminate\Database\Eloquent\Collection;

/**
 * "Questions nobody answered for free" (F4): the top {@see self::LIMIT} questions not dismissed and
 * asked in the last 30 days, most asked first (or most recent). A question a reply now answers by
 * itself — its line was added in the editor since — is left out.
 */
final readonly class UnansweredQuestionList
{
    public const int LIMIT = 50;

    /**
     * @param  'count'|'recent'  $sort
     * @return Collection<int, UnansweredQuestion>
     */
    public function top(string $sort, ?string $search): Collection
    {
        $query = UnansweredQuestion::query()
            ->open()
            ->whereNotIn('normalized', SavedReplyTrigger::query()
                ->where('kind', SavedReplyTriggerKind::Exact->value)
                ->whereHas('savedReply', static fn ($q) => $q->autoAnswering())
                ->select('normalized'));

        $q = trim((string) $search);
        if ($q !== '') {
            $query->where('sample', 'like', '%'.addcslashes($q, '%_\\').'%');
        }

        $sort === 'recent'
            ? $query->orderByDesc('last_seen_at')->orderByDesc('count')
            : $query->orderByDesc('count')->orderByDesc('last_seen_at');

        return $query->orderByDesc('id')->limit(self::LIMIT)->get();
    }
}
