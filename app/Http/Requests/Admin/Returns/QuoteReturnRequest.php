<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Returns;

use App\Domain\Ordering\Models\OrderReturn;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /orders/{order}/returns/quote` — what a return of these units would refund. Needs
 * returns.manage (the same people who can open one); the amounts need refunds.view too.
 * An empty `items` list is allowed: it quotes the delivery charge alone.
 */
final class QuoteReturnRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', OrderReturn::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array', 'max:100'],
            'items.*.order_item_id' => ['required', 'integer', 'min:1', 'distinct'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:10000'],
            /** Also refund the delivery charge (at most once per order). */
            'refund_shipping' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<int, int> order item id → quantity */
    public function lines(): array
    {
        $lines = [];
        foreach ((array) $this->input('items', []) as $row) {
            if (is_array($row)) {
                $lines[(int) $row['order_item_id']] = (int) $row['quantity'];
            }
        }

        return $lines;
    }
}
