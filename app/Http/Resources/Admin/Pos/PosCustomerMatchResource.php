<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Pos;

use App\Domain\Customer\Models\Customer;
use App\Http\Resources\ApiResource;
use App\Support\Money;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A customer search hit at the counter (POS F9): who, their number (masked without
 * customers.view_pii unless the cashier searched that exact number — audit FU-A1), how many orders, and their due (open due, the store limit, what is left).
 *
 * @property array{customer: Customer, open_due: Money, due_limit: Money, due_available: Money, exact?: bool} $resource
 */
#[SchemaName('PosCustomerMatch')]
final class PosCustomerMatchResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $customer = $this->resource['customer'];
        $phone = PosCustomerPhone::for($customer->phone, $request, $this->resource['exact'] ?? false);

        return [
            /** @var int */
            'id' => $customer->id,
            'name' => $customer->name,
            /**
             * 01XXXXXXXXX — only with customers.view_pii, or when the search was this exact
             * number (the cashier typed it). Null otherwise: pick the customer by typing it.
             */
            'phone' => $phone['phone'],
            /** 017****5678, always. */
            'phone_masked' => $phone['phone_masked'],
            /** @var int */
            'orders_count' => $customer->orders_count,
            'open_due' => $this->resource['open_due']->toDecimal(),
            'due_limit' => $this->resource['due_limit']->toDecimal(),
            'due_available' => $this->resource['due_available']->toDecimal(),
        ];
    }
}
