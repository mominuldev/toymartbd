<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Purchasing\DTOs\ReceiptQuote;
use App\Domain\Purchasing\DTOs\ReceiptQuoteLine;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The receive dialog's preview: every figure the receipt would write, computed by the
 * same ReceiptCalculator (rule 1). Needs purchasing.receive. The extra costs the receiver
 * typed (freight, labour, customs, other, `landed_total`) are echoed; everything priced from
 * the PO's unit costs or the moving-average cost — goods value, what is owed, each line's
 * unit/landed/average cost — only with catalog.view_cost, as on the saved receipt (audit FU-A2).
 * Without it `cost_visible` is false and those fields are null. The inventory_staff role holds
 * catalog.view_cost for this.
 *
 * @property ReceiptQuote $resource
 */
#[SchemaName('PurchaseReceiptQuote')]
final class ReceiptQuoteResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $quote = $this->resource;
        $viewCost = InventoryVariantPart::canViewCost($request);
        $cost = static fn (?string $value): ?string => $viewCost ? $value : null;

        return [
            'location_id' => $quote->locationId,
            /** @var 'value'|'quantity'|'weight' */
            'apportion_method' => $quote->method->value,
            'units' => $quote->units(),
            /** Whether this user holds catalog.view_cost; without it every PO-cost figure is null. */
            'cost_visible' => $viewCost,
            /** @var string|null */
            'goods_value' => $cost($quote->goodsValue()->toDecimal()),
            'freight' => $quote->freight->toDecimal(),
            'labour_cost' => $quote->labourCost->toDecimal(),
            'customs_duty' => $quote->customsDuty->toDecimal(),
            'other_cost' => $quote->otherCost->toDecimal(),
            'landed_total' => $quote->landedTotal()->toDecimal(),
            /**
             * What the supplier is owed for this delivery.
             *
             * @var string|null
             */
            'payable_amount' => $cost($quote->payableAmount()->toDecimal()),
            /** @var list<array{purchase_item_id: int, variant_id: int, quantity: int, quantity_outstanding_after: int, unit_cost: string|null, line_value: string|null, allocated_cost: string|null, landed_unit_cost: string|null, on_hand: int, avg_cost_before: string|null, avg_cost_after: string|null}> */
            'lines' => array_map(static fn (ReceiptQuoteLine $line): array => [
                'purchase_item_id' => $line->purchaseItemId,
                'variant_id' => $line->variantId,
                'quantity' => $line->quantity,
                'quantity_outstanding_after' => $line->quantityOutstandingAfter(),
                'unit_cost' => $cost($line->unitCost),
                'line_value' => $cost($line->lineValue->toDecimal()),
                'allocated_cost' => $cost($line->allocatedCost->toDecimal()),
                'landed_unit_cost' => $cost($line->landedUnitCost),
                'on_hand' => $line->onHand,
                'avg_cost_before' => $cost($line->avgCostBefore),
                'avg_cost_after' => $cost($line->avgCostAfter),
            ], $quote->lines),
        ];
    }
}
