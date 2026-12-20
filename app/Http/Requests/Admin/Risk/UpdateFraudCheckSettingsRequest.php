<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Http\Requests\ApiFormRequest;

/**
 * `PUT /risk/fraud-check/settings` — `use_courier_checks`: when BD Courier gives no answer (plan
 * limit reached, down, key refused or missing), show the connected couriers' own official
 * checks instead. Needs risk.manage_rules.
 */
final class UpdateFraudCheckSettingsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', FraudCheckAccount::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['use_courier_checks' => ['required', 'boolean']];
    }

    public function useCourierChecks(): bool
    {
        return $this->boolean('use_courier_checks');
    }
}
