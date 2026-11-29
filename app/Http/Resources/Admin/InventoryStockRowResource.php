<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Inventory\Services\Replenishment;
use App\Domain\Inventory\Services\StockOverview;
use App\Domain\Inventory\Services\StockValuation;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One row of the inventory overview: a variant at one location. Every figure is the
 * server's — `available`, `state` and `value` are never derived in the admin.
 *
 * @property ProductVariant $resource
 */
#[SchemaName('InventoryStockRow')]
final class InventoryStockRowResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $variant = $this->resource;
        $onHand = (int) $variant->getAttribute('on_hand');
        $reserved = (int) $variant->getAttribute('reserved');
        $reorderPoint = (int) $variant->getAttribute('reorder_point');
        $reorderQuantity = (int) $variant->getAttribute('reorder_quantity');
        $state = StockOverview::stateOf($onHand, $reserved, $reorderPoint, $reorderQuantity);
        $unitCost = StockValuation::costBasis(self::scalar($variant->getAttribute('avg_cost')), $variant->cost_price->toDecimal());
        $viewCost = InventoryVariantPart::canViewCost($request);
        /** @var list<array{location_id: int, code: string, on_hand: int, available: int, reorder_point: int}> $elsewhere */
        $elsewhere = $variant->getAttribute('elsewhere') ?? [];
        /** @var array{units: int, next_expected: string|null}|null $incoming */
        $incoming = $variant->getAttribute('incoming_open');
        $need = Replenishment::need($onHand - $reserved, $reorderPoint, $reorderQuantity);
        $onOrder = $incoming['units'] ?? 0;

        return [
            'variant_id' => $variant->id,
            'product_id' => $variant->product_id,
            'product_name' => $variant->product->name,
            /** @var string|null */
            'product_name_bn' => $variant->product->name_bn,
            /** @var string|null */
            'variant_name' => $variant->name,
            /** @var string|null */
            'variant_name_bn' => $variant->name_bn,
            'sku' => $variant->sku,
            /** @var string|null */
            'image_url' => InventoryVariantPart::imageUrl($variant),
            /** @var int */
            'on_hand' => $onHand,
            /** @var int */
            'reserved' => $reserved,
            /**
             * on_hand − reserved. May be negative only if the ledger has drifted.
             *
             * @var int
             */
            'available' => $onHand - $reserved,
            /**
             * Units on open purchase orders (ordered or partially received) delivering to this
             * location and not yet received. Display only: never part of on_hand or available,
             * and never sellable.
             *
             * @var int
             */
            'incoming' => $onOrder,
            /**
             * Earliest expected date (Dhaka, Y-m-d) among those open POs; null when none or unset.
             *
             * @var string|null
             */
            'incoming_expected' => $incoming['next_expected'] ?? null,
            /** @var int */
            'reorder_point' => $reorderPoint,
            /**
             * Units a reorder brings in; 0 = not set (the variant is then never overstock).
             *
             * @var int
             */
            'reorder_quantity' => $reorderQuantity,
            /**
             * `out` (available ≤ 0), `low` (0 < available ≤ reorder point), `overstock`
             * (reorder quantity set and available > reorder point + 2 × reorder quantity) or null.
             *
             * @var 'low'|'out'|'overstock'|null
             */
            'state' => $state,
            /**
             * Unit cost basis (weighted-average cost, else current cost price), 4 dp; only with catalog.view_cost.
             *
             * @var string
             */
            'unit_cost' => $this->when($viewCost, $unitCost),
            /**
             * on_hand × unit cost, 2 dp; only with catalog.view_cost.
             *
             * @var string
             */
            'value' => $this->when($viewCost, fn (): string => StockValuation::value($onHand, $unitCost)),
            /**
             * On hand and available at every other active location, in location order
             * (empty while there is only one location).
             *
             * @var list<array{location_id: int, code: string, on_hand: int, available: int}>
             */
            'elsewhere' => array_map(static fn (array $l): array => [
                'location_id' => $l['location_id'],
                'code' => $l['code'],
                'on_hand' => $l['on_hand'],
                'available' => $l['available'],
            ], $elsewhere),
            /**
             * Units that bring a low or out row back above its reorder point (up to reorder
             * point + reorder quantity when one is set, else reorder point + 1); 0 when the
             * row is not short. On available only — incoming does not reduce it.
             *
             * @var int
             */
            'need' => $need,
            /**
             * Units a NEW purchase order should bring in, net of what is already on order
             * here: 0 when `incoming` > 0 and covers the need, else
             * max(0, max(need, reorder quantity) − incoming); 0 when nothing is set.
             *
             * @var int
             */
            'order_quantity' => Replenishment::orderQuantity($need, $reorderQuantity, $onOrder),
            /**
             * True when a purchase order would be suggested but for the units already on open
             * POs to this location — the admin shows "N already on order" instead of Create PO.
             *
             * @var bool
             */
            'covered_by_incoming' => Replenishment::coveredByIncoming($need, $reorderQuantity, $onOrder),
            /**
             * For a low or out-of-stock row: the other location with the most spare units
             * (its available minus its own reorder point, so a transfer never leaves the
             * source short), and `quantity` — the units to suggest, min(need, spare). Null
             * when the row is not short or no other location has spare. Incoming stock is not
             * subtracted: a PO unit is not on the shelf yet.
             *
             * @var array{location_id: int, code: string, available: int, quantity: int}|null
             */
            'transfer_from' => Replenishment::transferSource($need, $elsewhere),
        ];
    }

    private static function scalar(mixed $value): string|int|float|null
    {
        return is_string($value) || is_int($value) || is_float($value) ? $value : null;
    }
}
