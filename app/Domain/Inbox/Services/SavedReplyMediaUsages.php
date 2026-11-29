<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Catalog\Media\Contracts\MediaUsageProvider;
use App\Domain\Catalog\Media\DTOs\MediaUsage;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Photos in saved replies (F1b, `saved_reply_messages.media_id`) as media-library usages: the library
 * shows where the image is used and refuses to delete it while a reply still sends it. Private replies are
 * listed too (by name only) — the library must not delete a file one of them sends.
 */
final class SavedReplyMediaUsages implements MediaUsageProvider
{
    public function referencing(): Builder
    {
        return DB::table('saved_reply_messages')->select(DB::raw(1))->whereColumn('saved_reply_messages.media_id', 'media.id');
    }

    public function subjectMatching(string $like): Builder
    {
        return DB::table('saved_reply_messages')
            ->join('saved_replies', 'saved_replies.id', '=', 'saved_reply_messages.saved_reply_id')
            ->select(DB::raw(1))
            ->whereColumn('saved_reply_messages.media_id', 'media.id')
            ->where(static function (Builder $q) use ($like): void {
                $q->where('saved_replies.name', 'like', $like)->orWhere('saved_replies.shortcut', 'like', $like);
            });
    }

    public function usagesFor(array $mediaIds): array
    {
        $rows = DB::table('saved_reply_messages')
            ->join('saved_replies', 'saved_replies.id', '=', 'saved_reply_messages.saved_reply_id')
            ->whereIn('saved_reply_messages.media_id', $mediaIds)
            ->orderBy('saved_replies.name')
            ->orderBy('saved_reply_messages.position')
            ->get(['saved_replies.id', 'saved_replies.name', 'saved_replies.shortcut', 'saved_reply_messages.media_id', 'saved_reply_messages.position']);

        $out = [];
        foreach ($rows as $row) {
            $out[(int) $row->media_id][] = new MediaUsage(
                type: 'saved_reply',
                subjectType: 'saved_reply',
                subjectId: (int) $row->id,
                title: (string) $row->name.' (/'.(string) $row->shortcut.')',
                titleBn: null,
                adminPath: '/admin/inbox/saved-replies',
                position: (int) $row->position + 1,
            );
        }

        return $out;
    }
}
