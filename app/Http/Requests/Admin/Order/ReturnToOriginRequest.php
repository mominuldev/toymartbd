<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Order;

use App\Domain\Fulfilment\Enums\FailedDeliveryReason;
use App\Domain\Ordering\Actions\RecordReturnToOrigin;
use App\Domain\Ordering\Models\Order;
use App\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Closure;
use Illuminate\Validation\Rule;

/**
 * `POST /orders/{order}/return-to-origin` — staff record that a shipped parcel failed
 * delivery and came back to the shop. Moves stock (restock) and money (COD cancelled, a
 * courier's return charge), so it needs orders.update + shipments.book, like manual fulfilment.
 *
 * `return_charge` (owner decision 2026-11-29) is what the courier charged for bringing the
 * parcel back, as staff read it off the courier's bill. Booked as `courier_return_charge` on an
 * order shipped outside the system; refused (422) when a courier shipment's rate card already
 * sets the charge. The server decides everything else (rule 1).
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
            /**
             * The courier's return charge in taka as a decimal string (e.g. "60.00"), 0–5000.
             * Only where the order has no courier shipment whose rate card sets one
             * (`accepts_return_charge` on the order); 0 or absent books nothing.
             */
            'return_charge' => ['nullable', 'string', 'regex:/^\d{1,4}(\.\d{1,2})?$/', static function (string $attribute, mixed $value, Closure $fail): void {
                if (is_string($value) && preg_match('/^\d{1,4}(\.\d{1,2})?$/', $value) === 1 && Money::of($value)->greaterThan(Money::of(RecordReturnToOrigin::RETURN_CHARGE_MAX))) {
                    $fail(__('orders.rto.return_charge_max', ['max' => RecordReturnToOrigin::RETURN_CHARGE_MAX]));
                }
            }],
        ];
    }

    public function reason(): FailedDeliveryReason
    {
        return FailedDeliveryReason::from((string) $this->input('reason'));
    }

    public function returnCharge(): ?Money
    {
        $charge = $this->input('return_charge');

        return is_string($charge) && $charge !== '' ? Money::of($charge) : null;
    }

    public function note(): ?string
    {
        $note = $this->input('note');

        return is_string($note) && trim($note) !== '' ? trim($note) : null;
    }
}
