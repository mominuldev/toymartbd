<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Domain\Inbox\Support\TeachableText;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Records the questions of a burst no saved reply could answer for free (F4) into the
 * `inbox_unanswered_questions` projection: one atomic upsert per question key — count + 1, the
 * latest wording, last seen — so two bursts at once cannot lose a count, and no transaction is
 * needed. Each customer message is counted once (`last_message_id`): a burst read again when the
 * customer adds a line does not count its earlier messages twice. A dismissed question comes back
 * once it has been asked {@see UnansweredQuestion::RETURN_AFTER} more times than when it was dismissed.
 *
 * Called by {@see AnswerWithSavedReply} after it decided not to answer, outside its transaction.
 * It never throws: the projection is rebuildable (`inbox:rebuild-unanswered`), the answer path is not.
 */
final readonly class RecordUnansweredQuestions
{
    /** @param  array<int, string>  $texts  message id => text, the burst's messages the matcher could not answer */
    public function handle(Conversation $conversation, array $texts): void
    {
        try {
            ksort($texts);
            $rows = [];
            foreach ($texts as $id => $text) {
                $key = TeachableText::key($text);
                if ($key !== null) {
                    $rows[$key] = ['id' => (int) $id, 'text' => $text]; // the latest wording of a key wins
                }
            }
            foreach ($rows as $key => $row) {
                $counted = UnansweredQuestion::query()->where('normalized', (string) $key)->value('last_message_id');
                if (is_numeric($counted) && (int) $counted >= $row['id']) {
                    continue;
                }
                $this->upsert((string) $key, TeachableText::sample($row['text']), $conversation->id, $row['id']);
            }
        } catch (Throwable $e) {
            // No message text in the log: it is a customer's words.
            Log::warning('inbox.unanswered.record_failed', ['conversation_id' => $conversation->id, 'error' => $e::class]);
        }
    }

    private function upsert(string $key, string $sample, int $conversationId, int $messageId): void
    {
        $grammar = DB::connection()->getQueryGrammar();
        $count = $grammar->wrap('count');
        $atDismiss = $grammar->wrap('count_at_dismiss');
        $dismissed = $grammar->wrap('dismissed_at');
        $now = now()->toDateTimeString();

        UnansweredQuestion::query()->upsert(
            [[
                'normalized' => $key,
                'sample' => $sample,
                'count' => 1,
                'first_seen_at' => $now,
                'last_seen_at' => $now,
                'last_conversation_id' => $conversationId,
                'last_message_id' => $messageId,
            ]],
            ['normalized'],
            [
                // Before `count` changes: MySQL applies the assignments in order, SQLite reads the old row.
                'dismissed_at' => DB::raw("CASE WHEN {$dismissed} IS NOT NULL AND {$count} + 1 >= COALESCE({$atDismiss}, 0) + ".UnansweredQuestion::RETURN_AFTER." THEN NULL ELSE {$dismissed} END"),
                'count' => DB::raw("{$count} + 1"),
                'sample',
                'last_seen_at',
                'last_conversation_id',
                'last_message_id',
            ],
        );
    }
}
