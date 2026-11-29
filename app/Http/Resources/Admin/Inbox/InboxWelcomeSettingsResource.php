<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Inbox › Saved replies › Welcome message (F3). The reply ids are stored as chosen; one that was
 * archived or made private since is still returned, and the welcome skips until another is chosen.
 * `can_update`: the viewer holds inbox.manage_saved_replies.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('InboxWelcomeSettings')]
final class InboxWelcomeSettingsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var bool */
            'enabled' => $r['enabled'],
            /** @var int|null */
            'new_reply_id' => $r['new_reply_id'],
            /** @var int|null Null: returning customers get the new-customer reply. */
            'returning_reply_id' => $r['returning_reply_id'],
            /** @var int */
            'quiet_hours' => $r['quiet_hours'],
            /** @var array{whatsapp: bool, messenger: bool, instagram: bool} */
            'channels' => $r['channels'],
            /** @var bool */
            'can_update' => $r['can_update'],
        ];
    }
}
