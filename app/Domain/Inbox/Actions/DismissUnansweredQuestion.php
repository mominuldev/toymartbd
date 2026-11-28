<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\UnansweredQuestion;
use Illuminate\Support\Facades\DB;

/**
 * Takes a question off the learning list (F4). It comes back by itself once customers ask it
 * {@see UnansweredQuestion::RETURN_AFTER} more times ({@see RecordUnansweredQuestions}).
 */
final readonly class DismissUnansweredQuestion
{
    public function handle(UnansweredQuestion $question): void
    {
        UnansweredQuestion::query()->whereKey($question->id)->update([
            'dismissed_at' => now(),
            'count_at_dismiss' => DB::raw(DB::connection()->getQueryGrammar()->wrap('count')),
        ]);
    }
}
