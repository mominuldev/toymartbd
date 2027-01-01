<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Content\Blocks\Enums\LayoutScheduleStatus;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;

/** Scheduled publishes of a layout: what is waiting, what failed last, and cancelling. */
final class LayoutSchedules
{
    /** @return array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null}|null */
    public static function pending(LayoutKey $placement): ?array
    {
        $schedule = CmsLayoutSchedule::query()->pendingFor($placement)->with('creator')->first();

        return $schedule === null ? null : self::present($schedule);
    }

    /** @return array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null} */
    public static function present(CmsLayoutSchedule $schedule): array
    {
        $creator = $schedule->creator;

        return [
            'id' => $schedule->id,
            'publish_at' => $schedule->publish_at->utc()->format('Y-m-d\TH:i:s\Z'),
            'note' => $schedule->note,
            'created_by' => $creator === null ? null : ['id' => $creator->id, 'name' => $creator->name],
        ];
    }

    /**
     * The layout's newest schedule, when that one failed and nothing was published since: a later
     * schedule or version makes the failure old news.
     */
    public static function lastFailure(LayoutKey $placement): ?CmsLayoutSchedule
    {
        $last = CmsLayoutSchedule::query()->where('placement', $placement->value)->orderByDesc('id')->first();
        if ($last?->status !== LayoutScheduleStatus::Failed) {
            return null;
        }
        $live = CmsLayoutVersion::latestFor($placement);

        return $live !== null && $last->completed_at !== null && $live->published_at->greaterThan($last->completed_at) ? null : $last;
    }

    /** Call inside the caller's transaction. Returns whether one was waiting. */
    public static function cancelPending(LayoutKey $placement): bool
    {
        $schedule = CmsLayoutSchedule::query()->pendingFor($placement)->lockForUpdate()->first();
        $schedule?->finish(LayoutScheduleStatus::Cancelled);

        return $schedule !== null;
    }
}
