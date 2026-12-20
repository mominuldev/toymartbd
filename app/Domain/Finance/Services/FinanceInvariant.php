<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Ordering\Models\OrderFinancial;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use stdClass;

/**
 * Invariant §7.2 — "order financials equal the ledger". For every order that has a
 * projection row or recognised ledger entries, the stored `order_financials` row must equal
 * what {@see OrderFinancialsProjector::compute()} derives from the ledger, column by column,
 * and `net_profit` must equal the signed sum of its recognised entries.
 *
 * It also checks that every entry's stored `order_id` is the order its source belongs to
 * (AUDIT D-11): per-order reads trust that column.
 *
 * Reports drift; never heals it. Drift means a code path bypassed the ledger, and silently
 * correcting it would hide the bug (§7).
 */
final readonly class FinanceInvariant
{
    /** Orders checked per pass. */
    public const int CHUNK = 5000;

    public function __construct(private OrderFinancialsProjector $projector, private OrderLedgerSources $sources) {}

    /**
     * @return list<array{order_id: int, column: string, stored: string|null, ledger: string|null}>
     */
    public function drift(int $chunk = self::CHUNK): array
    {
        $drift = [];

        // One chunk of orders at a time, so memory stays flat however many orders there are
        // (AUDIT D-10: the whole table used to be held at once, ~4.4 KB an order).
        DB::table('orders')->select('id')->orderBy('id')->chunkById($chunk, function ($orders) use (&$drift): void {
            $ids = $orders->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();
            array_push($drift, ...$this->driftFor($this->projector->computeMany($ids), DB::table('order_financials')->whereIn('order_id', $ids)->get()->keyBy('order_id')));
        });

        // Entries naming an order that does not exist can belong to no chunk above.
        $orphans = DB::table('financial_transactions as ft')
            ->leftJoin('orders as o', 'o.id', '=', 'ft.source_id')
            ->where('ft.source_type', OrderLedgerSources::ORDER)
            ->where('ft.is_recognised_revenue', true)
            ->whereNull('o.id')
            ->distinct()
            ->orderBy('ft.source_id')
            ->pluck('ft.source_id');
        foreach ($orphans as $orderId) {
            $drift[] = ['order_id' => (int) $orderId, 'column' => '*', 'stored' => null, 'ledger' => 'entries without a projection row'];
        }

        array_push($drift, ...$this->misattributed());

        return $drift;
    }

    /**
     * Entries whose stored `order_id` is not the order their source belongs to (AUDIT D-11).
     * Every per-order read trusts `financial_transactions.order_id`, so a row written around
     * the ledger writer — or a wrong backfill — would silently move money between orders.
     *
     * @return list<array{order_id: int, column: string, stored: string|null, ledger: string|null}>
     */
    private function misattributed(): array
    {
        $rows = [];
        $mapped = [];
        foreach ($this->sources->mappings() as $sourceType => $target) {
            $mapped[] = $sourceType;
            if ($target === null) {
                $query = DB::table('financial_transactions as ft')
                    ->leftJoin('orders as o', 'o.id', '=', 'ft.source_id')
                    ->where('ft.source_type', $sourceType)
                    ->where(static fn ($q) => $q
                        ->where(static fn ($w) => $w->whereNull('ft.order_id')->whereNotNull('o.id'))
                        ->orWhere(static fn ($w) => $w->whereNotNull('ft.order_id')->whereColumn('ft.order_id', '<>', 'ft.source_id')))
                    ->select(['ft.id', 'ft.order_id as stored', 'o.id as expected']);
            } else {
                [$table, $column] = $target;
                $query = DB::table('financial_transactions as ft')
                    ->leftJoin("{$table} as src", 'src.id', '=', 'ft.source_id')
                    ->where('ft.source_type', $sourceType)
                    ->where(static fn ($q) => $q
                        ->where(static fn ($w) => $w->whereNull('ft.order_id')->whereNotNull("src.{$column}"))
                        ->orWhere(static fn ($w) => $w->whereNotNull('ft.order_id')->where(static fn ($v) => $v->whereNull("src.{$column}")->orWhereColumn('ft.order_id', '<>', "src.{$column}"))))
                    ->select(['ft.id', 'ft.order_id as stored', "src.{$column} as expected"]);
            }
            array_push($rows, ...$query->orderBy('ft.id')->limit(200)->get()->all());
        }

        // An entry whose source belongs to no order carries none.
        array_push($rows, ...DB::table('financial_transactions')->whereNotIn('source_type', $mapped)->whereNotNull('order_id')
            ->orderBy('id')->limit(200)->get(['id', 'order_id as stored'])->map(static function (stdClass $row): stdClass {
                $row->expected = null;

                return $row;
            })->all());

        return array_map(static fn (stdClass $row): array => [
            'order_id' => (int) ($row->expected ?? $row->stored),
            'column' => 'ledger order_id (entry #'.$row->id.')',
            'stored' => $row->stored === null ? null : (string) $row->stored,
            'ledger' => $row->expected === null ? null : (string) $row->expected,
        ], $rows);
    }

    /**
     * @param  array<int, array<string, string|null>>  $computed
     * @param  \Illuminate\Support\Collection<array-key, stdClass>  $stored
     * @return list<array{order_id: int, column: string, stored: string|null, ledger: string|null}>
     */
    private function driftFor(array $computed, \Illuminate\Support\Collection $stored): array
    {
        $drift = [];
        $orderIds = array_values(array_unique([...array_keys($computed), ...$stored->keys()->map(static fn (mixed $id): int => (int) $id)->all()]));
        sort($orderIds);

        foreach ($orderIds as $orderId) {
            $expected = $computed[$orderId] ?? null;
            $row = $stored->get($orderId);

            if ($row === null) {
                $drift[] = ['order_id' => $orderId, 'column' => '*', 'stored' => null, 'ledger' => 'entries without a projection row'];

                continue;
            }

            foreach ([...OrderFinancial::MONEY_COLUMNS, 'margin_percent'] as $column) {
                $have = self::decimal($row->{$column} ?? null);
                $want = $expected === null ? ($column === 'margin_percent' ? null : '0.00') : $expected[$column];
                if ($have !== $want) {
                    $drift[] = ['order_id' => $orderId, 'column' => $column, 'stored' => $have, 'ledger' => $want];
                }
            }
        }

        return $drift;
    }

    private static function decimal(mixed $value): ?string
    {
        return match (true) {
            $value === null => null,
            is_float($value) => Money::of(number_format($value, 2, '.', ''))->toDecimal(),
            is_int($value), is_string($value) => Money::of((string) $value)->toDecimal(),
            default => null,
        };
    }
}
