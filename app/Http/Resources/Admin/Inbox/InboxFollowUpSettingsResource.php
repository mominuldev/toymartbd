<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Inbox › Follow-ups settings (F8). Reply ids are stored as chosen; one archived or made private since is
 * still returned, and that reminder is skipped (`reply_not_ready`) until another is chosen.
 * `can_update`: the viewer holds inbox.manage_saved_replies.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('InboxFollowUpSettings')]
final class InboxFollowUpSettingsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var bool */
            'enabled' => $r['enabled'],
            /** @var array{enabled: bool, first_reply_id: int|null, second_reply_id: int|null} Reminders at 3 h and 20 h. */
            'hot' => $r['hot'],
            /** @var array{enabled: bool, reply_id: int|null} One reminder at 20 h. */
            'warm' => $r['warm'],
            /** @var array{whatsapp: bool, messenger: bool, instagram: bool} */
            'channels' => $r['channels'],
            /** @var bool */
            'can_update' => $r['can_update'],
        ];
    }
}
