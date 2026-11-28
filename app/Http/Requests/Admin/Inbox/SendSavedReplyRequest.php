<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\SavedReply;
use App\Http\Requests\ApiFormRequest;
use App\Models\User;

/**
 * `POST /inbox/conversations/{conversation}/saved-replies/{savedReply}/send` — inbox.reply, and the
 * sender must be able to see the reply (the team's or their own). `text` is the composer's text —
 * the reply as the server filled it in, perhaps edited; when absent the filled-in text is sent.
 */
final class SendSavedReplyRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        $conversation = $this->route('conversation');
        $reply = $this->route('savedReply');

        return $user instanceof User && $conversation instanceof Conversation && $reply instanceof SavedReply
            && $user->can('reply', $conversation) && $user->can('send', $reply);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** The composer's text. Must not still hold an unfilled blank such as {order_number}. */
            'text' => ['nullable', 'string', 'max:4000'],
        ];
    }

    public function text(): ?string
    {
        $text = $this->input('text');

        return is_string($text) ? $text : null;
    }
}
