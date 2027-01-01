<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use Illuminate\Database\Eloquent\Collection;

/**
 * Read side of a placement's draft: its ordered blocks, its version and editing lock, its snapshot
 * and whether it differs from live.
 */
final class LayoutDraft
{
    /**
     * Everything the builder shows. The version is read BEFORE the blocks: a save landing in
     * between then pairs newer blocks with an older version, which costs the reader a conflict,
     * never the other way round, which would let them overwrite that save unseen.
     *
     * @return array{placement: string, draft: CmsLayoutDraft, blocks: Collection<int, CmsBlock>, live: CmsLayoutVersion|null, has_unpublished_changes: bool, schedule: array<string, mixed>|null, schedule_failure: CmsLayoutSchedule|null}
     */
    public function state(LayoutKey $placement): array
    {
        $draft = CmsLayoutDraft::current($placement)->load(['editor', 'lockHolder']);
        $blocks = $this->blocks($placement);
        $live = CmsLayoutVersion::latestFor($placement)?->load('publisher');
        $snapshot = array_values($blocks->map(static fn (CmsBlock $block): array => $block->snapshot())->all());

        return [
            'placement' => $placement->value,
            'draft' => $draft,
            'blocks' => $blocks,
            'live' => $live,
            'has_unpublished_changes' => $live === null ? $snapshot !== [] : CmsLayoutVersion::hash($snapshot) !== $live->content_hash,
            'schedule' => LayoutSchedules::pending($placement),
            'schedule_failure' => LayoutSchedules::lastFailure($placement),
        ];
    }

    /** @return Collection<int, CmsBlock> */
    public function blocks(LayoutKey $placement): Collection
    {
        return CmsBlock::query()->inPlacement($placement)->get();
    }

    /** @return list<array<string, mixed>> */
    public function snapshot(LayoutKey $placement): array
    {
        return array_values($this->blocks($placement)->map(static fn (CmsBlock $block): array => $block->snapshot())->all());
    }

    public function hasUnpublishedChanges(LayoutKey $placement, ?CmsLayoutVersion $live = null): bool
    {
        $live ??= CmsLayoutVersion::latestFor($placement);
        $snapshot = $this->snapshot($placement);

        if ($live === null) {
            return $snapshot !== [];
        }

        return CmsLayoutVersion::hash($snapshot) !== $live->content_hash;
    }
}
