<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Purchasing;

use App\Domain\Purchasing\Models\SupplierPayment;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /suppliers/{supplier}/payments/{payment}/reverse` — `reason` (required, 3–500
 * characters; kept on the reversal and in the audit row). Needs
 * finance.record_supplier_payments and an `Idempotency-Key`.
 */
final class ReverseSupplierPaymentRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $payment = $this->route('payment');

        return $payment instanceof SupplierPayment && ($this->user()?->can('reverse', $payment) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Why the payment is being reversed (3–500 characters). */
            'reason' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    public function reason(): string
    {
        return trim((string) $this->validated('reason'));
    }
}
