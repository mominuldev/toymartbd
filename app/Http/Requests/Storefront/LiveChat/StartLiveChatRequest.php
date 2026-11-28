<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

/**
 * `POST /storefront/live-chat/session` — start a session, or resume the one `X-Chat-Session` names
 * (the header is optional here). `path` is the page the widget is on — anything from `?` on is
 * dropped, never stored. `referrer` is reduced to a source label (`google`, `facebook`, a host),
 * `utm_source` wins when present. The visitor's user agent (forwarded as `User-Agent`) becomes
 * only `mobile|tablet|desktop`.
 */
final class StartLiveChatRequest extends LiveChatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'locale' => ['required', 'string', 'in:bn,en'],
            /** The page path, e.g. "/products/baby-activity-gym-mat". */
            'path' => ['sometimes', 'nullable', 'string', 'max:2048'],
            /** `document.referrer`; only a source label is kept. */
            'referrer' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'utm_source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    public function token(): ?string
    {
        $token = $this->header(self::SESSION_HEADER);

        return is_string($token) && $token !== '' ? $token : null;
    }

    /** @return array{locale: string, path: ?string, referrer: ?string, utm_source: ?string, user_agent: ?string, own_hosts: list<string>} */
    public function context(): array
    {
        return LiveChatPresenceRequest::contextOf($this) + ['own_hosts' => $this->ownHosts()];
    }
}
