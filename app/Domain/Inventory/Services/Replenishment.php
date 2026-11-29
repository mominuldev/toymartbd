<?php

declare(strict_types=1);

namespace App\Domain\Inventory\Services;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Contracts\IncomingPurchases;
use App\Domain\Inventory\Models\StockLocation;
use Illuminate\Support\Facades\DB;

/**
 * How short a variant is at a location, and which other location can make it up — the
 * "Transfer 4 from Chattogram" suggestion on a stock row, and the inventory list's bulk
 * bar ("Chattogram has stock for all selected", prefilled transfer and purchase order).
 * Read-only: a suggestion, never a reservation. TransferStock re-checks availability at the
 * source against the locked rows (rule 9), so a stale suggestion fails there with a 422.
 *
 * On `available = on_hand − reserved`:
 *   need            units that bring a low or out variant back above its reorder point —
 *                   up to reorder point + reorder quantity when a reorder quantity is set,
 *                   otherwise to reorder point + 1; 0 for a variant that is not short.
 *   spare           what a source can give without going short itself:
 *                   max(0, its available − its own reorder point).
 *   transfer qty    min(need, spare at that source).
 *   incoming        units on open purchase orders (ordered / partially received) to this
 *                   location not yet received — read through IncomingPurchases, which
 *                   Purchasing implements (Inventory never imports Purchasing, deptrac).
 *   order quantity  units a NEW purchase order should bring in (owner decision 2026-11-29:
 *                   never re-order stock that is already coming): 0 when incoming > 0 and
 *                   incoming ≥ need (the open POs already cover it), else
 *                   max(0, max(need, reorder quantity) − incoming) — the reorder batch, or the
 *                   need when larger, less what is on order. 0 when nothing is set.
 *
 * Transfers deliberately ignore incoming: a PO unit is not on the shelf yet, so it cannot be
 * picked for an order that is waiting now, and the supplier may deliver late or short. Need
 * and the transfer suggestion stay on `available`; only the purchase-order quantity nets off
 * what is already coming. Nothing here touches on_hand, reserved, available or the state.
 */
final class Replenishment
{
    public function __construct(private readonly IncomingPurchases $incoming) {}

    public static function need(int $available, int $reorderPoint, int $reorderQuantity): int
    {
        if ($available > 0 && $available > $reorderPoint) {
            return 0;
        }

        $target = $reorderQuantity > 0 ? $reorderPoint + $reorderQuantity : $reorderPoint + 1;

        return max(0, $target - $available);
    }

    public static function spare(int $available, int $reorderPoint): int
    {
        return max(0, $available - $reorderPoint);
    }

    public static function orderQuantity(int $need, int $reorderQuantity, int $incoming = 0): int
    {
        if ($incoming > 0 && $incoming >= $need) {
            return 0;
        }

        return max(0, max($need, $reorderQuantity) - max(0, $incoming));
    }

    /**
     * True when a purchase order would be suggested but for the units already on order — the
     * admin's "N already on order" in place of Create PO.
     */
    public static function coveredByIncoming(int $need, int $reorderQuantity, int $incoming): bool
    {
        return $incoming > 0 && self::orderQuantity($need, $reorderQuantity) > 0 && self::orderQuantity($need, $reorderQuantity, $incoming) === 0;
    }

    /**
     * A stock row's transfer source: the other location with the most spare units, first in
     * location order on a tie; null when the row is not short or nobody has spare.
     *
     * @param  list<array{location_id: int, code: string, on_hand: int, available: int, reorder_point: int}>  $elsewhere
     * @return array{location_id: int, code: string, available: int, quantity: int}|null
     */
    public static function transferSource(int $need, array $elsewhere): ?array
    {
        if ($need <= 0) {
            return null;
        }

        $best = null;
        $bestSpare = 0;
        foreach ($elsewhere as $location) {
            $spare = self::spare($location['available'], $location['reorder_point']);
            if ($spare > $bestSpare) {
                $bestSpare = $spare;
                $best = $location;
            }
        }

        return $best === null ? null : [
            'location_id' => $best['location_id'],
            'code' => $best['code'],
            'available' => $best['available'],
            'quantity' => min($need, $bestSpare),
        ];
    }

    /**
     * The bulk bar's plan for several variants at one location: each variant's need, units
     * already on order there, the order quantity net of them, and for every other active location what it could send. Sources are
     * ordered by how many short variants they cover in full, then by units, then location
     * order; `suggested_source_id` is the first that covers every short variant.
     *
     * @param  list<int>  $variantIds
     * @return array{
     *     location_id: int,
     *     lines: list<array{variant_id: int, sku: string, on_hand: int, reserved: int, available: int, reorder_point: int, reorder_quantity: int, state: string|null, need: int, incoming: int, order_quantity: int, covered_by_incoming: bool}>,
     *     short: int,
     *     sources: list<array{location_id: int, code: string, name: string, name_bn: string|null, lines: list<array{variant_id: int, available: int, spare: int, quantity: int}>, units: int, covers: int, covers_all: bool}>,
     *     suggested_source_id: int|null
     * }
     */
    public function quote(int $locationId, array $variantIds): array
    {
        $levels = [];
        DB::table('stock_levels')
            ->whereIn('variant_id', $variantIds)
            ->get(['variant_id', 'location_id', 'on_hand', 'reserved', 'reorder_point', 'reorder_quantity'])
            ->each(static function (object $row) use (&$levels): void {
                $levels[(int) $row->variant_id][(int) $row->location_id] = [
                    'on_hand' => (int) $row->on_hand,
                    'reserved' => (int) $row->reserved,
                    'reorder_point' => (int) $row->reorder_point,
                    'reorder_quantity' => (int) $row->reorder_quantity,
                ];
            });
        $zero = ['on_hand' => 0, 'reserved' => 0, 'reorder_point' => 0, 'reorder_quantity' => 0];

        /** @var array<int, string> $skus */
        $skus = ProductVariant::query()->whereIn('id', $variantIds)->pluck('sku', 'id')->all();

        $incoming = $this->incoming->forVariants($variantIds, $locationId);

        $lines = [];
        $needs = [];
        foreach ($variantIds as $variantId) {
            $level = $levels[$variantId][$locationId] ?? $zero;
            $available = $level['on_hand'] - $level['reserved'];
            $need = self::need($available, $level['reorder_point'], $level['reorder_quantity']);
            $needs[$variantId] = $need;
            $onOrder = $incoming[$variantId]['units'] ?? 0;
            $lines[] = [
                'variant_id' => $variantId,
                'sku' => (string) ($skus[$variantId] ?? ''),
                'on_hand' => $level['on_hand'],
                'reserved' => $level['reserved'],
                'available' => $available,
                'reorder_point' => $level['reorder_point'],
                'reorder_quantity' => $level['reorder_quantity'],
                'state' => StockOverview::stateOf($level['on_hand'], $level['reserved'], $level['reorder_point'], $level['reorder_quantity']),
                'need' => $need,
                'incoming' => $onOrder,
                'order_quantity' => self::orderQuantity($need, $level['reorder_quantity'], $onOrder),
                'covered_by_incoming' => self::coveredByIncoming($need, $level['reorder_quantity'], $onOrder),
            ];
        }
        $short = count(array_filter($needs, static fn (int $n): bool => $n > 0));

        $others = StockLocation::query()->where('is_active', true)->whereKeyNot($locationId)
            ->orderByDesc('is_default')->orderBy('id')->get(['id', 'code', 'name', 'name_bn']);

        $sources = [];
        foreach ($others->values() as $position => $location) {
            $sourceLines = [];
            $units = 0;
            $covers = 0;
            foreach ($variantIds as $variantId) {
                $level = $levels[$variantId][$location->id] ?? $zero;
                $available = $level['on_hand'] - $level['reserved'];
                $spare = self::spare($available, $level['reorder_point']);
                $quantity = min($needs[$variantId], $spare);
                $units += $quantity;
                if ($needs[$variantId] > 0 && $quantity >= $needs[$variantId]) {
                    $covers++;
                }
                $sourceLines[] = ['variant_id' => $variantId, 'available' => $available, 'spare' => $spare, 'quantity' => $quantity];
            }
            $sources[] = [
                'location_id' => $location->id,
                'code' => $location->code,
                'name' => $location->name,
                'name_bn' => $location->name_bn,
                'lines' => $sourceLines,
                'units' => $units,
                'covers' => $covers,
                'covers_all' => $short > 0 && $covers === $short,
                'position' => $position,
            ];
        }

        usort($sources, static fn (array $a, array $b): int => [$b['covers'], $b['units'], $a['position']] <=> [$a['covers'], $a['units'], $b['position']]);
        $suggested = null;
        foreach ($sources as $source) {
            if ($source['covers_all']) {
                $suggested = $source['location_id'];
                break;
            }
        }

        return [
            'location_id' => $locationId,
            'lines' => $lines,
            'short' => $short,
            'sources' => array_map(static function (array $source): array {
                unset($source['position']);

                return $source;
            }, $sources),
            'suggested_source_id' => $suggested,
        ];
    }
}
