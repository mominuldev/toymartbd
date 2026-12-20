<?php

declare(strict_types=1);

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Enums\Direction;
use App\Domain\Finance\Enums\LedgerEntryType;
use App\Domain\Finance\Services\FinanceInvariant;
use App\Domain\Ordering\Models\OrderFinancial;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Finance\FinanceKit;
use Tests\Support\ForkRace;

/*
 * Two ledger writers for one order at the same moment (AUDIT D-2, D-8). On delivery, revenue
 * recognition and the courier COD fee run as separate jobs, so this is the normal case, not
 * an edge case. Each child writes inside its own transaction and keeps it open a little (the
 * rest of a job), so both have read the ledger before either commits.
 *
 * D-2: the order_financials row used to be recomputed inside each writer's transaction, from
 * a snapshot without the other's entry; the last upsert won and the row drifted from the
 * ledger. It is now refreshed after commit under the order's row lock.
 *
 * D-8: the retry after a unique violation used to re-read with a plain read, which sees the
 * loser's own snapshot (without the winner's row), so it inserted again and failed again. It
 * now re-reads with a locking read, finds the winner's row and writes nothing.
 *
 * MySQL only (make test-mysql); OrderLedgerTest covers the sequential behaviour on SQLite.
 */
function raceLedgerEntry(int $orderId, LedgerEntryType $type, string $amount): LedgerEntry
{
    return new LedgerEntry(
        type: $type,
        direction: Direction::Out,
        amount: Money::of($amount),
        occurredOn: CarbonImmutable::now('Asia/Dhaka'),
        sourceType: 'order',
        sourceId: $orderId,
        isCashMovement: false,
        isRecognisedRevenue: true,
    );
}

/** @return Closure(): string a child that records the entry and holds its transaction open */
function ledgerWriter(LedgerEntry $entry): Closure
{
    return static function () use ($entry): string {
        DB::transaction(static function () use ($entry): void {
            app(Ledger::class)->record($entry);
            usleep(300_000); // the rest of the job, holding the transaction
        }, 1);

        return 'ok';
    };
}

beforeEach(function (): void {
    if (onlyOnMysql()) {
        return;
    }
    ForkRace::open('ledger_race');
});

afterEach(function (): void {
    if (onlyOnMysql()) {
        return;
    }
    ForkRace::close();
});

it('keeps order_financials equal to the ledger when two writers record for one order at once (AUDIT D-2)', function (): void {
    expect(function_exists('pcntl_fork'))->toBeTrue('pcntl is required for the race test');

    $order = FinanceKit::deliver(FinanceKit::shippedOrder());
    FinanceKit::assertFinanceInvariant();

    $results = ForkRace::run([
        ledgerWriter(raceLedgerEntry($order->id, LedgerEntryType::Packaging, '30.00')),
        ledgerWriter(raceLedgerEntry($order->id, LedgerEntryType::CourierCodFee, '20.00')),
    ]);

    expect($results)->toBe(['ok', 'ok'])
        ->and(app(FinanceInvariant::class)->drift())->toBe([]);
    $row = OrderFinancial::query()->findOrFail($order->id);
    expect($row->packaging_cost->toDecimal())->toBe('30.00')
        ->and($row->courier_cod_fee->toDecimal())->toBe('20.00');
})->group('mysql')->skip(onlyOnMysql(...), 'Parallel ledger writers need MySQL row locking (make test-mysql).');

it('absorbs the losing writer of the same entry: one row, no error (AUDIT D-8)', function (): void {
    expect(function_exists('pcntl_fork'))->toBeTrue('pcntl is required for the race test');

    $order = FinanceKit::deliver(FinanceKit::shippedOrder());

    $results = ForkRace::run([
        ledgerWriter(raceLedgerEntry($order->id, LedgerEntryType::Packaging, '30.00')),
        ledgerWriter(raceLedgerEntry($order->id, LedgerEntryType::Packaging, '30.00')),
    ]);

    expect($results)->toBe(['ok', 'ok'])
        ->and(DB::table('financial_transactions')
            ->where('source_type', 'order')->where('source_id', $order->id)
            ->where('type', LedgerEntryType::Packaging->value)->count())->toBe(1)
        ->and(app(FinanceInvariant::class)->drift())->toBe([]);
})->group('mysql')->skip(onlyOnMysql(...), 'Parallel ledger writers need MySQL row locking (make test-mysql).');
