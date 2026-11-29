<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Domain\Inbox\Services\TriggerLines;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Teaches a shared saved reply one more exact line (F4): from the "Questions nobody answered for
 * free" list (the question is then dismissed) or from the composer's banner after staff answered
 * with the reply. The checks of {@see TriggerLines} run again under the reply's row lock, so two
 * staff teaching the same line to two replies cannot both pass; the unique index backs it.
 * The reply's `auto_send` is left as it is.
 */
final readonly class AddSavedReplyTrigger
{
    public function handle(SavedReply $reply, string $text, ?UnansweredQuestion $question, ?int $userId, string $field = 'text'): SavedReply
    {
        $raw = TriggerLines::raw($text);

        return DB::transaction(function () use ($reply, $raw, $question, $userId, $field): SavedReply {
            /** @var SavedReply $locked */
            $locked = SavedReply::query()->lockForUpdate()->findOrFail($reply->id);
            $problem = TriggerLines::problem($locked, $raw);
            if ($problem !== null) {
                throw ValidationException::withMessages([$field => $problem]);
            }
            if (! TriggerLines::has($locked, $raw)) {
                SavedReplyTrigger::query()->create([
                    'saved_reply_id' => $locked->id,
                    'kind' => SavedReplyTriggerKind::Exact,
                    'raw' => $raw,
                    'normalized' => TriggerLines::key($raw),
                ]);
                $locked->forceFill(['updated_by' => $userId])->touch();
            }
            if ($question instanceof UnansweredQuestion) {
                UnansweredQuestion::query()->whereKey($question->id)->update([
                    'dismissed_at' => now(),
                    'count_at_dismiss' => DB::raw(DB::connection()->getQueryGrammar()->wrap('count')),
                ]);
            }

            return $locked->load(['messages.product', 'messages.media', 'messages.mediaFile', 'triggers', 'updater']);
        });
    }
}
