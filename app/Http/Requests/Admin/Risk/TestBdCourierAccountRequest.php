<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Risk;

use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Services\BdCourierAccount;
use App\Http\Requests\ApiFormRequest;
use Closure;
use Illuminate\Validation\Validator;

/**
 * `POST /risk/providers/bdcourier/test` — check a key (the one typed, else the saved one) against
 * BD Courier without saving it. Needs risk.manage_rules. The address must be BD Courier's own
 * host, and testing another address than the saved one needs the key typed (audit FU-R1).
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
            // A blank address here means "the saved one", not the default.
            if (is_string($url) && trim($url) !== '' && $account->isConnected() && $account->changesBaseUrl($url)) {
                $validator->errors()->add('api_key', (string) __('risk.bdcourier_key_for_new_url'));
            }
        }];
    }
}
