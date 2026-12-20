<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Retention for `recommendation_events` (audit A-4/D-18, owner decision 2026-12-21). Every
 * Dhaka day older than `retention.recommendation_events_days` (180) is counted per placement
 * and event into `recommendation_event_days`, and its raw rows deleted, in one transaction per
 * day: an event is always counted exactly once, raw or rolled up. The funnel report sums both
 * (RecommendationFunnel), so its history survives; attribution never depended on these rows
 * (rule 25d: order_items.recommendation_source).
 *
 * The only delete of `recommendation_events`, and a bulk one: the model refuses to delete a row.
 */
final readonly class RollUpRecommendationEvents
{
    /** @return array{days: int, events: int} Dhaka days rolled up, raw rows deleted */
    public function handle(?int $days = null): array
    {
        $days ??= (int) config('retention.recommendation_events_days', 180);
        [$cutoff] = DhakaDate::utcBounds(DhakaDate::todayDate()->subDays($days)->toDateString());

        $rolled = 0;
        $deleted = 0;
        while (true) {
            $oldest = DB::table('recommendation_events')->where('occurred_at', '<', $cutoff)->orderBy('occurred_at')->value('occurred_at');
            if (! is_string($oldest) || $oldest === '') {
                break;
            }

            $day = DhakaDate::dayOf(CarbonImmutable::parse($oldest, 'UTC'));
            [$start, $end] = DhakaDate::utcBounds($day);
            $deleted += DB::transaction(static function () use ($day, $start, $end): int {
                $counts = DB::table('recommendation_events')
                    ->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end)
                    ->groupBy('placement', 'event')
                    ->select(['placement', 'event'])->selectRaw('COUNT(*) as events_count')
                    ->get();

                foreach ($counts as $row) {
                    $key = ['day' => $day, 'placement' => (string) $row->placement, 'event' => (string) $row->event];
                    $existing = (int) DB::table('recommendation_event_days')->where($key)->lockForUpdate()->value('events_count');
                    DB::table('recommendation_event_days')->upsert(
                        [$key + ['events_count' => $existing + (int) $row->events_count]],
                        ['day', 'placement', 'event'],
                        ['events_count'],
                    );
                }

                return DB::table('recommendation_events')->where('occurred_at', '>=', $start)->where('occurred_at', '<', $end)->delete();
            });
            $rolled++;
        }

        return ['days' => $rolled, 'events' => $deleted];
    }
}
