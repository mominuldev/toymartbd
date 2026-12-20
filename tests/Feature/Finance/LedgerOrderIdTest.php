<?php

declare(strict_types=1);

use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Domain\Finance\Enums\Direction;
use App\Domain\Finance\Enums\LedgerEntryType;
use App\Domain\Finance\Services\FinanceInvariant;
use App\Domain\Finance\Services\OrderFinancialsProjector;
use App\Domain\Finance\Services\OrderLedgerSources;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Finance\FinanceKit;

/*
 * Audit D-11: every ledger entry stores the order it belongs to, written once by the ledger
 * writer; per-order reads use it, and the invariant proves it matches the entry's source.
 */

/** @return array<int, int|null> entry id → stored order_id */
function storedOrderIds(): array
{
    return DB::table('financial_transactions')->orderBy('id')->pluck('order_id', 'id')
        ->map(static fn (mixed $v): ?int => $v === null ? null : (int) $v)->all();
}

it('stores, for every entry, the order its source belongs to', function (): void {
    $order = FinanceKit::deliver(FinanceKit::shippedOrder());
    $rows = DB::table('financial_transactions')->get(['id', 'source_type', 'source_id', 'order_id']);
    expect($rows)->not->toBeEmpty();

    $expected = app(OrderLedgerSources::class)->orderIdBySource($rows->map(static fn (object $r): array => [(string) $r->source_type, (int) $r->source_id])->all());
    foreach ($rows as $row) {
        expect($row->order_id === null ? null : (int) $row->order_id)->toBe($expected[$row->source_type.'|'.$row->source_id] ?? null);
    }
    expect($rows->where('source_type', 'order')->pluck('order_id')->map(static fn (mixed $v): int => (int) $v)->unique()->values()->all())->toBe([$order->id]);
});

it('stores no order for an entry whose source belongs to none', function (): void {
    app(Ledger::class)->record(new LedgerEntry(
        type: LedgerEntryType::OtherExpense, direction: Direction::Out, amount: Money::of('10.00'),
        occurredOn: CarbonImmutable::parse('2026-11-20', 'Asia/Dhaka'), sourceType: 'supplier_payment', sourceId: 1,
        isCashMovement: true, isRecognisedRevenue: true,
    ));

    expect(DB::table('financial_transactions')->where('source_type', 'supplier_payment')->value('order_id'))->toBeNull();
});

it('reads an order\'s financials in one query, whatever its sources', function (): void {
    $order = FinanceKit::deliver(FinanceKit::shippedOrder());

    DB::enableQueryLog();
    $computed = app(OrderFinancialsProjector::class)->computeMany([$order->id]);
    $queries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($queries)->toBe(1)->and($computed)->toHaveKey($order->id);
});

it('reports an entry attributed to the wrong order', function (): void {
    $this->withoutFinanceInvariant('Builds a misattributed entry on purpose: the test proves it is reported.');
    $first = FinanceKit::deliver(FinanceKit::shippedOrder());
    $second = FinanceKit::deliver(FinanceKit::shippedOrder());
    expect(app(FinanceInvariant::class)->drift())->toBe([]);

    // Written around the ledger writer: an `order` entry of the first order, filed under the second.
    DB::table('financial_transactions')->insert([
        'type' => 'packaging', 'direction' => 'out', 'amount' => '5.00', 'occurred_on' => '2026-11-20',
        'source_type' => 'order', 'source_id' => $first->id, 'order_id' => $second->id,
        'is_cash_movement' => false, 'is_recognised_revenue' => true, 'created_at' => now(),
    ]);

    $drift = collect(app(FinanceInvariant::class)->drift())->filter(static fn (array $d): bool => str_starts_with($d['column'], 'ledger order_id'));
    expect($drift)->toHaveCount(1)
        ->and($drift->first())->toMatchArray(['order_id' => $first->id, 'stored' => (string) $second->id, 'ledger' => (string) $first->id]);
});

it('backfills the same order ids the writer stores, and only where they are missing', function (): void {
    FinanceKit::deliver(FinanceKit::shippedOrder());
    FinanceKit::deliver(FinanceKit::shippedOrder());
    $written = storedOrderIds();
    expect(array_filter($written))->not->toBeEmpty();

    // A database from before the column: every entry without an order id.
    DB::table('financial_transactions')->update(['order_id' => null]);
    (require database_path('migrations/2026_12_30_500100_backfill_financial_transactions_order_id.php'))->up();
    expect(storedOrderIds())->toBe($written);

    // Run again: nothing changes.
    (require database_path('migrations/2026_12_30_500100_backfill_financial_transactions_order_id.php'))->up();
    expect(storedOrderIds())->toBe($written);
});
