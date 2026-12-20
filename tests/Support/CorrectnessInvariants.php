<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Catalog\Services\ListingStats;
use App\Domain\Finance\Services\FinanceInvariant;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery\MockInterface;

/**
 * The two correctness invariants (CLAUDE.md "Working practice", DATABASE-DESIGN §7), checked
 * after every passing test that uses RefreshDatabase (AUDIT F-17):
 *
 *   §7.1 SUM(stock_movements.quantity) = stock_levels.on_hand for every (variant, location),
 *        and no ledger sum without a level row;
 *   §7.2 order_financials equal the ledger ({@see FinanceInvariant::drift()});
 *
 * and, since audit A-2, that the listing projection `product_listing_stats` equals what the
 * variants and stock say ({@see ListingStats::drift()}).
 *
 * Runs from PHPUnit's assertPostConditions(): after the test body, only if it passed, and
 * before RefreshDatabase rolls back. A test with no stock or ledger rows pays one EXISTS query.
 *
 * A test that writes stock_levels or ledger rows directly as a fixture, or builds drift on
 * purpose (to prove a reconciler or `finance:verify` reports it), opts out of the affected
 * invariant only — {@see withoutStockInvariant()} or {@see withoutFinanceInvariant()} — at the
 * line that writes, with the reason. A fixture that writes stock_levels directly also calls
 * {@see syncListingStats()} afterwards, as the StockLevelChanged listener would have. Never opt out to make a red test green: drift from app
 * code means a path bypassed a transaction.
 */
trait CorrectnessInvariants
{
    /** Why this test skips §7.1, or null when it is checked. */
    private ?string $stockInvariantSkippedBecause = null;

    /** Why this test skips §7.2, or null when it is checked. */
    private ?string $financeInvariantSkippedBecause = null;

    /** Why this test skips the listing projection check, or null when it is checked. */
    private ?string $listingInvariantSkippedBecause = null;

    /**
     * Skip §7.1 for this test: it writes stock_levels (or movements) directly as a fixture, or
     * builds stock drift on purpose. Call it where the direct write happens, with the reason.
     */
    public function withoutStockInvariant(string $reason): static
    {
        $this->stockInvariantSkippedBecause = $reason;

        return $this;
    }

    /**
     * Skip §7.2 for this test: it writes ledger or order_financials rows outside the Finance
     * listeners as a fixture, or builds finance drift on purpose.
     */
    public function withoutFinanceInvariant(string $reason): static
    {
        $this->financeInvariantSkippedBecause = $reason;

        return $this;
    }

    /** Skip the listing projection check: the test builds projection drift on purpose. */
    public function withoutListingInvariant(string $reason): static
    {
        $this->listingInvariantSkippedBecause = $reason;

        return $this;
    }

    /**
     * Refresh the listing projection for every product — what the StockLevelChanged listener does
     * after a real stock write. For fixtures that write stock_levels directly.
     */
    public function syncListingStats(): static
    {
        app(ListingStats::class)->rebuild(announce: false);

        return $this;
    }

    protected function assertPostConditions(): void
    {
        parent::assertPostConditions();

        $stock = $this->stockInvariantSkippedBecause === null;
        $finance = $this->financeInvariantSkippedBecause === null;
        $listing = $this->listingInvariantSkippedBecause === null;
        if ((! $stock && ! $finance && ! $listing) || ! in_array(RefreshDatabase::class, class_uses_recursive($this), true)) {
            return;
        }
        // A test that mocks the database (HealthTest's "database down") has nothing real to check.
        if (DB::getFacadeRoot() instanceof MockInterface) {
            return;
        }

        $present = DB::selectOne(
            'SELECT EXISTS(SELECT 1 FROM stock_movements) AS m, EXISTS(SELECT 1 FROM stock_levels) AS l,'
            .' EXISTS(SELECT 1 FROM financial_transactions) AS f, EXISTS(SELECT 1 FROM order_financials) AS o,'
            .' EXISTS(SELECT 1 FROM products) AS p',
        );
        if ($present === null) {
            return;
        }

        if ($stock && ((bool) $present->m || (bool) $present->l)) {
            $this->assertSame([], self::stockDrift(), 'Invariant §7.1: stock movements must sum to stock levels (AUDIT F-17). '
                .'If this test writes stock_levels directly as a fixture, call test()->withoutStockInvariant(reason) there.');
        }
        if ($finance && ((bool) $present->f || (bool) $present->o)) {
            $this->assertSame([], app(FinanceInvariant::class)->drift(), 'Invariant §7.2: order financials must equal the ledger (AUDIT F-17). '
                .'If this test writes ledger rows outside the Finance listeners as a fixture, call test()->withoutFinanceInvariant(reason) there.');
        }
        if ($listing && (bool) $present->p) {
            $this->assertSame([], app(ListingStats::class)->drift(), 'Listing projection: product_listing_stats must match variants and stock (audit A-2). '
                .'If this test writes stock_levels or variants without Eloquent as a fixture, call test()->syncListingStats() after the write.');
        }
    }

    /**
     * Read-only twin of ReconcileStockLevels' ledger check (that Action writes alerts and
     * announces, so it is not called here).
     *
     * @return list<string>
     */
    private static function stockDrift(): array
    {
        $sums = DB::table('stock_movements')
            ->select('variant_id', 'location_id')->selectRaw('SUM(quantity) as total')
            ->groupBy('variant_id', 'location_id');

        $levels = DB::table('stock_levels')
            ->leftJoinSub($sums, 'ledger', static function (JoinClause $join): void {
                $join->on('ledger.variant_id', '=', 'stock_levels.variant_id')->on('ledger.location_id', '=', 'stock_levels.location_id');
            })
            ->whereRaw('COALESCE(ledger.total, 0) <> stock_levels.on_hand')
            ->get(['stock_levels.variant_id', 'stock_levels.location_id', 'stock_levels.on_hand', DB::raw('COALESCE(ledger.total, 0) as total')])
            ->map(static fn (object $r): string => "variant {$r->variant_id} @ location {$r->location_id}: ledger {$r->total}, on_hand {$r->on_hand}");

        $orphans = DB::query()->fromSub($sums, 'ledger')
            ->leftJoin('stock_levels', static function (JoinClause $join): void {
                $join->on('stock_levels.variant_id', '=', 'ledger.variant_id')->on('stock_levels.location_id', '=', 'ledger.location_id');
            })
            ->whereNull('stock_levels.id')->where('ledger.total', '<>', 0)
            ->get(['ledger.variant_id', 'ledger.location_id', 'ledger.total'])
            ->map(static fn (object $r): string => "variant {$r->variant_id} @ location {$r->location_id}: ledger {$r->total}, no level row");

        return [...$levels->all(), ...$orphans->all()];
    }
}
