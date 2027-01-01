<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\Exceptions\DraftConflict;
use App\Domain\Content\Blocks\Exceptions\NothingToPublish;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\Services\LayoutDraft;
use App\Domain\Content\Blocks\Services\LayoutPublisher;
use App\Domain\Content\Blocks\Services\LayoutSchedules;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Freezes the draft now, to go live at `$publishAt`: edits made afterwards are not part of it.
 * Refused for the same reasons as publishing now. A schedule already waiting is replaced.
 */
final class ScheduleLayoutPublish
{
    public function __construct(private readonly LayoutDraft $draft, private readonly LayoutPublisher $publisher) {}

    /** @throws DraftConflict|NothingToPublish|ValidationException */
    public function handle(LayoutKey $placement, CarbonImmutable $publishAt, ?int $userId, ?string $note = null, ?int $lockVersion = null): CmsLayoutSchedule
    {
        return DB::transaction(function () use ($placement, $publishAt, $userId, $note, $lockVersion): CmsLayoutSchedule {
            CmsLayoutDraft::lockFor($placement)->assertVersion($lockVersion);
            $snapshot = $this->draft->snapshot($placement);
            $hash = CmsLayoutVersion::hash($snapshot);
            $this->publisher->assertPublishable(LayoutPublisher::lockLive($placement), $snapshot, $hash, true);

            LayoutSchedules::cancelPending($placement);

            return CmsLayoutSchedule::query()->create([
                'placement' => $placement,
                'pending_placement' => $placement->value,
                'blocks' => $snapshot,
                'block_count' => count($snapshot),
                'content_hash' => $hash,
                'publish_at' => $publishAt->utc(),
                'note' => $note,
                'created_by' => $userId,
            ]);
        });
    }
}
