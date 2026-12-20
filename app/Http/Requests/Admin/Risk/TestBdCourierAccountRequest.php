<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Http\Requests\ApiFormRequest;

/**
 * `POST /risk/providers/bdcourier/test` — check a key (the one typed, else the saved one) against
 * BD Courier without saving it. Needs risk.manage_rules.
 */
final class TestBdCourierAccountRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', FraudCheckAccount::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'api_key' => ['sometimes', 'nullable', 'string', 'max:500'],
            'base_url' => ['sometimes', 'nullable', 'url:https', 'max:255'],
        ];
    }

    public function apiKey(): ?string
    {
        $value = $this->validated('api_key');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    public function baseUrl(): ?string
    {
        $value = $this->validated('base_url');

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
