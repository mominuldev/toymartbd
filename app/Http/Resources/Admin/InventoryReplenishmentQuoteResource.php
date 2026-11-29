<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The bulk bar's replenishment plan (Replenishment::quote): each selected variant's need
 * and order quantity at the location, and what every other active location could send.
 * The admin shows these figures and sends them back as a transfer or purchase order body;
 * it never works out a quantity itself (rule 1).
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('InventoryReplenishmentQuote')]
final class InventoryReplenishmentQuoteResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /**
             * The location the variants are short at.
             *
             * @var int
             */
            'location_id' => $this->resource['location_id'],
            /**
             * One line per selected variant, in the order sent. `need`: units that bring a
             * low or out variant back above its reorder point (0 when not short; on available,
             * never on incoming). `incoming`: units on open POs (ordered / partially received)
             * to this location not yet received. `order_quantity`: what a NEW purchase order
             * should bring in — 0 when incoming > 0 and covers the need, else
             * max(0, max(need, reorder quantity) − incoming). `covered_by_incoming`: a PO
             * would be suggested but for the units already on order ("N already on order").
             *
             * @var list<array{variant_id: int, sku: string, on_hand: int, reserved: int, available: int, reorder_point: int, reorder_quantity: int, state: 'low'|'out'|'overstock'|null, need: int, incoming: int, order_quantity: int, covered_by_incoming: bool}>
             */
            'lines' => $this->resource['lines'],
            /**
             * How many of the selected variants are short (need > 0).
             *
             * @var int
             */
            'short' => $this->resource['short'],
            /**
             * Every other active location, best first: most short variants covered in full,
             * then most units, then location order. Per line, `spare` is its available minus
             * its own reorder point and `quantity` = min(need, spare) — a transfer body.
             * `covers_all`: it can cover every short variant in full.
             *
             * @var list<array{location_id: int, code: string, name: string, name_bn: string|null, lines: list<array{variant_id: int, available: int, spare: int, quantity: int}>, units: int, covers: int, covers_all: bool}>
             */
            'sources' => $this->resource['sources'],
            /**
             * The first source that covers every short variant ("Chattogram has stock for all
             * selected"); null when none does or nothing selected is short.
             *
             * @var int|null
             */
            'suggested_source_id' => $this->resource['suggested_source_id'],
        ];
    }
}
