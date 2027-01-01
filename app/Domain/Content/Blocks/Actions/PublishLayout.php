<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\Exceptions\DraftConflict;
use App\Domain\Content\Blocks\Exceptions\NothingToPublish;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\Services\HomeLayoutCache;
use App\Domain\Content\Blocks\Services\LayoutDraft;
use App\Domain\Content\Blocks\Services\LayoutPublisher;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Publishes the draft: freezes it into the next immutable version, which becomes live, then
 * CmsLayoutPublished revalidates the storefront (after commit). A draft identical to the live
 * version is refused (NothingToPublish): history holds only real changes. A waiting scheduled
 * publish is cancelled (CmsLayoutVersion).
 *
 * The admin publishes with `$checked`: new or changed sections must satisfy their schema.
 * Seeders and the one-off page conversion publish what they wrote themselves, unchecked.
 */
final class PublishLayout
{
    public function __construct(
        private readonly HomeLayoutCache $cache,
        private readonly LayoutDraft $draft,
        private readonly LayoutPublisher $publisher,
    ) {}

    /**
     * @param  int|null  $lockVersion  the draft version the editor looked at; null = not checked
     *
     * @throws DraftConflict|NothingToPublish|ValidationException
     */
    public function handle(LayoutKey $placement, ?int $userId, ?string $note = null, ?int $lockVersion = null, bool $checked = false): CmsLayoutVersion
    {
        try {
            return DB::transaction(function () use ($placement, $userId, $note, $lockVersion, $checked): CmsLayoutVersion {
                CmsLayoutDraft::lockFor($placement)->assertVersion($lockVersion);
                $snapshot = $this->draft->snapshot($placement);

                return $this->publisher->publish($placement, $snapshot, CmsLayoutVersion::hash($snapshot), $userId, $note, $checked);
            });
        } finally {
            // Also when an after-commit job could not be queued: the version is live by then.
            $this->cache->forget($placement);
        }
    }
}
