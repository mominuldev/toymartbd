<?php

declare(strict_types=1);

namespace App\Domain\Finance\Services;

use App\Domain\Finance\Actions\RefreshOrderFinancials;
use App\Domain\Finance\Contracts\Ledger;
use App\Domain\Finance\DTOs\LedgerEntry;
use App\Support\DhakaDate;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The financial ledger writer (rule 8). Entries go in as ONE multi-row INSERT, so a batch
 * lands whole or not at all without this class owning a transaction (rule 3: the caller's
 * Action does). Entries whose `(source_type, source_id, type)` already exists are dropped
 * first, so a replay writes nothing; a concurrent writer that wins the race surfaces as a
 * unique violation, after which the batch is re-filtered once with a locking read — a plain
 * read would see the caller's transaction snapshot, which lacks the winner's row, and the
 * retry would fail the same way (AUDIT D-8).
 *
 * Each row stores the order it belongs to (`order_id`, resolved here through
 * {@see OrderLedgerSources}, written once — AUDIT D-11). Once the caller's transaction commits, the `order_financials` rows of every order the
 * entries touch are recomputed from the ledger under a per-order lock
 * ({@see RefreshOrderFinancials}, AUDIT D-2). Outside a transaction that happens at once.
 */
final readonly class EloquentLedger implements Ledger
{
    public function __construct(
        private OrderLedgerSources $sources,
        private RefreshOrderFinancials $refreshOrders,
    ) {}

    public function record(LedgerEntry ...$entries): void
    {
        if ($entries === []) {
            return;
        }

        try {
            $written = $this->insertNew($entries);
        } catch (UniqueConstraintViolationException) {
            $written = $this->insertNew($entries, locking: true);
        }

        if ($written === []) {
            return;
        }

        $orderIds = array_values(array_unique(array_filter(array_map(static fn (LedgerEntry $e): ?int => $e->orderId, $written))));
        if ($orderIds !== []) {
            DB::afterCommit(fn () => $this->refreshOrders->handle($orderIds));
        }
    }

    /**
     * @param  array<int, LedgerEntry>  $entries
     * @param  bool  $locking  read committed rows (the retry after a unique violation)
     * @return list<LedgerEntry> the entries actually written
     */
    private function insertNew(array $entries, bool $locking = false): array
    {
        $fresh = [];
        foreach ($entries as $entry) {
            $fresh[self::key($entry)] = $entry; // a duplicate inside one batch is written once
        }

        $existing = DB::table('financial_transactions')
            ->where(static function ($q) use ($fresh): void {
                foreach ($fresh as $entry) {
                    $q->orWhere(static fn ($w) => $w->where('source_type', $entry->sourceType)
                        ->where('source_id', $entry->sourceId)
                        ->where('type', $entry->type->value));
                }
            })
            ->when($locking, static fn ($q) => $q->sharedLock())
            ->get(['source_type', 'source_id', 'type']);

        foreach ($existing as $row) {
            unset($fresh[$row->source_type.'|'.$row->source_id.'|'.$row->type]);
        }

        if ($fresh === []) {
            return [];
        }

        // The order each entry belongs to, resolved once and stored with it (AUDIT D-11).
        $orderOf = $this->sources->orderIdBySource(array_values(array_map(
            static fn (LedgerEntry $e): array => [$e->sourceType, $e->sourceId],
            $fresh,
        )));
        foreach ($fresh as $key => $entry) {
            $fresh[$key] = $entry->withOrderId($orderOf[$entry->sourceType.'|'.$entry->sourceId] ?? null);
        }

        $now = DhakaDate::instant();
        DB::table('financial_transactions')->insert(array_values(array_map(static fn (LedgerEntry $e): array => [
            'type' => $e->type->value,
            'direction' => $e->direction->value,
            'amount' => $e->amount->toDecimal(),
            // A Dhaka calendar date (rule 11), whatever zone the caller's Carbon carries.
            'occurred_on' => $e->occurredOn->setTimezone(DhakaDate::zone())->toDateString(),
            'source_type' => $e->sourceType,
            'source_id' => $e->sourceId,
            'order_id' => $e->orderId,
            'category_id' => $e->categoryId,
            'description' => $e->description === null ? null : mb_substr($e->description, 0, 500),
            'is_cash_movement' => $e->isCashMovement,
            'is_recognised_revenue' => $e->isRecognisedRevenue,
            'created_at' => $now,
        ], $fresh)));

        return array_values($fresh);
    }

    private static function key(LedgerEntry $entry): string
    {
        return $entry->sourceType.'|'.$entry->sourceId.'|'.$entry->type->value;
    }
}
