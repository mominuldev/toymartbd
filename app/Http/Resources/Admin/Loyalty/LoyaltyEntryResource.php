<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Loyalty;

use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One points ledger row (Figma B · 51 ledger, B · 49 "Recent activity"). Append-only: a
 * correction is a new row.
 *
 * @property LoyaltyTransaction $resource
 */
#[SchemaName('LoyaltyEntry')]
final class LoyaltyEntryResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource;

        return [
            'id' => $row->id,
            /** @var 'earned'|'bonus'|'adjusted'|'reversed' */
            'type' => $row->type->value,
            /** Signed: + credit, − debit. */
            'points' => $row->points,
            /** The member's balance once this row applied. */
            'balance_after' => $row->balance_after,
            /** Goods value toward the tier, e.g. `6000.00` (negative on a reversal). */
            'basis_amount' => $row->basis_amount->toDecimal(),
            /** order | refund | return | adjustment | first_order_bonus */
            'source_type' => $row->source_type,
            'order' => $row->order_id === null ? null : ['id' => $row->order_id, 'number' => $row->order?->number],
            'tier_code' => $row->tier_code,
            /** e.g. `2.00` */
            'multiplier' => $row->multiplier,
            /** @var 'goodwill_late_delivery'|'goodwill_damaged_item'|'goodwill_complaint'|'missing_points'|'correction'|'abuse'|'other'|null */
            'reason' => $row->reason?->value,
            /** Staff-only note. */
            'note' => $row->note,
            'created_by' => $row->created_by === null ? null : ['id' => $row->created_by, 'name' => $row->creator?->name],
            'customer' => ['id' => $row->customer_id, 'name' => $row->customer->name],
            /** Dhaka date. */
            'occurred_on' => $row->occurred_on->format('Y-m-d'),
            'created_at' => $row->created_at?->toIso8601String(),
        ];
    }
}
