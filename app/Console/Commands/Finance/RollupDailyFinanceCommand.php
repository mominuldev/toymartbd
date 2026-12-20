<?php

declare(strict_types=1);

namespace App\Console\Commands\Finance;

use App\Domain\Finance\Services\DailySummaryRollup;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * The nightly finance rollup (DATABASE-DESIGN §3.7), scheduled 01:00 Dhaka.
 *
 * Without options it rolls up yesterday and today (Dhaka), plus every earlier day that
 * received a ledger entry since the last run: entries are often dated before the day they
 * are written (an expense on its expense date, a remittance on its date), and those days
 * would otherwise stay stale with no alert (AUDIT D-3). A first run, with no rollup yet,
 * covers the whole ledger. `--from`/`--to` rebuild a range; `--all` rebuilds from the first
 * ledger date to today, e.g. after a change to how a column is computed.
 */
final class RollupDailyFinanceCommand extends Command
{
    /** Entries written while the last run was computing are picked up by overlapping it. */
    private const int OVERLAP_MINUTES = 60;

    protected $signature = 'toymart:finance:rollup
        {--from= : Y-m-d, a Dhaka date}
        {--to= : Y-m-d, a Dhaka date}
        {--all : rebuild every day from the first ledger date to today}';

    protected $description = 'Rebuild daily_financial_summaries (default: yesterday, today and every back-dated day written since the last run)';

    public function handle(DailySummaryRollup $rollup): int
    {
        $today = DhakaDate::today();
        $yesterday = CarbonImmutable::createFromFormat('!Y-m-d', $today)?->subDay()->toDateString() ?? $today;
        $from = $this->option('from');
        $to = $this->option('to');

        try {
            if ($this->option('all') === true) {
                $first = $rollup->firstLedgerDate() ?? $today;

                return $this->report($rollup->run(min($first, $today), $today), "{$first} to {$today}");
            }

            if ((is_string($from) && $from !== '') || (is_string($to) && $to !== '')) {
                $from = is_string($from) && $from !== '' ? $from : $yesterday;
                $to = is_string($to) && $to !== '' ? $to : $today;

                return $this->report($rollup->run($from, $to), "{$from} to {$to}");
            }

            $lastRun = $rollup->lastRunAt();
            if ($lastRun === null) {
                $first = $rollup->firstLedgerDate() ?? $yesterday;

                return $this->report($rollup->run(min($first, $yesterday), $today), "{$first} to {$today} (first run)");
            }

            $backDated = $rollup->datesWrittenSince($lastRun->subMinutes(self::OVERLAP_MINUTES));
            $dates = [$yesterday, $today, ...$backDated];

            return $this->report($rollup->runDates($dates), $backDated === []
                ? "{$yesterday} to {$today}"
                : "{$yesterday} to {$today}, plus ".count($backDated).' day(s) with new entries');
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }
    }

    private function report(int $count, string $range): int
    {
        $this->info("Rolled up {$count} day(s), {$range}.");

        return self::SUCCESS;
    }
}
