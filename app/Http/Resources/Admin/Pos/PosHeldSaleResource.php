<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Pos;

use App\Domain\Pos\Models\PosHeldSale;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A parked cart: what to put back on the register (lines, coupon, the phone in the national
 * form the cashier typed — masked in the list without customers.view_pii — the customer's name). No prices — resuming re-quotes.
 *
 * @property PosHeldSale $resource
 */
#[SchemaName('PosHeldSale')]
final class PosHeldSaleResource extends ApiResource
{
    /** Hold and resume return the full number: the cashier typed it, and the sale needs it (audit FU-A1). */
    public bool $revealPhone = false;

    public static function forRegister(PosHeldSale $hold): self
    {
        $resource = new self($hold);
        $resource->revealPhone = true;

        return $resource;
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $hold = $this->resource;
        $lines = [];
        foreach ($hold->lineMap() as $variantId => $quantity) {
            $lines[] = ['variant_id' => $variantId, 'quantity' => $quantity];
        }
        $phone = PosCustomerPhone::for($hold->customer_phone, $request, $this->revealPhone);

        return [
            /** @var int */
            'id' => $hold->id,
            /** @var string|null */
            'label' => $hold->label,
            /** @var list<array{variant_id: int, quantity: int}> */
            'lines' => $lines,
            /** @var int */
            'item_count' => array_sum($hold->lineMap()),
            /** @var string|null */
            'coupon_code' => $hold->coupon_code,
            /**
             * 01XXXXXXXXX. In the list only with customers.view_pii; holding and resuming
             * always return it — the register rings the sale up with it.
             *
             * @var string|null
             */
            'customer_phone' => $phone['phone'],
            /**
             * 017****5678; null when the cart has no customer.
             *
             * @var string|null
             */
            'customer_phone_masked' => $hold->customer_phone === null ? null : $phone['phone_masked'],
            /** @var string|null */
            'customer_name' => $hold->customer_name,
            /** @var string|null */
            'held_at' => $hold->created_at?->toIso8601String(),
            /** @var string|null */
            'resumed_at' => $hold->resumed_at?->toIso8601String(),
        ];
    }
}
