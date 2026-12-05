<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Seo;

use App\Domain\Seo\Models\SeoMeta;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Validation\Validator;
use Throwable;

/** `PUT /seo/search-console/settings` — needs seo.manage. */
final class UpdateSearchConsoleSettingsRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', SeoMeta::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'enabled' => ['nullable', 'boolean'],
            'property_url' => ['nullable', 'string', 'max:255'],
            'verification_code' => ['nullable', 'string', 'max:255'],
            'service_account_json' => ['nullable', 'string'],
            'demo_mode' => ['nullable', 'boolean'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $v): void {
            $json = $this->input('service_account_json');
            if (is_string($json) && trim($json) !== '') {
                try {
                    $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                    if (! is_array($decoded)) {
                        $v->errors()->add('service_account_json', 'Service account JSON must be a valid JSON object.');
                    }
                } catch (Throwable) {
                    $v->errors()->add('service_account_json', 'Invalid JSON syntax.');
                }
            }
        });
    }
}
