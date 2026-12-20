<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Ordering\Models\Order;
use App\Http\Requests\ApiFormRequest;

/**
 * `GET /orders/{order}/fraud-check?refresh=1` — BD Courier's record of this order's phone (the
 * order detail panel). Needs orders.view on the order; `refresh` skips the 24-hour cache.
 */
final class OrderFraudCheckRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && ($this->user()?->can('view', $order) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['refresh' => ['sometimes', 'boolean']];
    }

    public function refresh(): bool
    {
        return $this->boolean('refresh');
    }
}
