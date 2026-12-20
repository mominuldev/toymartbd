<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Contracts\AvailableStockQuery;
use App\Domain\Catalog\Enums\VariantStatus;
use App\Domain\Catalog\Events\ProductListingChanged;
use App\Domain\Catalog\Jobs\RefreshListingStats;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The listing projection `product_listing_stats` (audit A-2, DATABASE-DESIGN §3.1): per
 * product with an active variant, its listing price (lowest active variant price) and
 * whether an active variant has available stock. {@see ProductListing} joins it instead of
 * aggregating every variant and stock row on each request.
 *
 * Writers never touch the table. They call {@see touch()} — the ProductVariant observer, and
 * the listeners on StockLevelChanged and ProductChanged — and the refresh runs once the
 * surrounding transaction has committed, in its own short transaction:
 *
 * 1. lock the products' rows (ascending id), so two refreshes of one product run one after
 *    the other and the second reads what the first committed;
 * 2. recompute from variants and stock (a consistent read taken after the lock);
 * 3. write only the rows that differ, and announce those products (ProductListingChanged),
 *    which is what purges the storefront's `products` tag (A-3).
 *
 * A refresh that fails (a deadlock, a lost connection) is reported and retried as a queued
 * job; it never fails the request whose write already committed. The nightly
 * `toymart:catalog:listing-stats --repair` rebuilds anything left behind.
 */
final class ListingStats
{
    /** Products per refresh transaction when rebuilding. */
    public const int CHUNK = 500;

    /** @var array<int, true> */
    private array $pending = [];

    public function __construct(private readonly AvailableStockQuery $stock) {}

    /**
     * Refresh these products after the current transaction commits (at once, outside one).
     * A rolled-back write leaves its ids pending; refreshing them later is harmless.
     */
    public function touch(int ...$productIds): void
    {
        foreach ($productIds as $id) {
            if ($id > 0) {
                $this->pending[$id] = true;
            }
        }

        DB::afterCommit(function (): void {
            $this->flush();
        });
    }

    public function flush(): void
    {
        $ids = array_keys($this->pending);
        $this->pending = [];
        if ($ids === []) {
            return;
        }

        try {
            $this->refresh($ids);
        } catch (Throwable $e) {
            report($e);
            RefreshListingStats::dispatch($ids);
        }
    }

    /**
     * Bring these products' rows in line with their variants and stock.
     *
     * @param  array<int|string, int>  $productIds
     * @param  bool  $announce  false only for a seeder that keeps storefront purges quiet
     * @return list<int> the products whose row was added, changed or removed
     */
    public function refresh(array $productIds, bool $announce = true): array
    {
        $ids = array_values(array_unique(array_map(intval(...), $productIds)));
        sort($ids);
        if ($ids === []) {
            return [];
        }

        $changed = DB::transaction(function () use ($ids): array {
            DB::table('products')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');

            [$upserts, $deletes] = $this->diff($ids);

            if ($upserts !== []) {
                $now = now();
                DB::table('product_listing_stats')->upsert(
                    array_map(static fn (array $row): array => $row + ['updated_at' => $now], array_values($upserts)),
                    ['product_id'],
                    ['price_min', 'in_stock', 'updated_at'],
                );
            }
            if ($deletes !== []) {
                DB::table('product_listing_stats')->whereIn('product_id', $deletes)->delete();
            }

            $changed = array_merge(array_keys($upserts), $deletes);
            sort($changed);

            return $changed;
        });

        if ($announce && $changed !== []) {
            ProductListingChanged::dispatch($changed);
        }

        return $changed;
    }

    /**
     * Rows that differ from what variants and stock say, for every product.
     *
     * @return list<array{product_id: int, expected: array{price_min: string, in_stock: int}|null, actual: array{price_min: string, in_stock: int}|null}>
     */
    public function drift(): array
    {
        $drift = [];
        $this->eachChunk(function (array $ids) use (&$drift): void {
            $expected = $this->compute($ids);
            $actual = $this->stored($ids);
            foreach ($ids as $id) {
                $e = $expected[$id] ?? null;
                $a = $actual[$id] ?? null;
                if (! self::same($e, $a)) {
                    $drift[] = [
                        'product_id' => $id,
                        'expected' => $e === null ? null : ['price_min' => $e['price_min'], 'in_stock' => $e['in_stock']],
                        'actual' => $a === null ? null : ['price_min' => $a['price_min'], 'in_stock' => $a['in_stock']],
                    ];
                }
            }
        });

        return $drift;
    }

    /**
     * Refresh every product, CHUNK at a time.
     *
     * @param  bool  $announce  false only for a seeder that keeps storefront purges quiet
     * @return int products whose row changed
     */
    public function rebuild(bool $announce = true): int
    {
        $changed = 0;
        $this->eachChunk(function (array $ids) use (&$changed, $announce): void {
            $changed += count($this->refresh($ids, $announce));
        });

        return $changed;
    }

    /**
     * @param  list<int>  $ids  sorted
     * @return array{0: array<int, array{product_id: int, price_min: string, in_stock: int}>, 1: list<int>}
     */
    private function diff(array $ids): array
    {
        $expected = $this->compute($ids);
        $actual = $this->stored($ids);

        $upserts = [];
        $deletes = [];
        foreach ($ids as $id) {
            $e = $expected[$id] ?? null;
            $a = $actual[$id] ?? null;
            if (self::same($e, $a)) {
                continue;
            }
            if ($e === null) {
                $deletes[] = $id;
            } else {
                $upserts[$id] = $e;
            }
        }

        return [$upserts, $deletes];
    }

    /**
     * What the rows should be: products with no active variant have none.
     *
     * @param  list<int>  $ids
     * @return array<int, array{product_id: int, price_min: string, in_stock: int}>
     */
    private function compute(array $ids): array
    {
        $variants = DB::table('product_variants')
            ->whereIn('product_id', $ids)
            ->where('status', VariantStatus::Active->value)
            ->orderBy('id')
            ->get(['id', 'product_id', 'price']);

        if ($variants->isEmpty()) {
            return [];
        }

        $available = [];
        foreach ($this->stock->availableByVariant()->whereIn('variant_id', $variants->pluck('id')->all())->get() as $row) {
            $available[(int) $row->variant_id] = (int) $row->available;
        }

        $rows = [];
        foreach ($variants as $variant) {
            $productId = (int) $variant->product_id;
            $price = self::decimal($variant->price);
            $inStock = ($available[(int) $variant->id] ?? 0) > 0 ? 1 : 0;

            if (! isset($rows[$productId])) {
                $rows[$productId] = ['product_id' => $productId, 'price_min' => $price, 'in_stock' => $inStock];

                continue;
            }
            if (bccomp($price, $rows[$productId]['price_min'], 2) < 0) {
                $rows[$productId]['price_min'] = $price;
            }
            $rows[$productId]['in_stock'] = max($rows[$productId]['in_stock'], $inStock);
        }

        return $rows;
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, array{product_id: int, price_min: string, in_stock: int}>
     */
    private function stored(array $ids): array
    {
        $rows = [];
        foreach (DB::table('product_listing_stats')->whereIn('product_id', $ids)->get(['product_id', 'price_min', 'in_stock']) as $row) {
            $rows[(int) $row->product_id] = [
                'product_id' => (int) $row->product_id,
                'price_min' => self::decimal($row->price_min),
                'in_stock' => (int) $row->in_stock,
            ];
        }

        return $rows;
    }

    /** @param  callable(list<int>): void  $each */
    private function eachChunk(callable $each): void
    {
        DB::table('products')->select('id')->orderBy('id')->chunkById(self::CHUNK, static function ($rows) use ($each): void {
            $each(array_map(static fn (object $row): int => (int) $row->id, $rows->all()));
        });
    }

    /**
     * @param  array{price_min: string, in_stock: int}|null  $a
     * @param  array{price_min: string, in_stock: int}|null  $b
     */
    private static function same(?array $a, ?array $b): bool
    {
        if ($a === null || $b === null) {
            return $a === $b;
        }

        return $a['in_stock'] === $b['in_stock'] && bccomp($a['price_min'], $b['price_min'], 2) === 0;
    }

    /** A DECIMAL(14,2) as read from any driver (SQLite may hand back 650 or 650.0) → "650.00". */
    private static function decimal(mixed $value): string
    {
        return bcadd(is_scalar($value) ? (string) $value : '0', '0', 2);
    }
}
