<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Domain\Inbox\Services\TriggerLines;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * `POST /inbox/unanswered-questions/{unansweredQuestion}/add-to-reply` (F4) — the question's
 * latest wording becomes an exact line of a shared, unarchived saved reply. inbox.manage_saved_replies.
 * The editor's rules ({@see TriggerLines}): a line only of greetings, a line another reply already
 * answers (the error names its shortcut) or a reply with all its lines is a 422.
 */
final class AddUnansweredQuestionToReplyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $question = $this->route('unansweredQuestion');

        return $question instanceof UnansweredQuestion && ($this->user()?->can('update', $question) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** The shared saved reply to answer this question with. */
            'saved_reply_id' => ['required', 'integer', Rule::exists('saved_replies', 'id')],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $problem = TriggerLines::problem($this->reply(), $this->question()->sample);
            if ($problem !== null) {
                $validator->errors()->add('saved_reply_id', $problem);
            }
        }];
    }

    public function reply(): SavedReply
    {
        return SavedReply::query()->findOrFail($this->integer('saved_reply_id'));
    }

    public function question(): UnansweredQuestion
    {
        $question = $this->route('unansweredQuestion');
        assert($question instanceof UnansweredQuestion);

        return $question;
    }
}
