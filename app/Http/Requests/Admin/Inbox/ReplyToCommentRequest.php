<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\InboxComment;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /inbox/comments/{comment}/reply` — "Reply publicly" under a Facebook comment (F6), inbox.reply.
 * Queued and sent after commit; the comment shows as answered once Facebook confirms.
 */
final class ReplyToCommentRequest extends ApiFormRequest
{
    public const int MAX_TEXT = 1000;

    public function authorize(): bool
    {
        $comment = $this->route('comment');

        return $comment instanceof InboxComment && ($this->user()?->can('act', $comment) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** The line that goes up under the comment, in public. */
            'text' => ['required', 'string', 'max:'.self::MAX_TEXT],
        ];
    }

    public function text(): string
    {
        return trim($this->string('text')->toString());
    }
}
