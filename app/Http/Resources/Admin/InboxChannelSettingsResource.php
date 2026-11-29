<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Admin → Integrations → Messaging, inbox channels: WhatsApp Cloud API and Messenger, plus the
 * Instagram account reached through the Messenger Page (F7, additive).
 *
 * @property array{whatsapp: array<string, mixed>, messenger: array<string, mixed>, instagram: array{state: 'connected'|'not_connected'|'needs_facebook', account_id: ?string, username: ?string, connected_at: ?string, enabled: bool, driver: string, webhook_url: string, webhook_ready: bool, send_ready: bool, verified: bool, last_check: array<string, mixed>|null}} $resource
 */
#[SchemaName('InboxChannelSettings')]
final class InboxChannelSettingsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'whatsapp' => new InboxChannelCredentialsResource($this->resource['whatsapp']),
            'messenger' => new InboxChannelCredentialsResource($this->resource['messenger']),
            'instagram' => new InstagramChannelResource($this->resource['instagram']),
        ];
    }
}
