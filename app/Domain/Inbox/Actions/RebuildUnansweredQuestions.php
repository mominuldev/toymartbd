<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Domain\Inbox\Services\SavedReplyMatcher;
use App\Domain\Inbox\Support\ReplyText;
use App\Domain\Inbox\Support\TeachableText;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the `inbox_unanswered_questions` projection (F4; `inbox:rebuild-unanswered`) from the
 * last {@see UnansweredQuestion::WINDOW_DAYS} days of inbound text: every teachable customer
 * message ({@see TeachableText}) that today's saved replies would not answer for free. Web-form
 * messages are left out, as free answers never go there.
 *
 * It cannot know which chats were paused or handed over at the time, so it counts every such
 * message — a little more than the live recording does. The only staff state, a dismissal, is
 * kept: a question dismissed before stays dismissed until it is asked {@see UnansweredQuestion::RETURN_AFTER}
 * more times.
 */
final readonly class RebuildUnansweredQuestions
{
    public function __construct(private SavedReplyMatcher $matcher) {}

    /** @return int the questions written */
    public function handle(): int
    {
        /** @var array<string, array{sample: string, count: int, first: string, last: string, conversation: int, message: int}> $rows */
        $rows = [];
        ConversationMessage::query()
            ->where('direction', MessageDirection::In->value)
            ->where('kind', MessageKind::Text->value)
            ->where('channel', '!=', InboxChannel::WebForm->value)
            ->whereNotNull('body')
            ->where('created_at', '>=', now()->subDays(UnansweredQuestion::WINDOW_DAYS))
            ->select(['id', 'conversation_id', 'body', 'created_at'])
            ->lazyById(500)
            ->each(function (ConversationMessage $m) use (&$rows): void {
                $body = (string) $m->body;
                if (ReplyText::isFiller($body)) {
                    return;
                }
                $key = TeachableText::key($body);
                if ($key === null || $this->matcher->match($body) !== null) {
                    return;
                }
                $at = ($m->created_at ?? now())->toDateTimeString();
                $first = $rows[$key]['first'] ?? $at;
                $rows[$key] = ['sample' => TeachableText::sample($body), 'count' => ($rows[$key]['count'] ?? 0) + 1, 'first' => $first, 'last' => $at, 'conversation' => $m->conversation_id, 'message' => $m->id];
            });

        return DB::transaction(function () use ($rows): int {
            $dismissed = UnansweredQuestion::query()->whereNotNull('dismissed_at')->pluck('dismissed_at', 'normalized');
            UnansweredQuestion::query()->delete();
            foreach (array_chunk($rows, 200, true) as $chunk) {
                $insert = [];
                foreach ($chunk as $key => $row) {
                    $key = (string) $key;
                    $wasDismissed = $dismissed->get($key);
                    $insert[] = [
                        'normalized' => $key,
                        'sample' => $row['sample'],
                        'count' => $row['count'],
                        'first_seen_at' => $row['first'],
                        'last_seen_at' => $row['last'],
                        'last_conversation_id' => $row['conversation'],
                        'last_message_id' => $row['message'],
                        'dismissed_at' => $wasDismissed,
                        'count_at_dismiss' => $wasDismissed === null ? null : $row['count'],
                    ];
                }
                UnansweredQuestion::query()->insert($insert);
            }

            return count($rows);
        });
    }
}
