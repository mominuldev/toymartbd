<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Integrations › Facebook Page › Instagram (F7): the Instagram account linked to the connected
 * Page. No credential of its own — it uses the Page's token, which is never returned. Always
 * `verified: false` until a real Instagram message has been seen end to end.
 *
 * @property array{state: 'connected'|'not_connected'|'needs_facebook', account_id: ?string, username: ?string, connected_at: ?string, enabled: bool, driver: string, webhook_url: string, webhook_ready: bool, send_ready: bool, verified: bool, last_check: array<string, mixed>|null} $resource
 */
#[SchemaName('InstagramChannel')]
final class InstagramChannelResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var 'connected'|'not_connected'|'needs_facebook' `needs_facebook`: no Page is connected yet. */
            'state' => $r['state'],
            /** @var string|null The Instagram professional account id (digits). */
            'account_id' => $r['account_id'],
            /** @var string|null Without the "@". */
            'username' => $r['username'],
            /** @var string|null ISO 8601: when the account was read from the Page. */
            'connected_at' => $r['connected_at'],
            /** @var bool "Also answer Instagram messages" — the send driver is `instagram`. */
            'enabled' => $r['enabled'],
            /** @var 'log'|'instagram' */
            'driver' => $r['driver'],
            /** @var string Meta's "Callback URL" for the Instagram webhook (the same app secret and verify token as Messenger). */
            'webhook_url' => $r['webhook_url'],
            /** @var bool The Meta app secret and verify token (Messenger's) are set. */
            'webhook_ready' => $r['webhook_ready'],
            /** @var bool The Page, its token and the Instagram account are all saved. */
            'send_ready' => $r['send_ready'],
            /** @var bool Always false today. */
            'verified' => $r['verified'],
            /**
             * The last "Test connection" (POST /settings/inbox-channels/instagram/test), or null.
             *
             * @var array{ok: bool, checked_at: string, display_name: string|null, display_number: string|null, quality_rating: string|null, error_code: string|null, error_message: string|null}|null
             */
            'last_check' => $r['last_check'],
        ];
    }
}
