<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Queries;

use App\Domain\Inbox\Models\SavedReply;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * The saved replies a staff member may see — the team's and their own — for the Saved replies
 * screen (all of them, by name) and for the composer's `/` picker (a few, best match first).
 */
final readonly class SavedReplyList
{
    public const int PICKER = 8;

    /** @return Collection<int, SavedReply> */
    public function all(User $user, bool $archived, ?string $search): Collection
    {
        return $this->base($user, $archived, $search)
            ->with(['messages.product', 'messages.media', 'messages.mediaFile', 'triggers', 'updater'])
            ->orderBy('name')->orderBy('id')
            ->get();
    }

    /**
     * For the picker: a shortcut starting with the words first, then a name containing them, then a
     * text containing them; most used first within each. No words: the most used.
     *
     * @return list<SavedReply>
     */
    public function picker(User $user, ?string $search): array
    {
        $rows = $this->base($user, false, $search)
            ->with(['messages.product', 'messages.media', 'messages.mediaFile'])
            ->orderByDesc('use_count')->orderByDesc('last_used_at')->orderBy('name')
            ->limit(40)->get()->all();

        $q = mb_strtolower(ltrim(trim((string) $search), '/'));
        if ($q !== '') {
            $rank = static fn (SavedReply $r): int => str_starts_with($r->shortcut, $q) ? 0 : (str_contains(mb_strtolower($r->name), $q) ? 1 : 2);
            usort($rows, static fn (SavedReply $a, SavedReply $b): int => $rank($a) <=> $rank($b));
        }

        return array_slice($rows, 0, self::PICKER);
    }

    /** @return Builder<SavedReply> */
    private function base(User $user, bool $archived, ?string $search): Builder
    {
        $query = SavedReply::query()->visibleTo($user);
        $archived ? $query->whereNotNull('archived_at') : $query->whereNull('archived_at');

        $q = ltrim(trim((string) $search), '/');
        if ($q !== '') {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $query->where(static fn (Builder $w) => $w
                ->where('shortcut', 'like', addcslashes(mb_strtolower($q), '%_\\').'%')
                ->orWhere('name', 'like', $like)
                ->orWhereHas('messages', static fn (Builder $m) => $m->where('body', 'like', $like)));
        }

        return $query;
    }
}
