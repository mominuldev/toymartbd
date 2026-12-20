<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductCopurchasesRebuilt;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Rebuilds the `product_copurchases` projection (P10, PRD X-04 frequently bought together):
 * for every ordered pair of distinct products, the number of distinct non-cancelled orders
 * placed in the last {@see self::WINDOW_DAYS} days that contained both, and the latest such order.
 * Both directions are stored — the self-join on `order_items` produces (a, b) and (b, a).
 *
 * An order's placing time is `COALESCE(placed_at, created_at)`. The window is read as two
 * index ranges — `placed_at` in the window, or no `placed_at` and `created_at` in it — so the
 * orders indexes are used; a COALESCE in the WHERE clause scanned every order (audit A-10).
 *
 * The aggregate is one set-based SELECT (portable to MySQL 8.4 and SQLite), run as a plain
 * consistent read BEFORE the transaction: an `INSERT … SELECT` would take shared locks on
 * `order_items`/`orders` rows on InnoDB and could stall checkout. Then only the difference is
 * written, in one transaction — pairs gone are deleted, new or changed ones upserted — so a
 * reader sees the old projection or the new one, and a quiet night writes nothing and purges
 * nothing (ProductCopurchasesRebuilt fires only when a pair changed). `computed_at` is when the
 * pair's row was last written.
 *
 * Catalog may not depend on Ordering (deptrac), so it reads `orders` and `order_items` by
 * table name. `cancelled` is OrderStatus::Cancelled's stored value.
 */
final class RebuildProductCopurchases
{
    public const int WINDOW_DAYS = 180;

    private const int WRITE_CHUNK = 500;

    /** @return array{pairs: int, changed: int, since: CarbonImmutable, computed_at: CarbonImmutable} */
    public function handle(?CarbonImmutable $now = null): array
    {
        $now ??= CarbonImmutable::now('UTC');
        $since = $now->subDays(self::WINDOW_DAYS);
        $window = [$since->toDateTimeString(), $now->toDateTimeString()];

        $orders = DB::table('orders')->select('id')
            ->where('status', '<>', 'cancelled')
            ->whereBetween('placed_at', $window)
            ->unionAll(
                DB::table('orders')->select('id')
                    ->where('status', '<>', 'cancelled')
                    ->whereNull('placed_at')
                    ->whereBetween('created_at', $window),
            );

        $pairs = DB::query()->fromSub($orders, 'w')
            ->join('order_items as a', 'a.order_id', '=', 'w.id')
            ->join('order_items as b', static function ($join): void {
                $join->on('b.order_id', '=', 'a.order_id')->on('b.product_id', '<>', 'a.product_id');
            })
            ->join('orders as o', 'o.id', '=', 'w.id')
            // Only products that still exist (the projection's FKs), never a deleted one.
            ->join('products as pa', 'pa.id', '=', 'a.product_id')
            ->join('products as pb', 'pb.id', '=', 'b.product_id')
            ->groupBy('a.product_id', 'b.product_id')
            ->orderBy('a.product_id')
            ->orderBy('b.product_id')
            ->selectRaw('a.product_id as product_id, b.product_id as other_product_id, COUNT(DISTINCT a.order_id) as orders_count, MAX(COALESCE(o.placed_at, o.created_at)) as last_ordered_at')
            ->get();

        $fresh = [];
        foreach ($pairs as $r) {
            $fresh[(int) $r->product_id.':'.(int) $r->other_product_id] = [
                'product_id' => (int) $r->product_id,
                'other_product_id' => (int) $r->other_product_id,
                'orders_count' => (int) $r->orders_count,
                'last_ordered_at' => CarbonImmutable::parse((string) $r->last_ordered_at)->toDateTimeString(),
            ];
        }

        [$upserts, $deletes] = self::diff($fresh);
        $computedAt = $now->toDateTimeString();

        if ($upserts !== [] || $deletes !== []) {
            DB::transaction(static function () use ($upserts, $deletes, $computedAt): void {
                foreach (array_chunk($deletes, self::WRITE_CHUNK) as $chunk) {
                    DB::table('product_copurchases')->where(static function (Builder $q) use ($chunk): void {
                        foreach ($chunk as [$productId, $otherId]) {
                            $q->orWhere(static fn (Builder $p): Builder => $p->where('product_id', $productId)->where('other_product_id', $otherId));
                        }
                    })->delete();
                }
                foreach (array_chunk($upserts, self::WRITE_CHUNK) as $chunk) {
                    DB::table('product_copurchases')->upsert(
                        array_map(static fn (array $row): array => $row + ['computed_at' => $computedAt], $chunk),
                        ['product_id', 'other_product_id'],
                        ['orders_count', 'last_ordered_at', 'computed_at'],
                    );
                }
            });

            ProductCopurchasesRebuilt::dispatch(count($fresh));
        }

        return ['pairs' => count($fresh), 'changed' => count($upserts) + count($deletes), 'since' => $since, 'computed_at' => $now];
    }

    /**
     * @param  array<string, array{product_id: int, other_product_id: int, orders_count: int, last_ordered_at: string}>  $fresh
     * @return array{0: list<array{product_id: int, other_product_id: int, orders_count: int, last_ordered_at: string}>, 1: list<array{0: int, 1: int}>}
     */
    private static function diff(array $fresh): array
    {
        $upserts = [];
        $deletes = [];
        $seen = [];

        foreach (DB::table('product_copurchases')->orderBy('product_id')->orderBy('other_product_id')->cursor() as $row) {
            $key = (int) $row->product_id.':'.(int) $row->other_product_id;
            $new = $fresh[$key] ?? null;
            if ($new === null) {
                $deletes[] = [(int) $row->product_id, (int) $row->other_product_id];

                continue;
            }
            $seen[$key] = true;
            if ((int) $row->orders_count !== $new['orders_count']
                || CarbonImmutable::parse((string) $row->last_ordered_at)->toDateTimeString() !== $new['last_ordered_at']) {
                $upserts[] = $new;
            }
        }

        foreach ($fresh as $key => $new) {
            if (! isset($seen[$key])) {
                $upserts[] = $new;
            }
        }

        return [$upserts, $deletes];
    }
}
