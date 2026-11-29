<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Order;

use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Ordering\Actions\RecordReturnToOrigin;
use App\Domain\Ordering\Models\Order;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /orders/{order}/return-to-origin` — staff record that a shipped parcel failed
 * delivery and came back to the shop. Moves stock (restock) and money (COD cancelled, a
 * courier's return charge), so it needs orders.update + shipments.book, like manual fulfilment.
 */
final class ReturnToOriginRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $order = $this->route('order');

        return $order instanceof Order && ($this->user()?->can('returnToOrigin', $order) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Why delivery failed — a fixed code; each screen shows its own language's label. */
            'reason' => ['required', 'string', Rule::enum(FailedDeliveryReason::class)],
            /** Shown on the order's activity timeline next to the change. */
            'note' => ['nullable', 'string', 'max:'.RecordReturnToOrigin::NOTE_MAX],
        ];
    }

    public function reason(): FailedDeliveryReason
    {
        return FailedDeliveryReason::from((string) $this->input('reason'));
    }

    public function note(): ?string
    {
        $note = $this->input('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
