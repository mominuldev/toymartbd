<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\SavedReply;
use App\Http\Requests\ApiFormRequest;

/** `POST /inbox/saved-replies/match` — would this customer message get a free answer? inbox.view. Sends nothing. */
final class MatchSavedReplyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', SavedReply::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** A message as a customer would write it. */
            'text' => ['required', 'string', 'max:1000'],
        ];
    }
}
