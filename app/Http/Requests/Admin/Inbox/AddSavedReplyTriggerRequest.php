<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Models\SavedReplyTrigger;
use App\Domain\Inbox\Services\TriggerLines;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Validator;

/**
 * `POST /inbox/saved-replies/{savedReply}/triggers` (F4) — adds one exact line to a shared reply:
 * the composer's "Answer … by itself next time?" banner. inbox.manage_saved_replies
 * (SavedReplyPolicy::update on a shared reply). The editor's rules ({@see TriggerLines}).
 */
final class AddSavedReplyTriggerRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $reply = $this->route('savedReply');

        return $reply instanceof SavedReply && ($this->user()?->can('update', $reply) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** The line as the customer wrote it. Spacing, punctuation, case and Bangla/English digits do not matter. */
            'text' => ['required', 'string', 'max:'.SavedReplyTrigger::MAX_LENGTH],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $reply = $this->route('savedReply');
            $problem = $reply instanceof SavedReply ? TriggerLines::problem($reply, $this->string('text')->toString()) : null;
            if ($problem !== null) {
                $validator->errors()->add('text', $problem);
            }
        }];
    }
}
