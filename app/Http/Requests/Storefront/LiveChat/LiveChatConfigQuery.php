<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

/** `GET /storefront/live-chat/config?locale=bn|en` — the widget's public settings. No session needed. */
final class LiveChatConfigQuery extends LiveChatRequest
{
    protected function allowedQuery(): array
    {
        return ['locale'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['locale' => ['required', 'string', 'in:bn,en']];
    }

    public function locale(): string
    {
        return $this->query('locale') === 'en' ? 'en' : 'bn';
    }
}
