<?php

declare(strict_types=1);

namespace App\Domain\Seo\SearchConsole;

use App\Domain\Seo\Events\SeoPagesStale;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use Throwable;

/**
 * Settings for Google Search Console (PRD S-06, docs/api/seo.md).
 *
 * Stored in `settings` (group `SettingGroup::Seo`), falling back to config/seo.php.
 * The Service Account JSON is encrypted (rule 20) and never leaves this class towards
 * API responses.
 */
final class SearchConsoleSettings
{
    public const string PREFIX = 'seo.search_console.';

    public const string ENABLED = 'seo.search_console.enabled';

    public const string PROPERTY_URL = 'seo.search_console.property_url';

    public const string VERIFICATION_CODE = 'seo.search_console.verification_code';

    public const string SERVICE_ACCOUNT_JSON = 'seo.search_console.service_account_json';

    public const string DEMO_MODE = 'seo.search_console.demo_mode';

    public const array SECRET_KEYS = [self::SERVICE_ACCOUNT_JSON];

    /** The storefront cache tag of `GET /storefront/seo/settings` (docs/api/revalidation.md). */
    public const string STOREFRONT_TAG = 'seo-settings';

    public function isEnabled(): bool
    {
        $val = Setting::get(self::ENABLED);
        if ($val !== null) {
            return (bool) $val;
        }

        return (bool) config('seo.search_console.enabled', false);
    }

    public function propertyUrl(): ?string
    {
        $val = Setting::get(self::PROPERTY_URL);
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }

        $fallback = config('seo.search_console.property_url');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    public function verificationCode(): ?string
    {
        $val = Setting::get(self::VERIFICATION_CODE);
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }

        $fallback = config('seo.search_console.verification_code');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    public function isDemoMode(): bool
    {
        $val = Setting::get(self::DEMO_MODE);
        if ($val !== null) {
            return (bool) $val;
        }

        return (bool) config('seo.search_console.demo_mode', false);
    }

    /**
     * Decrypted Service Account JSON.
     * Only the SearchConsoleClient may read this.
     */
    public function serviceAccountJson(): ?string
    {
        $val = Setting::get(self::SERVICE_ACCOUNT_JSON);
        if (is_string($val) && trim($val) !== '') {
            return trim($val);
        }

        $fallback = config('seo.search_console.service_account_json');

        return is_string($fallback) && trim($fallback) !== '' ? trim($fallback) : null;
    }

    /**
     * Parsed Service Account credentials array.
     *
     * @return array{client_email?: string, private_key?: string, project_id?: string}|null
     */
    public function serviceAccountData(): ?array
    {
        $json = $this->serviceAccountJson();
        if ($json === null) {
            return null;
        }

        try {
            /** @var mixed $decoded */
            $decoded = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (Throwable) {
            return null;
        }
    }

    public function hasCredentials(): bool
    {
        $data = $this->serviceAccountData();

        return $data !== null && ! empty($data['client_email']) && ! empty($data['private_key']);
    }

    /**
     * Safe client email hint for display in the admin UI.
     * E.g. "smart-junior-gsc@...iam.gserviceaccount.com"
     */
    public function clientEmailHint(): ?string
    {
        $data = $this->serviceAccountData();
        if ($data === null || empty($data['client_email'])) {
            return null;
        }

        $email = (string) $data['client_email'];
        $parts = explode('@', $email, 2);
        if (count($parts) === 2 && mb_strlen($parts[0]) > 6) {
            return mb_substr($parts[0], 0, 6).'…@'.$parts[1];
        }

        return $email;
    }

    public function isConnected(): bool
    {
        return $this->isEnabled() && $this->propertyUrl() !== null && $this->hasCredentials();
    }

    /**
     * Update settings.
     *
     * @param array{
     *     enabled?: bool,
     *     property_url?: ?string,
     *     verification_code?: ?string,
     *     service_account_json?: ?string,
     *     demo_mode?: bool
     * } $data
     */
    public function save(array $data, ?int $updatedBy = null): void
    {
        if (array_key_exists('enabled', $data)) {
            Setting::put(self::ENABLED, (bool) $data['enabled'], SettingGroup::Seo, false, $updatedBy);
        }

        if (array_key_exists('property_url', $data)) {
            $url = is_string($data['property_url']) ? trim($data['property_url']) : null;
            Setting::put(self::PROPERTY_URL, $url !== '' ? $url : null, SettingGroup::Seo, false, $updatedBy);
        }

        if (array_key_exists('verification_code', $data)) {
            $code = is_string($data['verification_code']) ? trim($data['verification_code']) : null;
            $code = $code !== '' ? $code : null;
            $before = $this->verificationCode();
            Setting::put(self::VERIFICATION_CODE, $code, SettingGroup::Seo, false, $updatedBy);
            if ($this->verificationCode() !== $before) {
                // The storefront's <head> carries the code (GET /storefront/seo/settings, tag `seo-settings`):
                // purge it now, so "Verify" in Search Console works straight after saving (audit FU-W1).
                SeoPagesStale::dispatch([self::STOREFRONT_TAG]);
            }
        }

        if (array_key_exists('service_account_json', $data)) {
            $json = is_string($data['service_account_json']) ? trim($data['service_account_json']) : null;
            if ($json !== null && $json !== '') {
                // Validate JSON syntax before saving
                json_decode($json, true, 512, JSON_THROW_ON_ERROR);
                Setting::put(self::SERVICE_ACCOUNT_JSON, $json, SettingGroup::Seo, true, $updatedBy);
            } elseif ($json === '') {
                // Empty string means clear credentials
                Setting::query()->where('key', self::SERVICE_ACCOUNT_JSON)->delete();
            }
        }

        if (array_key_exists('demo_mode', $data)) {
            Setting::put(self::DEMO_MODE, (bool) $data['demo_mode'], SettingGroup::Seo, false, $updatedBy);
        }
    }

    /**
     * Clear saved service account credentials.
     */
    public function clearCredentials(?int $updatedBy = null): void
    {
        Setting::query()->where('key', self::SERVICE_ACCOUNT_JSON)->delete();
    }

    /**
     * Safe admin view of Search Console configuration.
     *
     * @return array{
     *     enabled: bool,
     *     property_url: ?string,
     *     verification_code: ?string,
     *     has_credentials: bool,
     *     client_email_hint: ?string,
     *     is_connected: bool,
     *     demo_mode: bool
     * }
     */
    public function adminView(): array
    {
        return [
            'enabled' => $this->isEnabled(),
            'property_url' => $this->propertyUrl(),
            'verification_code' => $this->verificationCode(),
            'has_credentials' => $this->hasCredentials(),
            'client_email_hint' => $this->clientEmailHint(),
            'is_connected' => $this->isConnected(),
            'demo_mode' => $this->isDemoMode(),
        ];
    }
}
