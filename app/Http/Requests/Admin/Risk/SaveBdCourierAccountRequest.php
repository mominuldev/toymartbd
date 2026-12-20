<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Services\BdCourierAccount;
use App\Http\Requests\ApiFormRequest;

/**
 * `PUT /risk/providers/bdcourier` — save the BD Courier API key and base URL (Risk rules page).
 * The key is required only when none is saved yet; a blank key keeps the saved one. The base URL
 * must be https. Needs risk.manage_rules.
 */
final class SaveBdCourierAccountRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('update', FraudCheckAccount::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'api_key' => [app(BdCourierAccount::class)->isConnected() ? 'nullable' : 'required', 'string', 'max:500'],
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
