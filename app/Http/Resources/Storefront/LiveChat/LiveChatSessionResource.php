<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront\LiveChat;

use App\Domain\Inbox\Models\LiveChatSession;
use App\Http\Resources\ApiResource;
use App\Support\PhoneNumber;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A visitor's session as the widget sees it. `token` is present ONLY in the response that created
 * the session (201): the storefront server stores it in an httpOnly cookie and sends it back as
 * `X-Chat-Session`; it is never shown again (only its hash is stored). The phone comes back masked.
 *
 * @property LiveChatSession $resource
 */
#[SchemaName('LiveChatSession')]
final class LiveChatSessionResource extends ApiResource
{
    private ?string $token = null;

    private bool $online = true;

    public static function of(LiveChatSession $session, bool $online, ?string $token = null): self
    {
        $resource = new self($session);
        $resource->online = $online;
        $resource->token = $token;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $s = $this->resource;

        return [
            /** @var string */
            'id' => $s->public_id,
            /** @var string|null Only when the session was just created. */
            'token' => $this->token,
            /** @var string */
            'expires_at' => $s->expires_at->toIso8601String(),
            /** @var 'bn'|'en' */
            'locale' => $s->locale === 'en' ? 'en' : 'bn',
            /** @var bool More than one visit on this browser. */
            'returning' => $s->visit_count > 1,
            /** @var bool The visitor has written at least once (the thread exists). */
            'conversation_started' => $s->conversation_id !== null,
            /** @var array{name: string|null, phone_masked: string|null}|null */
            'identity' => $s->visitor_name === null && $s->visitor_phone === null ? null : [
                'name' => $s->visitor_name,
                'phone_masked' => $s->visitor_phone === null ? null : PhoneNumber::tryParse($s->visitor_phone)?->masked(),
            ],
            /** @var bool The team is in (office hours). */
            'online' => $this->online,
            /** @var bool The shop is typing a reply (staff or the AI's typing pause). */
            'shop_typing' => $s->shopTyping(),
        ];
    }
}
