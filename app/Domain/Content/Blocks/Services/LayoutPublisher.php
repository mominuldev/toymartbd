<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Content\Blocks\Exceptions\NothingToPublish;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Domain\Content\Events\CmsLayoutPublished;
use Carbon\CarbonImmutable;

/**
 * The one place a snapshot becomes the live version, for "publish now" and for a scheduled
 * publish alike. Call it inside the Action's transaction with the placement's draft row locked
 * (CmsLayoutDraft::lockFor), and forget the HomeLayoutCache after the commit.
 *
 * `$hash` is the one taken when the snapshot was frozen: MySQL reorders the keys of stored JSON,
 * so hashing a snapshot read back from a schedule would not match the draft's.
 */
final class LayoutPublisher
{
    public function __construct(private readonly LayoutChecker $checker) {}

    /**
     * @param  list<array<string, mixed>>  $snapshot
     * @param  bool  $checked  refuse a new or changed section that breaks its schema (422)
     *
     * @throws NothingToPublish the snapshot is what shoppers already see
     */
    public function publish(LayoutKey $placement, array $snapshot, string $hash, ?int $userId, ?string $note, bool $checked): CmsLayoutVersion
    {
        $live = self::lockLive($placement);
        $this->assertPublishable($live, $snapshot, $hash, $checked);

        $version = CmsLayoutVersion::query()->create([
            'placement' => $placement,
            'version' => ($live->version ?? 0) + 1,
            'blocks' => $snapshot,
            'block_count' => count($snapshot),
            'content_hash' => $hash,
            'restored_from_version' => null,
            'note' => $note,
            'published_by' => $userId,
            'published_at' => CarbonImmutable::now('UTC'),
        ]);

        CmsBlockMedia::syncLive($placement); // Media Library "where used": the live version's images
        CmsLayoutPublished::dispatch($placement->value, $version->version);

        return $version;
    }

    /**
     * @param  list<array<string, mixed>>  $snapshot
     *
     * @throws NothingToPublish
     */
    public function assertPublishable(?CmsLayoutVersion $live, array $snapshot, string $hash, bool $checked): void
    {
        if (($live === null && $snapshot === []) || $live?->content_hash === $hash) {
            throw new NothingToPublish;
        }
        if ($checked) {
            $this->checker->assertPublishable($snapshot, $live?->blocks);
        }
    }

    public static function lockLive(LayoutKey $placement): ?CmsLayoutVersion
    {
        return CmsLayoutVersion::query()->ofPlacement($placement)->orderByDesc('version')->lockForUpdate()->first();
    }
}
