<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Models\SavedReply;

/** Puts an archived saved reply back in the picker, shortcut and messages unchanged. */
final readonly class RestoreSavedReply
{
    public function handle(SavedReply $reply, ?int $userId): SavedReply
    {
        if ($reply->archived_at !== null) {
            $reply->fill(['archived_at' => null, 'updated_by' => $userId])->save();
        }

        return $reply->load(['messages.product', 'messages.media', 'messages.mediaFile', 'triggers', 'updater']);
    }
}
