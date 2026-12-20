<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Order;

use App\Domain\Ordering\Models\Order;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * `GET /orders/{order}/label` and `POST /orders/bulk/labels` — the courier parcel label PDF
 * (owner request 2026-12-19). Needs orders.view AND customers.view_pii: the label carries the
 * full phone and street address the courier needs (rule 20). `locale` picks the caption
 * language (default: Settings › Invoices, receipts & labels › Courier labels).
 */
final class OrderLabelsRequest extends ApiFormRequest
{
    public const int MAX_ORDERS = 100;

    public function authorize(): bool
    {
        return $this->user()?->can('printLabels', Order::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'order_ids' => [$this->route('order') === null ? 'required' : 'prohibited', 'array', 'min:1', 'max:'.self::MAX_ORDERS],
            'order_ids.*' => ['required', 'integer', 'min:1', 'distinct'],
            'locale' => ['nullable', 'string', Rule::in(['en', 'bn'])],
        ];
    }

    /** @return list<int> */
    public function orderIds(): array
    {
        /** @var list<int|string> $ids */
        $ids = array_values((array) $this->input('order_ids', []));

        return array_map(intval(...), $ids);
    }

    public function labelLocale(): ?string
    {
        $locale = $this->input('locale');

        return in_array($locale, ['en', 'bn'], true) ? $locale : null;
    }
}
