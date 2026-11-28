<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Loyalty;

use App\Domain\Loyalty\Enums\AdjustmentDirection;
use App\Domain\Loyalty\Enums\AdjustmentReason;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Rule;

/**
 * `POST /customers/{customer}/loyalty/adjustments` — add or deduct points (Figma B · 51); needs
 * loyalty.adjust. Above the program's limit only the owner may adjust (checked by the Action).
 */
final class AdjustLoyaltyPointsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('adjust', LoyaltyAccount::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'direction' => ['required', 'string', Rule::in(AdjustmentDirection::values())],
            /** Whole points, e.g. `200`. */
            'points' => ['required', 'integer', 'min:1', 'max:1000000'],
            /** A code from the fixed list. */
            'reason' => ['required', 'string', Rule::in(AdjustmentReason::values())],
            /** Staff only — never shown to the customer. */
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function direction(): AdjustmentDirection
    {
        return AdjustmentDirection::from($this->string('direction')->toString());
    }

    public function reason(): AdjustmentReason
    {
        return AdjustmentReason::from($this->string('reason')->toString());
    }

    public function points(): int
    {
        return $this->integer('points');
    }

    public function note(): ?string
    {
        $note = $this->input('note');

        return is_string($note) ? $note : null;
    }
}
