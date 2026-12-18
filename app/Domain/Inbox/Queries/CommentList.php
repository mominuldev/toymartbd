<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Enums\CommentKind;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Models\InboxComment;
use Illuminate\Database\Eloquent\Builder;

/**
 * Inbox › Comments tabs (F6), newest first:
 *  - `to_check`: nobody on the team has looked at it yet (no Done, reply, hide or delete by a person),
 *    whatever the free rules did; removed comments excluded;
 *  - `needs_you`: nothing answered it;
 *  - `complaints`: kind complaint, hidden or flagged;
 *  - `removed`: hidden or deleted;
 *  - `all`.
 */
final class CommentList
{
    public const array TABS = ['to_check', 'needs_you', 'complaints', 'removed', 'all'];

    /** @return Builder<InboxComment> */
    public function query(string $tab, ?string $platform = null): Builder
    {
        $query = InboxComment::query()->with(['post.product', 'savedReply:id,shortcut', 'replier:id,name', 'checker:id,name']);
        self::scope($query, $tab);
        self::platform($query, $platform);

        return $query->orderByDesc('id');
    }

    /** @return array<string, int> */
    public function counts(?string $platform = null): array
    {
        $out = [];
        foreach (self::TABS as $tab) {
            $query = InboxComment::query();
            self::scope($query, $tab);
            self::platform($query, $platform);
            $out[$tab] = $query->count();
        }

        return $out;
    }

    /** @param  Builder<InboxComment>  $query */
    private static function platform(Builder $query, ?string $platform): void
    {
        if ($platform !== null) {
            $query->whereHas('post', static fn (Builder $q) => $q->where('platform', $platform));
        }
    }

    /** @param  Builder<InboxComment>  $query */
    private static function scope(Builder $query, string $tab): void
    {
        match ($tab) {
            'to_check' => $query->whereNull('checked_at')->where('status', '!=', CommentStatus::Deleted->value),
            'needs_you' => $query->where('status', CommentStatus::NeedsYou->value),
            'complaints' => $query->where('kind', CommentKind::Complaint->value),
            'removed' => $query->whereIn('status', [CommentStatus::Hidden->value, CommentStatus::Deleted->value]),
            default => null,
        };
    }
}
