<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function (): void {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Nightly encrypted backup to the off-host disk (SYSTEM-ARCHITECTURE.md scheduled tasks,
// P3-CI-03, docs/ops/backup-and-restore.md). 02:00 Dhaka — the quietest hour, and after
// the 01:00 financial rollup. One server only, never two overlapping runs.
Schedule::command('toymart:backup')
    ->dailyAt('02:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(120)
    ->onOneServer()
    ->runInBackground();

// Nightly stock reconciliation (DATABASE-DESIGN §7, P5-INV): ledger vs levels, alert and
// mail on drift, never auto-correct. 03:30 Dhaka — after the backup, before the day starts.
Schedule::command('toymart:inventory:reconcile')
    ->dailyAt('03:30')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

// Co-purchase projection (P10, PRD X-04 "Frequently bought together"): product_copurchases rebuilt
// from the last 180 days of non-cancelled orders. 03:35 Dhaka, off-peak, after the reconcile starts
// (audit A-8: long nightly commands run in the background and are staggered, so the every-minute
// tasks in the same scheduler run never wait behind them).
Schedule::command('toymart:catalog:copurchases')
    ->dailyAt('03:35')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// Data retention (audit A-4/D-18; owner decision 2026-12-21; config/retention.php): shop events
// 90 days, recommendation events 180 days (then daily counts), message logs 365 days, webhook
// bodies blanked after 30 days. Chunked deletes; 03:15 Dhaka, after the backup.
Schedule::command('toymart:data:retention')
    ->dailyAt('03:15')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

// Framework housekeeping the audit found unscheduled (A-4/D-18): the activity log keeps
// activitylog.clean_after_days (365); failed jobs 30 days; expired API tokens 2 days after expiry.
Schedule::command('activitylog:clean --force')
    ->dailyAt('03:20')
    ->timezone('Asia/Dhaka')
    ->onOneServer()
    ->runInBackground();
Schedule::command('queue:prune-failed --hours=720')
    ->dailyAt('03:25')
    ->timezone('Asia/Dhaka')
    ->onOneServer();
Schedule::command('sanctum:prune-expired --hours=48')
    ->dailyAt('03:25')
    ->timezone('Asia/Dhaka')
    ->onOneServer();

// Horizon's metrics page stays empty without snapshots (audit A-4).
Schedule::command('horizon:snapshot')->everyFiveMinutes()->onOneServer();

// Listing projection (audit A-2): product_listing_stats checked against variants and stock, and
// any row that differs rebuilt (logged). Normally nothing differs; this catches a bulk SQL write.
Schedule::command('toymart:catalog:listing-stats --repair')
    ->dailyAt('03:45')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// Daily low-stock digest to managers (SYSTEM-ARCHITECTURE §6: 09:00 Asia/Dhaka), reporting
// the previous Dhaka day's alerts and everything still open.
Schedule::command('toymart:inventory:digest')
    ->dailyAt((string) config('inventory.alerts.digest_time', '09:00'))
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(30)
    ->onOneServer();

// Finance (P5, DATABASE-DESIGN §3.7, §7). Recurring expenses on the 1st at 00:30 Dhaka;
// the daily rollup at 01:00 Dhaka (yesterday + today); the §7.2 invariant at 01:30, which
// exits non-zero on drift and never corrects it.
Schedule::command('toymart:finance:recurring-expenses')
    ->monthlyOn(1, '00:30')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::command('toymart:finance:rollup')
    ->dailyAt('01:00')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

Schedule::command('toymart:finance:verify')
    ->dailyAt('01:30')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// Online payments (P4-PAY-04): unpaid online orders past their window are re-queried, then
// expired — stock released, order cancelled. Every five minutes.
Schedule::command('toymart:payments:expire')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

// Gateway refunds still `processing` (SSLCommerz settles in days) are re-queried through the
// driver's refund-status capability and settled like a synchronous answer. Hourly, queued
// on `critical`, least recently checked first.
Schedule::command('toymart:payments:refunds')
    ->hourly()
    ->withoutOverlapping(30)
    ->onOneServer();

// Courier location mirror (P6, DATABASE-DESIGN §3.6): Pathao's city/zone/area tree, nightly
// at 04:00 Dhaka, queued on `courier`. Only once Pathao credentials exist. Maps nothing —
// mapping is a human decision (rule 32).
Schedule::command('toymart:couriers:sync-locations pathao --queue')
    ->dailyAt('04:00')
    ->timezone('Asia/Dhaka')
    ->when(static fn (): bool => App\Domain\Fulfilment\Drivers\Pathao\PathaoCredentials::resolve() !== null)
    ->onOneServer()
    ->runInBackground();

// Courier status reconciliation (P6): every in-flight shipment with no update for an hour is
// re-queried — webhooks get lost. Terminal shipments are never polled; work goes to `courier`.
Schedule::command('toymart:couriers:poll')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();

// Courier COD payments (P10): paid statements from the couriers whose API reports them
// (Steadfast, Carrybee) become settlements to review. Books nothing: a person reconciles.
Schedule::command('toymart:couriers:import-payments')
    ->everySixHours(20)
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

// Scheduled content (P7) — ONE sweep: a homepage CMS block's start/end (content:home), a
// banner's start/end (content:banners) or a page's publish time (content:page:{slug} +
// page:{slug}) that just passed purges the storefront cache tags. Every minute.
Schedule::command('toymart:content:revalidate-scheduled')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

// Scheduled publishes of the homepage and static pages (P10, docs/api/cms-blocks-publishing.md):
// each due snapshot goes live as a new version, once; a failure is recorded, never retried.
Schedule::command('toymart:content:publish-due')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

// Home video reel lengths (P10): queue a lookup for any reel link without one and retry the failed
// and "no YouTube key" ones. Daily at 04:15 Dhaka, off-peak and clear of the 04:30 reindex; the lookups run on `index`.
Schedule::command('toymart:content:video-lengths')
    ->dailyAt('04:15')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// XML sitemaps (P7 SEO, docs/api/seo.md §5): rebuilt nightly at 03:00 Dhaka on `index`, then the
// storefront's cached copies are purged. The admin can also rebuild on demand.
Schedule::job(new App\Domain\Seo\Jobs\GenerateSitemaps)
    ->dailyAt('03:00')
    ->timezone('Asia/Dhaka')
    ->onOneServer();

// P7 marketing. Promotion start/end → storefront revalidation (ISR at the boundary), every
// minute. Abandoned-cart reminders every 10 minutes (quiet hours and consent in the Action).
Schedule::command('toymart:promotions:boundaries')
    ->everyMinute()
    ->withoutOverlapping(5)
    ->onOneServer();

Schedule::command('toymart:carts:recover')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

// P8 notification automation. Review requests hourly (delay after delivery, consent and the
// Dhaka quiet hours are in the Action); birthday reminders hourly too (from 10:00 Dhaka, outside
// quiet hours, `lead_days` before each child's birthday, once per child per year — P8 batch 3).
Schedule::command('toymart:automations:review-requests')
    ->hourlyAt(5)
    ->withoutOverlapping(30)
    ->onOneServer();

Schedule::command('toymart:automations:birthdays')
    ->hourlyAt(10)
    ->withoutOverlapping(30)
    ->onOneServer();

// Retargeting campaigns (B · 52, docs/api/retargeting.md): only campaigns staff SCHEDULED; each
// customer re-checked for consent, opt-out and the store-wide frequency cap; never in quiet hours.
Schedule::command('toymart:retargeting:run')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

// Inbox (P10): verified webhook bodies are kept 90 days for replay/debugging, then pruned
// (App\Domain\Inbox\Models\InboxWebhookReceipt::prunable).
Schedule::command('model:prune', ['--model' => [App\Domain\Inbox\Models\InboxWebhookReceipt::class]])
    ->dailyAt('03:50')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// SMS short links (docs/api/short-links.md): an expired link stops redirecting at once and its
// row is deleted here (App\Domain\Notification\Models\ShortLink::prunable).
Schedule::command('model:prune', ['--model' => [App\Domain\Notification\Models\ShortLink::class]])
    ->dailyAt('03:55')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// P7 server-side tracking: retention of checkout IP / user agent / click ids
// (docs/api/tracking.md §3.3) — blanked after tracking.context_retention_days (90).
Schedule::command('toymart:tracking:prune-contexts')
    ->dailyAt('03:40')
    ->withoutOverlapping(30)
    ->onOneServer()
    ->runInBackground();

// P8 scheduled report emails: every 15 minutes, queue each schedule whose Dhaka send time has
// passed, once per (schedule, period) — the sent-log's UNIQUE key makes a re-run a no-op.
Schedule::command('toymart:reports:send-scheduled')
    ->everyFifteenMinutes()
    ->withoutOverlapping(15)
    ->onOneServer();

// SYSTEM-ARCHITECTURE §7 scheduled tasks (P7 follow-up). Product search: the index-lag alert every
// five minutes (exits non-zero and logs at error on lag) and a zero-gap rebuild nightly at 04:30
// Dhaka, after the courier sync — both no-ops unless SCOUT_DRIVER=meilisearch.
Schedule::command('toymart:search:lag-check')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('toymart:search:reindex')
    ->dailyAt('04:30')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

// Scheduler heartbeat (P10): records `system_heartbeats.scheduler` every minute so a cron that
// stopped firing is caught within minutes (health endpoint, `toymart:launch:check`), not after a
// lost nightly backup. App\Console\Commands\Monitoring\SchedulerHeartbeatCommand.
Schedule::command('toymart:scheduler:heartbeat')
    ->everyMinute()
    ->onOneServer();

// Stale cart cleanup every ten minutes: carts expired over a week ago that never became an order
// (abandoned-cart history kept). Carts hold no stock reservation — unpaid orders are released by
// toymart:payments:expire above.
Schedule::command('toymart:carts:prune')
    ->everyTenMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

// Guest wishlist cleanup hourly: lists 60 days past their last save or remove (an expired token
// already resolves to nothing). App\Domain\Customer\Actions\PruneGuestWishlists.
Schedule::command('toymart:wishlists:prune')
    ->hourly()
    ->withoutOverlapping(10)
    ->onOneServer();

// P10 business alerts (SYSTEM-ARCHITECTURE §11, docs/ops/observability.md): every five minutes,
// idempotent and de-duplicated in `monitoring_alerts`; a no-op while MONITORING_ALERTS_ENABLED
// is false. The synthetic add-to-cart check every 15 minutes, only once a token is configured.
Schedule::command('toymart:alerts:run')
    ->everyFiveMinutes()
    ->withoutOverlapping(10)
    ->onOneServer();

Schedule::command('toymart:synthetic:cart')
    ->everyFifteenMinutes()
    ->when(static fn (): bool => is_string(config('monitoring.synthetic.token')) && config('monitoring.synthetic.token') !== '')
    ->withoutOverlapping(10)
    ->onOneServer();

// Growth advisor (P10): the weekly brief, Saturday 09:00 Dhaka (the shop's week ends Friday), only when an AI key is set for it.
Schedule::job(new App\Domain\Ai\Advisor\Jobs\WriteScheduledBrief)->weeklyOn(6, '09:00')->timezone('Asia/Dhaka')->onOneServer();

// Inbox follow-ups (F8, docs/_design/10-inbox-free-replies.md §11): every minute, judge quiet customers
// hot or warm by rules (no AI) and queue the due reminders — never after 23 hours, at most 2 per visit.
// A no-op while follow-ups are off, apart from closing plans made before. App\Console\Commands\Inbox\RunFollowUpsCommand.
Schedule::command('toymart:inbox:follow-ups')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();

// Inbox files nobody uses (F1c, docs/_design/10-inbox-free-replies.md §20): daily, delete uploads that no saved
// reply and no chat message names, after inbox.media.orphan_grace_hours. App\Console\Commands\Inbox\PruneInboxMediaCommand.
Schedule::command('toymart:inbox:prune-media')
    ->dailyAt('04:40')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

// Files customers sent: deleted inbox.media.inbound_retention_days (90) after we received them.
Schedule::command('toymart:inbox:expire-inbound-media')
    ->dailyAt('04:50')
    ->timezone('Asia/Dhaka')
    ->withoutOverlapping(60)
    ->onOneServer()
    ->runInBackground();

// Inbox broadcasts to recent chatters (F9, docs/_design/10-inbox-free-replies.md §14): every minute, start the
// scheduled broadcasts whose Dhaka time came (sending is chunked through queued jobs at
// inbox_broadcasts.per_second), mark finished ones sent and stamp replied / ordered for the stats.
// App\Console\Commands\Inbox\RunBroadcastsCommand.
Schedule::command('toymart:inbox:broadcasts')
    ->everyMinute()
    ->withoutOverlapping(10)
    ->onOneServer();
