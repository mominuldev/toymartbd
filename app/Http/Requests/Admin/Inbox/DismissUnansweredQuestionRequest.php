<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\UnansweredQuestion;
use App\Http\Requests\ApiFormRequest;

/** `POST /inbox/unanswered-questions/{unansweredQuestion}/dismiss` — inbox.manage_saved_replies. No body. */
final class DismissUnansweredQuestionRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $question = $this->route('unansweredQuestion');

        return $question instanceof UnansweredQuestion && ($this->user()?->can('dismiss', $question) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
