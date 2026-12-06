<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\StoreSettings;

use App\Domain\Invoicing\DTOs\BusinessDetailsData;
use App\Domain\Invoicing\Services\CompanyDetails;
use App\Http\Requests\ApiFormRequest;
use App\Models\Enums\Permission;
use App\Support\PhoneNumber;
use Closure;

/**
 * `PUT /settings/business` — Store settings › Business; needs settings.update. The whole
 * section: a null or empty field removes the saved value. Name, trade licence, BIN and
 * hotline are the same rows `PUT /settings/invoice` writes, so the rules match
 * UpdateInvoiceSettingsRequest's for those fields. The four social profile URLs must be https
 * links on their own platform's host (CompanyDetails::SOCIAL_HOSTS).
 */
final class UpdateBusinessDetailsRequest extends ApiFormRequest
{
    /** A Page username (letters, digits, dots; 5–50) or a numeric Page id. */
    public const string MESSENGER_PATTERN = '/^(?:[A-Za-z0-9.]{5,50}|[0-9]{1,50})$/';

    public function authorize(): bool
    {
        return $this->user()?->can(Permission::SettingsUpdate->value) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name_en' => ['nullable', 'string', 'max:120'],
            'name_bn' => ['nullable', 'string', 'max:120'],
            'trade_licence' => ['nullable', 'string', 'max:64'],
            /** Business Identification Number (NBR), 9 or 13 digits; not otherwise checked. */
            'bin' => ['nullable', 'string', 'max:32', 'regex:/^[0-9-]{5,32}$/'],
            /** As printed, e.g. `09610-123456` — a 09xxx hotline is not a mobile, so rule 30 does not apply. */
            'hotline' => ['nullable', 'string', 'max:32', 'regex:/^\+?[0-9 ()-]{5,32}$/'],
            /** A Bangladeshi mobile, 013–019 only (rule 30); stored and returned as E.164. */
            'whatsapp' => ['nullable', 'string', 'max:32', self::mobileRule()],
            /**
             * The Facebook Page behind the storefront's Messenger link `https://m.me/{messenger}`: its
             * public username (letters, digits and dots, 5–50 characters) or its numeric Page id.
             */
            'messenger' => ['nullable', 'string', 'max:50', 'regex:'.self::MESSENGER_PATTERN],
            /** The shop's Facebook Page or profile: an https link on facebook.com, m.facebook.com or fb.com. */
            'facebook_url' => ['nullable', 'string', 'max:255', self::socialRule('facebook_url')],
            /** The shop's Instagram profile: an https link on instagram.com. */
            'instagram_url' => ['nullable', 'string', 'max:255', self::socialRule('instagram_url')],
            /** The shop's YouTube channel: an https link on youtube.com, m.youtube.com or youtu.be. */
            'youtube_url' => ['nullable', 'string', 'max:255', self::socialRule('youtube_url')],
            /** The shop's TikTok profile: an https link on tiktok.com. */
            'tiktok_url' => ['nullable', 'string', 'max:255', self::socialRule('tiktok_url')],
        ];
    }

    public function toData(): BusinessDetailsData
    {
        $values = [];
        foreach (CompanyDetails::BUSINESS_FIELDS as $field) {
            $value = $this->input($field);
            $values[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }
        $whatsapp = $this->input('whatsapp');
        $phone = is_string($whatsapp) && trim($whatsapp) !== '' ? PhoneNumber::parse($whatsapp) : null;

        $messenger = $this->input('messenger');
        $social = [];
        foreach (array_keys(CompanyDetails::SOCIAL_KEYS) as $field) {
            $value = $this->input($field);
            $social[$field] = is_string($value) && trim($value) !== '' ? trim($value) : null;
        }

        return new BusinessDetailsData($values, $phone?->e164(), is_string($messenger) && trim($messenger) !== '' ? trim($messenger) : null, $social);
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['messenger.regex' => (string) __('store_settings.messenger_invalid')];
    }

    /** True when `$value` is an https URL whose host is one of `$field`'s platform hosts. */
    public static function isSocialUrl(string $field, string $value): bool
    {
        $url = trim($value);
        if (filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        return in_array(strtolower($parts['host'] ?? ''), CompanyDetails::SOCIAL_HOSTS[$field] ?? [], true);
    }

    private static function socialRule(string $field): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($field): void {
            if ($value !== null && (! is_string($value) || ! self::isSocialUrl($field, $value))) {
                $fail((string) __('store_settings.social_url_invalid.'.$field));
            }
        };
    }

    private static function mobileRule(): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_string($value) || ! PhoneNumber::isValid($value))) {
                $fail((string) __('store_settings.whatsapp_invalid'));
            }
        };
    }
}
