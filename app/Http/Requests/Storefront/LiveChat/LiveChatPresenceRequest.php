<?php

declare(strict_types=1);

namespace App\Http\Requests\Storefront\LiveChat;

use Illuminate\Http\Request;

/**
 * `POST /storefront/live-chat/presence` — the widget's heartbeat (every ~30 s, and on each page
 * change): which page the visitor is on. Same fields as starting a session; the path is stored
 * without its query string, the referrer only as a source label.
 */
final class LiveChatPresenceRequest extends LiveChatRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'locale' => ['sometimes', 'nullable', 'string', 'in:bn,en'],
            'path' => ['required', 'string', 'max:2048'],
            'referrer' => ['sometimes', 'nullable', 'string', 'max:2048'],
            'utm_source' => ['sometimes', 'nullable', 'string', 'max:100'],
        ];
    }

    /** @return array{locale: string, path: ?string, referrer: ?string, utm_source: ?string, user_agent: ?string, own_hosts: list<string>} */
    public function context(): array
    {
        return self::contextOf($this) + ['own_hosts' => $this->ownHosts()];
    }

    /** @return array{locale: string, path: ?string, referrer: ?string, utm_source: ?string, user_agent: ?string} */
    public static function contextOf(Request $request): array
    {
        $str = static fn (string $key): ?string => is_string($v = $request->input($key)) && trim($v) !== '' ? $v : null;
        $agent = $request->userAgent();

        return [
            'locale' => $request->input('locale') === 'en' ? 'en' : ($request->input('locale') === 'bn' ? 'bn' : ''),
            'path' => $str('path'),
            'referrer' => $str('referrer'),
            'utm_source' => $str('utm_source'),
            'user_agent' => is_string($agent) ? mb_substr($agent, 0, 512) : null,
        ];
    }
}
