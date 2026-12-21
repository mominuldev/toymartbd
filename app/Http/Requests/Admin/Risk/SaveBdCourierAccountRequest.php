<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Services\BdCourierAccount;
use App\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Validation\Validator;

/**
 * `PUT /risk/providers/bdcourier` — save the BD Courier API key and base URL (Risk rules page).
 * The key is required only when none is saved yet; a blank key keeps the saved one — unless the
 * base URL changes, which needs the key typed again. The base URL must be https on BD Courier's
 * own host (`risk.bdcourier.allowed_hosts`, audit FU-R1). Needs risk.manage_rules.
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
            'base_url' => ['sometimes', 'nullable', 'url:https', 'max:255', self::allowedHost(...)],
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

    /**
     * Only BD Courier's own host (`risk.bdcourier.allowed_hosts`): the saved key and every
     * looked-up phone go to this address (audit FU-R1).
     */
    private static function allowedHost(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_string($value) && trim($value) !== '' && ! BdCourierAccount::isAllowedBaseUrl($value)) {
            $fail((string) __('risk.bdcourier_host', ['hosts' => implode(', ', BdCourierAccount::allowedHosts())]));
        }
    }

    /**
     * A new address needs the key typed again: the saved key goes only where it was saved to
     * (audit FU-R1).
     *
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if ($validator->errors()->has('base_url') || $validator->errors()->has('api_key') || ! $this->has('base_url')) {
                return;
            }
            $key = $this->input('api_key');
            if (is_string($key) && trim($key) !== '') {
                return;
            }
            $account = app(BdCourierAccount::class);
            $url = $this->input('base_url');
            if ($account->isConnected() && $account->changesBaseUrl(is_string($url) ? $url : null)) {
                $validator->errors()->add('api_key', (string) __('risk.bdcourier_key_for_new_url'));
            }
        }];
    }
}
