<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Inbox;

use App\Domain\Inbox\Enums\AiMode;
use App\Domain\Inbox\Models\Conversation;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/** `POST /inbox/conversations/{conversation}/ai` — `{mode: auto|off}`; inbox.reply. */
final class SetConversationAiRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $conversation = $this->route('conversation');

        return $conversation instanceof Conversation && ($this->user()?->can('reply', $conversation) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** `off` stops the AI in this chat until switched back on. */
            'mode' => ['required', 'string', Rule::enum(AiMode::class)],
        ];
    }

    public function mode(): AiMode
    {
        return AiMode::from((string) $this->validated('mode'));
    }
}
