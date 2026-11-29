<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\SavedReply;

/** Takes a saved reply out of the picker. Kept (with its shortcut) so it can be restored. */
final readonly class ArchiveSavedReply
{
    public function handle(SavedReply $reply, ?int $userId): SavedReply
    {
        if ($reply->archived_at === null) {
            $reply->fill(['archived_at' => now(), 'updated_by' => $userId])->save();
        }

        return $reply->load(['messages.product', 'messages.media', 'messages.mediaFile', 'triggers', 'updater']);
    }
}
