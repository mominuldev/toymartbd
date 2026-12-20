<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Risk\Models\FraudCheckLookup;
use App\Http\Requests\ApiFormRequest;
use App\Http\Requests\Storefront\Account\PhoneRule;
use App\Support\PhoneNumber;

/**
 * `GET /risk/fraud-check?phone=…&refresh=1` — BD Courier's record of a phone (Create order, Phone
 * lookup). A Bangladesh mobile number in any accepted spelling (rule 30); `refresh` skips the
 * 24-hour cache (a billed call). Needs risk.view.
 */
final class CourierFraudCheckRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', FraudCheckLookup::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'phone' => ['required', 'string', 'max:32', PhoneRule::make()],
            'refresh' => ['sometimes', 'boolean'],
        ];
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse((string) $this->validated('phone'));
    }

    public function refresh(): bool
    {
        return $this->boolean('refresh');
    }
}
