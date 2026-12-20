<?php

declare(strict_types=1);

use App\Domain\Catalog\Actions\RollUpRecommendationEvents;
use App\Domain\Reporting\Queries\Sales\RecommendationFunnel;
use App\Domain\Reporting\Support\DateRange;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * Data retention (audit A-4/D-18; owner decision 2026-12-21; DATABASE-DESIGN §14):
 * tracking events 90 days, recommendation events 180 days then daily counts, notification
 * logs 365 days, webhook bodies blanked after 30 days.
 */

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-21 06:00:00', 'UTC'));
});

function retentionTrackingEvent(string $createdUtc): void
{
    DB::table('tracking_events')->insert([
        'event_id' => (string) Str::uuid(), 'event_name' => 'view_item', 'source' => 'browser',
        'payload' => json_encode([]), 'occurred_at' => $createdUtc, 'created_at' => $createdUtc,
    ]);
}

function retentionRecommendationEvent(string $placement, string $event, string $occurredUtc, int $count = 1): void
{
    for ($i = 0; $i < $count; $i++) {
        DB::table('recommendation_events')->insert([
            'placement' => $placement, 'event' => $event, 'source_product_id' => 1, 'recommended_product_id' => 2,
            'session_id' => 'sess-'.$i, 'occurred_at' => $occurredUtc,
        ]);
    }
}

it('deletes tracking events older than 90 days and keeps the rest', function (): void {
    retentionTrackingEvent('2026-09-22 05:59:00'); // 90 days and a minute ago
    retentionTrackingEvent('2026-09-22 06:01:00');
    retentionTrackingEvent('2026-12-20 10:00:00');

    $this->artisan('toymart:data:retention')->expectsOutputToContain('Tracking events deleted: 1')->assertSuccessful();

    expect(DB::table('tracking_events')->count())->toBe(2);
});

it('rolls recommendation events past 180 days into Dhaka-day counts, and the funnel totals do not change', function (): void {
    // 18:10 UTC 31 May is 00:10 Dhaka 1 June: both fall on Dhaka 1 June.
    retentionRecommendationEvent('pdp_cross_sell', 'impression', '2026-05-31 18:10:00', 3);
    retentionRecommendationEvent('pdp_cross_sell', 'impression', '2026-06-01 10:00:00', 2);
    retentionRecommendationEvent('pdp_cross_sell', 'click', '2026-06-01 10:01:00');
    retentionRecommendationEvent('cart_cross_sell', 'impression', '2026-06-05 10:00:00', 4);
    // Recent: stays raw.
    retentionRecommendationEvent('pdp_cross_sell', 'impression', '2026-12-01 10:00:00', 6);

    $range = DateRange::custom('2026-05-01', '2026-12-20');
    $funnel = static function () use ($range): array {
        $r = app(RecommendationFunnel::class)->collect($range);
        ksort($r['placements']);

        return $r;
    };
    $before = $funnel();

    $result = app(RollUpRecommendationEvents::class)->handle();

    expect($result)->toBe(['days' => 2, 'events' => 10])
        ->and(DB::table('recommendation_events')->count())->toBe(6)
        ->and(DB::table('recommendation_event_days')->orderBy('day')->orderBy('placement')->orderBy('event')->get()->map(fn ($r) => [$r->day, $r->placement, $r->event, (int) $r->events_count])->all())
        ->toBe([
            ['2026-06-01', 'pdp_cross_sell', 'click', 1],
            ['2026-06-01', 'pdp_cross_sell', 'impression', 5],
            ['2026-06-05', 'cart_cross_sell', 'impression', 4],
        ])
        ->and($funnel())->toBe($before)
        ->and($before['since'])->toBe('2026-06-01');

    // A range covering only the rolled-up June days still counts them.
    expect(app(RecommendationFunnel::class)->collect(DateRange::custom('2026-06-01', '2026-06-01'))['placements'])
        ->toBe(['pdp_cross_sell' => ['impressions' => 5, 'clicks' => 1, 'add_to_cart' => 0]]);

    // Running again changes nothing.
    expect(app(RollUpRecommendationEvents::class)->handle())->toBe(['days' => 0, 'events' => 0]);
});

it('adds to an existing daily count instead of replacing it', function (): void {
    DB::table('recommendation_event_days')->insert(['day' => '2026-06-01', 'placement' => 'pdp_cross_sell', 'event' => 'impression', 'events_count' => 7]);
    retentionRecommendationEvent('pdp_cross_sell', 'impression', '2026-06-01 10:00:00', 2);

    app(RollUpRecommendationEvents::class)->handle();

    expect((int) DB::table('recommendation_event_days')->value('events_count'))->toBe(9);
});

it('deletes notification logs older than 365 days', function (): void {
    $row = fn (string $at): array => [
        'channel' => 'sms', 'template' => 'order.placed', 'category' => 'transactional', 'locale' => 'bn',
        'recipient' => '017****0000', 'status' => 'sent', 'created_at' => $at, 'updated_at' => $at,
    ];
    DB::table('notification_logs')->insert([$row('2025-12-20 06:00:00'), $row('2025-12-22 06:00:00')]);

    $this->artisan('toymart:data:retention')->expectsOutputToContain('Notification logs deleted: 1')->assertSuccessful();

    expect(DB::table('notification_logs')->count())->toBe(1);
});

it('blanks webhook bodies after 30 days but keeps the row that guards against a replay', function (): void {
    $row = fn (string $id, string $at): array => [
        'provider' => 'paystation', 'external_event_id' => $id, 'signature_valid' => true,
        'payload' => json_encode(['customer_name' => 'Rumana Akter', 'phone' => '01712345678']),
        'headers' => json_encode(['x-signature' => 'abc']), 'source' => 'webhook', 'created_at' => $at, 'updated_at' => $at,
    ];
    DB::table('webhook_receipts')->insert([$row('old', '2026-11-20 06:00:00'), $row('new', '2026-12-01 06:00:00')]);

    $this->artisan('toymart:data:retention')->expectsOutputToContain('Webhook receipts redacted: 1')->assertSuccessful();

    $old = DB::table('webhook_receipts')->where('external_event_id', 'old')->first();
    $new = DB::table('webhook_receipts')->where('external_event_id', 'new')->first();
    expect(json_decode((string) $old->payload, true))->toBe([])
        ->and($old->headers)->toBeNull()
        ->and($old->redacted_at)->not->toBeNull()
        ->and(json_decode((string) $new->payload, true))->toHaveKey('phone')
        ->and($new->redacted_at)->toBeNull();

    // Already redacted rows are not touched again.
    $this->artisan('toymart:data:retention')->expectsOutputToContain('Webhook receipts redacted: 0');
});

it('reports when a visitor range reaches past the shop-event retention', function (): void {
    $report = fn (string $from, string $to): array => app(App\Domain\Reporting\Queries\Visitors\VisitorAnalytics::class)
        ->report(DateRange::custom($from, $to))['tracking'];

    expect($report('2026-12-14', '2026-12-20'))->toMatchArray(['events_retention_days' => 90, 'events_complete' => true])
        ->and($report('2026-08-01', '2026-08-31')['events_complete'])->toBeFalse();
});

it('schedules retention and the framework prunes nightly, and Horizon snapshots', function (): void {
    $commands = collect(app(Schedule::class)->events())->map(fn ($e): string => (string) $e->command)->implode("\n");

    expect($commands)->toContain('toymart:data:retention')
        ->toContain('activitylog:clean --force')
        ->toContain('queue:prune-failed --hours=720')
        ->toContain('sanctum:prune-expired --hours=48')
        ->toContain('horizon:snapshot');
});

it('runs every long nightly command in the background so minute tasks never wait behind them', function (): void {
    $events = collect(app(Schedule::class)->events());
    foreach (['toymart:backup', 'toymart:inventory:reconcile', 'toymart:catalog:copurchases', 'toymart:search:reindex', 'toymart:data:retention', 'toymart:finance:rollup'] as $name) {
        $event = $events->first(fn ($e): bool => str_contains((string) $e->command, $name));
        expect($event)->not->toBeNull($name)->and($event->runInBackground)->toBeTrue($name);
    }
});
