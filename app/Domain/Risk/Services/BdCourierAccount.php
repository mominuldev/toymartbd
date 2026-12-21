<?php

declare(strict_types=1);

namespace App\Domain\Risk\Services;

use App\Domain\Risk\Models\FraudCheckAccount;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Http\Client\PendingRequest;
use Throwable;

/**
 * The shop's BD Courier account (DATABASE-DESIGN §3.6): the saved key, a masked description of
 * it, and "Test connection". The key is never returned, logged or audited — only its last four
 * characters are shown (rule 20). Saving and removing are Actions (SaveBdCourierAccount,
 * RemoveBdCourierAccount). `test()` makes external calls: never inside a transaction (rule 4).
 */
final readonly class BdCourierAccount
{
    public const string CODE = 'bdcourier';

    public function __construct(private Http $http) {}

    public function account(): ?FraudCheckAccount
    {
        return FraudCheckAccount::query()->where('code', self::CODE)->first();
    }

    public function isConnected(): bool
    {
        return $this->apiKey() !== '';
    }

    public function apiKey(): string
    {
        return $this->account()?->apiKey() ?? '';
    }

    /**
     * Where calls go: the saved base URL, else the default. A saved URL on a host that is not
     * allowed (one saved before the allowlist, or a host since removed from it) is never used —
     * the key and phones go only to BD Courier (audit FU-R1).
     */
    public function baseUrl(): string
    {
        $saved = self::normaliseBaseUrl($this->account()?->baseUrl());

        return $saved !== null && self::isAllowedBaseUrl($saved) ? $saved : self::defaultBaseUrl();
    }

    /**
     * The hosts a base URL may point at: `risk.bdcourier.allowed_hosts` plus the default base
     * URL's own host, lower-cased.
     *
     * @return list<string>
     */
    public static function allowedHosts(): array
    {
        $hosts = [];
        foreach ((array) config('risk.bdcourier.allowed_hosts', []) as $host) {
            if (is_string($host) && trim($host) !== '') {
                $hosts[] = mb_strtolower(trim($host));
            }
        }
        $default = parse_url(self::defaultBaseUrl(), PHP_URL_HOST);
        if (is_string($default) && $default !== '') {
            $hosts[] = mb_strtolower($default);
        }

        return array_values(array_unique($hosts));
    }

    /**
     * An https URL on an allowed host, with no user info and no port other than 443. Anything
     * else could send the saved key and customers' phones to someone else, or reach an internal
     * host (audit FU-R1).
     */
    public static function isAllowedBaseUrl(?string $url): bool
    {
        $url = self::normaliseBaseUrl($url);
        if ($url === null) {
            return false;
        }
        $parts = parse_url($url);
        if (! is_array($parts) || mb_strtolower($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }
        if (isset($parts['port']) && $parts['port'] !== 443) {
            return false;
        }

        return in_array(mb_strtolower($parts['host'] ?? ''), self::allowedHosts(), true);
    }

    /** True when `$url` (null = the default) is not where calls go today. */
    public function changesBaseUrl(?string $url): bool
    {
        $next = self::normaliseBaseUrl($url) ?? self::defaultBaseUrl();

        return mb_strtolower($next) !== mb_strtolower($this->baseUrl());
    }

    public static function defaultBaseUrl(): string
    {
        return (string) config('risk.bdcourier.base_url');
    }

    /**
     * The API root, even when an endpoint was pasted in its place
     * (`https://api.bdcourier.com/courier-check` → `https://api.bdcourier.com`).
     */
    public static function normaliseBaseUrl(?string $url): ?string
    {
        $url = rtrim(trim((string) $url), '/');
        $url = (string) preg_replace('#/(courier-check|check-connection|my-plan)$#i', '', $url);

        return $url === '' ? null : $url;
    }

    /** @return array{connected: bool, key_hint: string|null, base_url: string|null, default_base_url: string, updated_at: string|null} */
    public function describe(): array
    {
        $account = $this->account();
        $key = $account?->apiKey() ?? '';

        return [
            'connected' => $key !== '',
            'key_hint' => $key === '' ? null : '••••'.mb_substr($key, -4),
            'base_url' => $account?->baseUrl(),
            'default_base_url' => self::defaultBaseUrl(),
            'updated_at' => $key === '' ? null : $account?->updated_at?->toIso8601String(),
        ];
    }

    /**
     * `GET /check-connection`, then `GET /my-plan` for the plan and usage (a failing plan call
     * does not fail the test). Uses the key given, else the saved one; nothing is stored.
     *
     * @return array{ok: bool, reason: string|null, plan: array{active: bool, name: string|null, calls_used: int|null, call_limit: int|null, calls_left: int|null, expires_at: string|null}|null}
     */
    public function test(?string $apiKey = null, ?string $baseUrl = null): array
    {
        $typed = $apiKey !== null && trim($apiKey) !== '';
        $key = $typed ? trim($apiKey) : $this->apiKey();
        // The saved key goes only where it is used today: testing another address needs the key
        // typed again (audit FU-R1).
        if ($key === '' || (! $typed && self::normaliseBaseUrl($baseUrl) !== null && $this->changesBaseUrl($baseUrl))) {
            return ['ok' => false, 'reason' => 'no_key', 'plan' => null];
        }

        $base = self::normaliseBaseUrl($baseUrl) ?? $this->baseUrl();
        // The request validates this too; a caller outside HTTP gets the same guard (FU-R1).
        if (! self::isAllowedBaseUrl($base)) {
            return ['ok' => false, 'reason' => 'provider_error', 'plan' => null];
        }
        $client = fn (): PendingRequest => $this->http->baseUrl($base)->withToken($key)->acceptJson()->timeout((int) config('risk.bdcourier.timeout', 10));

        try {
            $response = $client()->get('/check-connection');
        } catch (Throwable) {
            return ['ok' => false, 'reason' => 'unreachable', 'plan' => null];
        }

        if (BdCourierClient::isLimitReached($response->status(), $response->json())) {
            return ['ok' => false, 'reason' => 'limit_reached', 'plan' => $this->plan($client())];
        }
        if (in_array($response->status(), [401, 403], true)) {
            return ['ok' => false, 'reason' => 'credentials_rejected', 'plan' => null];
        }
        if (! $response->successful() || $response->json('status') !== 'success' || $response->json('data.authenticated') === false) {
            return ['ok' => false, 'reason' => 'provider_error', 'plan' => null];
        }

        return ['ok' => true, 'reason' => null, 'plan' => $this->plan($client())];
    }

    /** @return array{active: bool, name: string|null, calls_used: int|null, call_limit: int|null, calls_left: int|null, expires_at: string|null}|null */
    private function plan(PendingRequest $client): ?array
    {
        try {
            $response = $client->get('/my-plan');
        } catch (Throwable) {
            return null;
        }

        $plan = $response->json('data');
        if (! $response->successful() || $response->json('status') !== 'success' || ! is_array($plan)) {
            return null;
        }

        // Free plans count api_calls / call_limit; paid plans paid_calls / paid_limit.
        $free = ($plan['is_free'] ?? null) === true || ($plan['plan_type'] ?? null) === 'free';
        [$used, $limit, $left] = $free
            ? [$plan['api_calls'] ?? null, $plan['call_limit'] ?? null, $plan['remaining_free_calls'] ?? null]
            : [$plan['paid_calls'] ?? null, $plan['paid_limit'] ?? null, $plan['remaining_paid_calls'] ?? null];
        $int = static fn (mixed $v): ?int => is_numeric($v) ? (int) $v : null;
        $used = $int($used);
        $limit = $int($limit);
        $left = $int($left) ?? ($used !== null && $limit !== null ? max(0, $limit - $used) : null);
        $expires = $plan['expires_at'] ?? null;

        return [
            // My Plan answers `has_subscription: false, status: inactive` for a key with no plan
            // (app.courier.com.bd/api, read 2026-12-19): such a key connects but cannot check.
            'active' => ($plan['has_subscription'] ?? null) !== false && ($plan['status'] ?? 'active') !== 'inactive',
            'name' => is_string($plan['plan_name'] ?? null) ? mb_substr($plan['plan_name'], 0, 100) : null,
            'calls_used' => $used,
            'call_limit' => $limit,
            'calls_left' => $left,
            'expires_at' => is_string($expires) && $expires !== '' ? mb_substr($expires, 0, 40) : null,
        ];
    }
}
