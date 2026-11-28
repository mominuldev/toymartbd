<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

use App\Support\PhoneNumber;

/**
 * `POST /storefront/live-chat/leave-message` — the out-of-hours "Leave a message" form: the message,
 * and optionally a name and a mobile so staff can call or WhatsApp back (owner decision 2026-11-29;
 * the phone is optional). Phone per rule 30, stored E.164. Asked whatever `ask_identity` says: it is
 * the visitor's own choice to leave a number for a call back.
 */
final class LeaveLiveChatMessageRequest extends LiveChatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'client_message_id' => ['required', 'string', 'uuid'],
            'body' => ['required', 'string', 'min:2', 'max:'.SendLiveChatMessageRequest::MAX_BODY],
            'name' => ['sometimes', 'nullable', 'string', 'max:80'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:32', IdentifyLiveChatRequest::phoneRule()],
        ];
    }

    public function clientMessageId(): string
    {
        return strtolower($this->string('client_message_id')->toString());
    }

    public function body(): string
    {
        return trim($this->string('body')->toString());
    }

    public function visitorName(): ?string
    {
        $name = trim($this->string('name')->toString());

        return $name === '' ? null : $name;
    }

    public function phoneE164(): ?string
    {
        $phone = trim($this->string('phone')->toString());

        return $phone === '' ? null : PhoneNumber::parse($phone)->e164();
    }
}
