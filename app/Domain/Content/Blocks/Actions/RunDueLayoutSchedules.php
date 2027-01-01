<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\Enums\LayoutScheduleStatus;
use App\Domain\Content\Blocks\Exceptions\NothingToPublish;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\Services\HomeLayoutCache;
use App\Domain\Content\Blocks\Services\LayoutComparer;
use App\Domain\Content\Blocks\Services\LayoutPublisher;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Publishes every scheduled snapshot whose time has come, each in its own transaction, as the
 * layout's next version. The draft is not touched. Each schedule ends here, whatever happens:
 * published, already live (no new version), or failed with a reason the builder shows. A failed
 * one is never retried; the editor schedules again.
 *
 * Safe to run twice at once: the draft row serialises the runs (the same lock, taken first, as
 * every other writer) and the second run finds the schedule no longer pending.
 */
final class RunDueLayoutSchedules
{
    public function __construct(private readonly LayoutPublisher $publisher, private readonly HomeLayoutCache $cache) {}

    /** @return array{published: int, failed: int} */
    public function handle(): array
    {
        $due = CmsLayoutSchedule::query()
            ->where('status', LayoutScheduleStatus::Pending->value)
            ->where('publish_at', '<=', CarbonImmutable::now('UTC'))
            ->orderBy('publish_at')->orderBy('id')
            ->get(['id', 'placement']);

        $result = ['published' => 0, 'failed' => 0];
        foreach ($due as $schedule) {
            try {
                // Attempts cover a deadlock only; any other failure is final.
                if (DB::transaction(fn (): bool => $this->run($schedule), 3)) {
                    $result['published']++;
                }
            } catch (Throwable $e) {
                $result[$this->settle($schedule, $e)]++;
            }
            rescue(fn () => $this->cache->forget($schedule->placement)); // always, and never the next one's problem
        }

        return $result;
    }

    /**
     * What an exception meant. Thrown after the commit (a storefront job that could not be queued),
     * the version is live and the schedule done. One thrown while recording the failure is
     * reported, so that the other due schedules still run.
     *
     * @return 'published'|'failed'
     */
    private function settle(CmsLayoutSchedule $due, Throwable $e): string
    {
        try {
            if ($due->fresh()?->status === LayoutScheduleStatus::Published) {
                report($e);

                return 'published';
            }
            $this->fail($due, $e);
        } catch (Throwable $inner) {
            report($inner);
        }

        return 'failed';
    }

    private function run(CmsLayoutSchedule $due): bool
    {
        CmsLayoutDraft::lockFor($due->placement);
        $schedule = self::lockPending($due->id);
        if ($schedule === null) {
            return false; // cancelled, replaced or already run since it was listed
        }

        // Finished first: creating the version cancels whatever is still pending.
        $schedule->finish(LayoutScheduleStatus::Published);

        try {
            $version = $this->publisher->publish($schedule->placement, $schedule->blocks, $schedule->content_hash, $schedule->created_by, $schedule->note, true)->version;
        } catch (NothingToPublish) {
            $version = CmsLayoutVersion::latestFor($schedule->placement)?->version;
        }
        $schedule->update(['published_version' => $version]);

        return true;
    }

    private function fail(CmsLayoutSchedule $due, Throwable $e): void
    {
        if ($e instanceof ValidationException) {
            Log::error('Scheduled CMS publish failed', ['schedule_id' => $due->id, 'placement' => $due->placement->value, 'fields' => array_keys($e->errors())]);
        } else {
            report($e);
        }

        DB::transaction(static function () use ($due, $e): void {
            CmsLayoutDraft::lockFor($due->placement);
            $schedule = self::lockPending($due->id);
            $schedule?->finish(LayoutScheduleStatus::Failed, null, Str::limit(self::reason($schedule, $e), 900));
        });
    }

    /** What the editor reads: each failing section by name, or a plain sentence for a fault of ours. */
    private static function reason(CmsLayoutSchedule $schedule, Throwable $e): string
    {
        if (! $e instanceof ValidationException) {
            return (string) __('cms_layout.schedule.failed_unexpected');
        }

        $out = [];
        foreach ($e->errors() as $field => $messages) {
            $block = LayoutComparer::ref($schedule->blocks[(int) (explode('.', (string) $field)[1] ?? 0)] ?? []);
            $section = $block['label'] ?? str_replace('_', ' ', $block['type']);
            foreach ($messages as $message) {
                $out[] = $section.': '.$message;
            }
        }

        return implode(' ', array_unique($out));
    }

    private static function lockPending(int $id): ?CmsLayoutSchedule
    {
        return CmsLayoutSchedule::query()->whereKey($id)->where('status', LayoutScheduleStatus::Pending->value)->lockForUpdate()->first();
    }
}
