<?php

declare(strict_types=1);

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Enums\LedgerEntryType as T;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
 * The nightly rollup command (AUDIT D-3): besides yesterday and today it rebuilds every
 * earlier day that received a ledger entry since the last run, a first run covers the whole
 * ledger, and --all rebuilds everything (used once after D-1 changed the type columns).
 */

function rollupEntry(T $type, string $amount, string $on, int $sourceId, bool $recognised = true, bool $cash = false): void
{
    DB::transaction(fn () => app(Ledger::class)->record(new LedgerEntry(
        type: $type,
        direction: $type->naturalDirection(),
        amount: Money::of($amount),
        occurredOn: CarbonImmutable::createFromFormat('!Y-m-d', $on, 'Asia/Dhaka'),
        sourceType: 'expense',
        sourceId: $sourceId,
        isCashMovement: $cash,
        isRecognisedRevenue: $recognised,
    )));
}

function rolledRent(string $day): ?string
{
    $value = DB::table('daily_financial_summaries')->where('summary_date', $day)->value('rent');

    return $value === null ? null : Money::of((string) $value)->toDecimal();
}

beforeEach(function (): void {
    // 19 Nov 2026, 23:00 in Dhaka: entries written now are two hours older than the 01:00 run.
    $this->travelTo(CarbonImmutable::parse('2026-11-19 17:00:00', 'UTC'));
});

/** The next 01:00 Dhaka run (+2 hours), then each later night (+1 day). */
function nextNight(): void
{
    test()->travel(2)->hours();
}

it('covers the whole ledger on its first run', function (): void {
    rollupEntry(T::Rent, '1000.00', '2026-10-05', 1);
    nextNight();

    $this->artisan('toymart:finance:rollup')->assertSuccessful();

    expect(rolledRent('2026-10-05'))->toBe('1000.00')
        ->and(DB::table('daily_financial_summaries')->max('summary_date'))->toStartWith('2026-11-20');
});

it('rebuilds an earlier day that received a back-dated entry since the last run', function (): void {
    rollupEntry(T::Rent, '1000.00', '2026-10-05', 1);
    nextNight();
    $this->artisan('toymart:finance:rollup')->assertSuccessful();

    // The next day an expense dated 1 November is approved.
    $this->travel(1)->day();
    rollupEntry(T::Rent, '25000.00', '2026-11-01', 2);
    $this->artisan('toymart:finance:rollup')
        ->expectsOutputToContain('plus 1 day(s) with new entries')
        ->assertSuccessful();

    expect(rolledRent('2026-11-01'))->toBe('25000.00')
        ->and(rolledRent('2026-10-05'))->toBe('1000.00');
});

it('leaves days with no new entries alone on a normal night', function (): void {
    rollupEntry(T::Rent, '1000.00', '2026-10-05', 1);
    nextNight();
    $this->artisan('toymart:finance:rollup')->assertSuccessful();
    DB::table('daily_financial_summaries')->where('summary_date', '2026-10-05')->update(['computed_at' => '2000-01-01 00:00:00']);

    $this->travel(1)->day();
    $this->artisan('toymart:finance:rollup')->assertSuccessful();

    expect(DB::table('daily_financial_summaries')->where('summary_date', '2026-10-05')->value('computed_at'))->toStartWith('2000-01-01');
});

it('rebuilds every day from the first ledger date with --all', function (): void {
    rollupEntry(T::Rent, '1000.00', '2026-10-05', 1);
    nextNight();
    $this->artisan('toymart:finance:rollup')->assertSuccessful();
    DB::table('daily_financial_summaries')->where('summary_date', '2026-10-05')->update(['rent' => '2000.00']); // a row written by the old rule

    $this->artisan('toymart:finance:rollup', ['--all' => true])
        ->expectsOutputToContain('2026-10-05 to 2026-11-20')
        ->assertSuccessful();

    expect(rolledRent('2026-10-05'))->toBe('1000.00');
});

it('still rebuilds an explicit range', function (): void {
    rollupEntry(T::Rent, '1000.00', '2026-10-05', 1);

    $this->artisan('toymart:finance:rollup', ['--from' => '2026-10-05', '--to' => '2026-10-05'])
        ->expectsOutputToContain('Rolled up 1 day(s), 2026-10-05 to 2026-10-05')
        ->assertSuccessful();

    expect(rolledRent('2026-10-05'))->toBe('1000.00');
});
