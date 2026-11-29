<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Catalog\Services\MediaUrls;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxMediaFile;
use App\Domain\Inbox\Models\SavedReplyMessage;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Deletes uploaded photos, videos and voice notes nothing uses (F1c): replaced in the saved-reply editor, or
 * attached in the composer and never sent. A file is kept while ANY saved reply message uses it (archived
 * replies too) or ANY chat message names it (`meta.attachment.file_id` — queued, sent or failed: staff still
 * see it in the thread), and for `inbox.media.orphan_grace_hours` after it was uploaded or last sent.
 *
 * Each row is locked and checked again before it is deleted: saving a reply that uses it waits on the
 * foreign key, and {@see SendFileReply} touches the row first, so neither can lose its file. The stored file
 * goes after that commit — a remote disk is an HTTP call (rule 4).
 */
final readonly class PruneInboxMediaFiles
{
    public function handle(): int
    {
        $cutoff = now()->subHours(max(1, (int) config('inbox.media.orphan_grace_hours', 24)));
        $deleted = 0;

        InboxMediaFile::query()
            ->where('updated_at', '<', $cutoff)
            ->whereNotIn('id', SavedReplyMessage::query()->whereNotNull('inbox_media_file_id')->select('inbox_media_file_id'))
            ->chunkById(200, function ($files) use ($cutoff, &$deleted): void {
                $used = $this->usedByMessages(array_map(intval(...), $files->modelKeys()));
                foreach ($files as $file) {
                    if (isset($used[$file->id]) || ! $this->deleteRow($file->id, $cutoff)) {
                        continue;
                    }
                    Storage::disk(MediaUrls::disk())->delete($file->path);
                    $deleted++;
                }
            });

        return $deleted;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function usedByMessages(array $ids): array
    {
        $used = [];
        foreach (ConversationMessage::query()->whereIn('meta->attachment->file_id', $ids)->select(['id', 'meta'])->lazyById(500) as $message) {
            $attachment = $message->meta['attachment'] ?? null;
            if (is_array($attachment) && is_int($attachment['file_id'] ?? null)) {
                $used[$attachment['file_id']] = true;
            }
        }

        return $used;
    }

    private function deleteRow(int $id, Carbon $cutoff): bool
    {
        return DB::transaction(function () use ($id, $cutoff): bool {
            $file = InboxMediaFile::query()->lockForUpdate()->find($id);
            if ($file === null || $file->updated_at === null || ! $file->updated_at->isBefore($cutoff)
                || SavedReplyMessage::query()->where('inbox_media_file_id', $id)->exists()) {
                return false;
            }

            return (bool) $file->delete();
        });
    }
}
