<?php

declare(strict_types=1);

namespace App\Domain\Seo\SearchConsole;

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Client for Google Search Console API (PRD S-06, S-04).
 *
 * Implements Google Service Account OAuth2 token exchange (RFC 7523) and calls the
 * Search Console SearchAnalytics API. Results are cached to avoid API rate limits.
 * Demo mode (an explicit, labelled setting) delivers made-up figures marked `is_demo`; without
 * it, "not connected" and every Google failure are SearchConsoleException reasons, never demo
 * figures and never Google's own error text (audit S-3).
 */
final readonly class SearchConsoleClient
{
    private const string OAUTH_TOKEN_URL = 'https://oauth2.googleapis.com/token';

    private const string API_BASE = 'https://searchconsole.googleapis.com/webmasters/v3';

    private const string SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/webmasters';

    private const int CACHE_TTL_SECONDS = 3600; // 1 hour

    public function __construct(
        private SearchConsoleSettings $settings,
    ) {}

    /**
     * Query search performance (clicks, impressions, ctr, position, timeline, top queries).
     *
     * Demo mode — the owner's explicit, labelled switch — answers made-up figures with
     * `is_demo: true`. Otherwise there is no fallback to made-up figures (audit S-3): not connected
     * throws NOT_CONNECTED, and a Google failure throws its reason, so the admin shows why
     * instead of numbers nobody measured.
     *
     * @return array{
     *     summary: array{clicks: int, impressions: int, ctr: float, position: float, clicks_change: float, impressions_change: float},
     *     timeline: list<array{date: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     top_queries: list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     top_pages: list<array{page: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     period: array{start_date: string, end_date: string, days: int},
     *     is_demo: bool,
     *     fetched_at: string
     * }
     *
     * @throws SearchConsoleException
     */
    public function queryPerformance(int $days = 28, bool $forceRefresh = false): array
    {
        if ($this->settings->isDemoMode()) {
            return $this->generateDemoPerformance($days);
        }

        if (! $this->settings->isConnected()) {
            throw new SearchConsoleException(SearchConsoleException::NOT_CONNECTED);
        }

        // Keyed by property too: changing the property must not serve the old one's figures.
        $cacheKey = 'search_console:performance:'.md5((string) $this->settings->propertyUrl()).":{$days}";

        if (! $forceRefresh) {
            $cached = Cache::get($cacheKey);
            if (is_array($cached)) {
                /** @var array{summary: array{clicks: int, impressions: int, ctr: float, position: float, clicks_change: float, impressions_change: float}, timeline: list<array{date: string, clicks: int, impressions: int, ctr: float, position: float}>, top_queries: list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}>, top_pages: list<array{page: string, clicks: int, impressions: int, ctr: float, position: float}>, period: array{start_date: string, end_date: string, days: int}, is_demo: bool, fetched_at: string} $cached */
                return $cached;
            }
        }

        try {
            $data = $this->fetchFromGoogle($days);
        } catch (SearchConsoleException $e) {
            Log::warning('seo.search_console.performance_failed', ['reason' => $e->reason, 'status' => $e->upstreamStatus]);

            throw $e;
        }

        Cache::put($cacheKey, $data, self::CACHE_TTL_SECONDS);

        return $data;
    }

    /**
     * Submit a sitemap URL to Google Search Console.
     *
     * `message` is a fixed, translated sentence; `reason` says why it failed (null on success).
     * Google's own error text never reaches the client.
     *
     * @return array{status: 'success'|'submitted'|'error', message: string, reason: ?string, submitted_at: string}
     *
     * @throws SearchConsoleException NOT_CONNECTED when not connected and demo mode is off
     */
    public function submitSitemap(string $sitemapUrl): array
    {
        $now = CarbonImmutable::now('Asia/Dhaka')->toIso8601String();

        if ($this->settings->isDemoMode()) {
            return [
                'status' => 'submitted',
                'message' => (string) __('seo.search_console.sitemap.demo'),
                'reason' => null,
                'submitted_at' => $now,
            ];
        }

        if (! $this->settings->isConnected()) {
            throw new SearchConsoleException(SearchConsoleException::NOT_CONNECTED);
        }

        try {
            $token = $this->getAccessToken();
            $property = rawurlencode((string) $this->settings->propertyUrl());
            $encodedFeed = rawurlencode($sitemapUrl);

            $response = $this->send(fn (): Response => Http::withToken($token)
                ->timeout(15)
                ->put(self::API_BASE."/sites/{$property}/sitemaps/{$encodedFeed}"));

            if (! $response->successful()) {
                throw SearchConsoleException::forStatus($response->status());
            }

            return [
                'status' => 'success',
                'message' => (string) __('seo.search_console.sitemap.success'),
                'reason' => null,
                'submitted_at' => $now,
            ];
        } catch (SearchConsoleException $e) {
            Log::error('seo.search_console.sitemap_failed', ['reason' => $e->reason, 'status' => $e->upstreamStatus]);

            return [
                'status' => 'error',
                'message' => (string) __('seo.search_console.sitemap.failed', ['why' => __('seo.search_console.reason.'.$e->reason)]),
                'reason' => $e->reason,
                'submitted_at' => $now,
            ];
        }
    }

    /**
     * Test connection to Google Search Console.
     *
     * `message` is a fixed, translated sentence and `reason` a stable code (`demo_mode`,
     * `connected`, `no_credentials`, `no_property`, or a SearchConsoleException reason).
     *
     * @return array{success: bool, message: string, reason: string}
     */
    public function testConnection(): array
    {
        if ($this->settings->isDemoMode()) {
            return self::testResult(true, 'demo_mode');
        }

        if (! $this->settings->hasCredentials()) {
            return self::testResult(false, 'no_credentials');
        }

        if ($this->settings->propertyUrl() === null) {
            return self::testResult(false, 'no_property');
        }

        try {
            $token = $this->getAccessToken();
            $property = rawurlencode((string) $this->settings->propertyUrl());

            $response = $this->send(fn (): Response => Http::withToken($token)
                ->timeout(10)
                ->get(self::API_BASE."/sites/{$property}"));

            if (! $response->successful()) {
                throw SearchConsoleException::forStatus($response->status());
            }

            return self::testResult(true, 'connected');
        } catch (SearchConsoleException $e) {
            Log::warning('seo.search_console.test_failed', ['reason' => $e->reason, 'status' => $e->upstreamStatus]);

            return self::testResult(false, $e->reason);
        }
    }

    /** @return array{success: bool, message: string, reason: string} */
    private static function testResult(bool $success, string $reason): array
    {
        return [
            'success' => $success,
            'message' => (string) __('seo.search_console.test.'.$reason),
            'reason' => $reason,
        ];
    }

    /**
     * One Search Console HTTP call; a transport failure becomes UNREACHABLE.
     *
     * @param  callable(): Response  $call
     */
    private function send(callable $call): Response
    {
        try {
            return $call();
        } catch (ConnectionException) {
            throw new SearchConsoleException(SearchConsoleException::UNREACHABLE);
        }
    }

    /**
     * One searchAnalytics query; a non-2xx answer throws its reason.
     *
     * @param  array<string, mixed>  $body
     * @return list<array<string, mixed>>
     */
    private function analytics(string $token, string $property, array $body): array
    {
        $response = $this->send(fn (): Response => Http::withToken($token)
            ->timeout(20)
            ->post(self::API_BASE."/sites/{$property}/searchAnalytics/query", $body));

        if (! $response->successful()) {
            throw SearchConsoleException::forStatus($response->status());
        }

        $rows = $response->json('rows');

        /** @var list<array<string, mixed>> */
        return is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{key: string, clicks: int, impressions: int, ctr: float, position: float}
     */
    private static function row(array $row): array
    {
        $keys = is_array($row['keys'] ?? null) ? $row['keys'] : [];
        $key = $keys[0] ?? '';

        return [
            'key' => is_scalar($key) ? (string) $key : '',
            'clicks' => is_numeric($row['clicks'] ?? null) ? (int) $row['clicks'] : 0,
            'impressions' => is_numeric($row['impressions'] ?? null) ? (int) $row['impressions'] : 0,
            'ctr' => round((is_numeric($row['ctr'] ?? null) ? (float) $row['ctr'] : 0.0) * 100, 2),
            'position' => round(is_numeric($row['position'] ?? null) ? (float) $row['position'] : 0.0, 1),
        ];
    }

    /** Percent change from the previous period; 0 when there is nothing to compare with. */
    private static function change(int $current, int $previous): float
    {
        return $previous > 0 ? round(($current - $previous) / $previous * 100, 1) : 0.0;
    }

    /**
     * Fetch real performance data from Google Search Console API.
     *
     * The date query covers the period and the one before it (same length), so the summary's
     * `clicks_change` / `impressions_change` compare real figures.
     *
     * @return array{
     *     summary: array{clicks: int, impressions: int, ctr: float, position: float, clicks_change: float, impressions_change: float},
     *     timeline: list<array{date: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     top_queries: list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     top_pages: list<array{page: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     period: array{start_date: string, end_date: string, days: int},
     *     is_demo: bool,
     *     fetched_at: string
     * }
     *
     * @throws SearchConsoleException
     */
    private function fetchFromGoogle(int $days): array
    {
        $token = $this->getAccessToken();
        $property = rawurlencode((string) $this->settings->propertyUrl());
        $today = CarbonImmutable::now('Asia/Dhaka');
        $end = $today->subDays(2);
        $start = $today->subDays(2 + $days);
        $endDate = $end->format('Y-m-d');
        $startDate = $start->format('Y-m-d');
        // The previous period: the same number of days, ending the day before this one starts.
        $span = (int) $start->diffInDays($end, true);
        $previousStartDate = $start->subDays($span + 1)->format('Y-m-d');

        $dateRows = $this->analytics($token, $property, [
            'startDate' => $previousStartDate,
            'endDate' => $endDate,
            'dimensions' => ['date'],
            'rowLimit' => 2 * ($span + 1),
        ]);
        $queryRows = $this->analytics($token, $property, [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dimensions' => ['query'],
            'rowLimit' => 20,
        ]);
        $pageRows = $this->analytics($token, $property, [
            'startDate' => $startDate,
            'endDate' => $endDate,
            'dimensions' => ['page'],
            'rowLimit' => 15,
        ]);

        $timeline = [];
        $totalClicks = 0;
        $totalImpressions = 0;
        $previousClicks = 0;
        $previousImpressions = 0;
        $weightedPositionSum = 0.0;

        foreach ($dateRows as $raw) {
            $row = self::row($raw);

            if ($row['key'] < $startDate) {
                $previousClicks += $row['clicks'];
                $previousImpressions += $row['impressions'];

                continue;
            }

            $timeline[] = [
                'date' => $row['key'],
                'clicks' => $row['clicks'],
                'impressions' => $row['impressions'],
                'ctr' => $row['ctr'],
                'position' => $row['position'],
            ];

            $totalClicks += $row['clicks'];
            $totalImpressions += $row['impressions'];
            $weightedPositionSum += $row['position'] * max(1, $row['impressions']);
        }

        $overallCtr = $totalImpressions > 0 ? round(($totalClicks / $totalImpressions) * 100, 2) : 0.0;
        $overallPosition = $totalImpressions > 0 ? round($weightedPositionSum / $totalImpressions, 1) : 0.0;

        $topQueries = [];
        foreach ($queryRows as $raw) {
            $row = self::row($raw);
            $topQueries[] = ['query' => $row['key'], 'clicks' => $row['clicks'], 'impressions' => $row['impressions'], 'ctr' => $row['ctr'], 'position' => $row['position']];
        }

        $topPages = [];
        foreach ($pageRows as $raw) {
            $row = self::row($raw);
            $topPages[] = ['page' => $row['key'], 'clicks' => $row['clicks'], 'impressions' => $row['impressions'], 'ctr' => $row['ctr'], 'position' => $row['position']];
        }

        return [
            'summary' => [
                'clicks' => $totalClicks,
                'impressions' => $totalImpressions,
                'ctr' => $overallCtr,
                'position' => $overallPosition,
                'clicks_change' => self::change($totalClicks, $previousClicks),
                'impressions_change' => self::change($totalImpressions, $previousImpressions),
            ],
            'timeline' => $timeline,
            'top_queries' => $topQueries,
            'top_pages' => $topPages,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'days' => $days,
            ],
            'is_demo' => false,
            'fetched_at' => $today->toIso8601String(),
        ];
    }

    /**
     * Get OAuth2 Bearer Access Token via RFC 7523 JWT Bearer grant.
     */
    private function getAccessToken(): string
    {
        $cacheKey = 'search_console:access_token';
        $cached = Cache::get($cacheKey);
        if (is_string($cached) && $cached !== '') {
            return $cached;
        }

        $creds = $this->settings->serviceAccountData();
        if ($creds === null || empty($creds['client_email']) || empty($creds['private_key'])) {
            throw new SearchConsoleException(SearchConsoleException::NOT_CONNECTED);
        }

        $now = time();
        $header = ['alg' => 'RS256', 'typ' => 'JWT'];
        $claims = [
            'iss' => $creds['client_email'],
            'scope' => self::SCOPE,
            'aud' => self::OAUTH_TOKEN_URL,
            'exp' => $now + 3600,
            'iat' => $now,
        ];

        $encodedHeader = self::base64UrlEncode((string) json_encode($header));
        $encodedClaims = self::base64UrlEncode((string) json_encode($claims));
        $dataToSign = "{$encodedHeader}.{$encodedClaims}";

        // A key that does not parse is refused here, not as a PHP warning from openssl_sign().
        $privateKey = openssl_pkey_get_private((string) $creds['private_key']);
        $signature = '';
        if ($privateKey === false || ! openssl_sign($dataToSign, $signature, $privateKey, OPENSSL_ALGO_SHA256)) {
            // The key in the saved JSON cannot sign: Google would refuse it the same way.
            throw new SearchConsoleException(SearchConsoleException::AUTH);
        }

        $jwt = "{$dataToSign}.".self::base64UrlEncode($signature);

        $response = $this->send(fn (): Response => Http::asForm()->timeout(15)->post(self::OAUTH_TOKEN_URL, [
            'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
            'assertion' => $jwt,
        ]));

        if (! $response->successful()) {
            // 400/401 here is Google refusing the key (invalid_grant); anything else is Google's side.
            throw new SearchConsoleException($response->status() >= 500 ? SearchConsoleException::PROVIDER : SearchConsoleException::AUTH, $response->status());
        }

        $token = $response->json('access_token');
        $expiresIn = $response->json('expires_in');
        $expiresIn = is_numeric($expiresIn) ? (int) $expiresIn : 3600;

        if (! is_string($token) || $token === '') {
            throw new SearchConsoleException(SearchConsoleException::PROVIDER, $response->status());
        }

        // Cache slightly less than expiration time (e.g. 5 minutes buffer)
        Cache::put($cacheKey, $token, max(60, $expiresIn - 300));

        return $token;
    }

    private static function base64UrlEncode(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /**
     * Generate realistic demo performance data matching the Toy Mart / Smart Junior domain.
     * Only for demo mode, the owner's explicit and labelled switch (`is_demo: true`).
     *
     * @return array{
     *     summary: array{clicks: int, impressions: int, ctr: float, position: float, clicks_change: float, impressions_change: float},
     *     timeline: list<array{date: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     top_queries: list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     top_pages: list<array{page: string, clicks: int, impressions: int, ctr: float, position: float}>,
     *     period: array{start_date: string, end_date: string, days: int},
     *     is_demo: bool,
     *     fetched_at: string
     * }
     */
    private function generateDemoPerformance(int $days): array
    {
        $today = CarbonImmutable::now('Asia/Dhaka');
        $endDate = $today->subDays(2)->format('Y-m-d');
        $startDate = $today->subDays(2 + $days)->format('Y-m-d');

        $timeline = [];
        $totalClicks = 0;
        $totalImpressions = 0;

        // Sample baseline per day
        for ($i = $days - 1; $i >= 0; $i--) {
            $date = $today->subDays(2 + $i);
            $dayOfWeek = (int) $date->format('w'); // 5 = Friday, 6 = Saturday (weekend in BD)
            $weekendMultiplier = ($dayOfWeek === 5 || $dayOfWeek === 6) ? 1.35 : 1.0;

            // Pseudo-random but deterministic based on day
            $variation = 1 + (sin($i * 0.4) * 0.15);
            $dailyClicks = (int) round(42 * $weekendMultiplier * $variation);
            $dailyImpressions = (int) round(1650 * $weekendMultiplier * $variation);
            $dailyCtr = round(($dailyClicks / max(1, $dailyImpressions)) * 100, 2);
            $dailyPosition = round(8.8 + (cos($i * 0.3) * 0.8), 1);

            $timeline[] = [
                'date' => $date->format('Y-m-d'),
                'clicks' => $dailyClicks,
                'impressions' => $dailyImpressions,
                'ctr' => $dailyCtr,
                'position' => $dailyPosition,
            ];

            $totalClicks += $dailyClicks;
            $totalImpressions += $dailyImpressions;
        }

        $overallCtr = round(($totalClicks / max(1, $totalImpressions)) * 100, 2);

        $topQueries = [
            ['query' => 'smart junior toys', 'clicks' => 312, 'impressions' => 4210, 'ctr' => 7.41, 'position' => 1.8],
            ['query' => 'educational toys for kids bangladesh', 'clicks' => 245, 'impressions' => 6820, 'ctr' => 3.59, 'position' => 4.2],
            ['query' => 'montessori toys bd', 'clicks' => 184, 'impressions' => 5140, 'ctr' => 3.58, 'position' => 3.6],
            ['query' => 'wooden puzzle toys dhaka', 'clicks' => 142, 'impressions' => 3950, 'ctr' => 3.59, 'position' => 5.1],
            ['query' => 'learning toys for 3 year old', 'clicks' => 98, 'impressions' => 4120, 'ctr' => 2.38, 'position' => 6.8],
            ['query' => 'soft toys bd online', 'clicks' => 84, 'impressions' => 3890, 'ctr' => 2.16, 'position' => 8.4],
            ['query' => 'baby walker toys price in bangladesh', 'clicks' => 76, 'impressions' => 3450, 'ctr' => 2.20, 'position' => 7.2],
            ['query' => 'science experiment kit for kids bd', 'clicks' => 65, 'impressions' => 2940, 'ctr' => 2.21, 'position' => 9.0],
            ['query' => 'drawing tablet for kids dhaka', 'clicks' => 58, 'impressions' => 2480, 'ctr' => 2.34, 'position' => 6.5],
            ['query' => 'kids play tent bangladesh', 'clicks' => 49, 'impressions' => 2120, 'ctr' => 2.31, 'position' => 8.1],
        ];

        $topPages = [
            ['page' => 'https://smartjunior.com.bd/', 'clicks' => 482, 'impressions' => 14200, 'ctr' => 3.39, 'position' => 3.2],
            ['page' => 'https://smartjunior.com.bd/categories/educational-toys', 'clicks' => 284, 'impressions' => 8950, 'ctr' => 3.17, 'position' => 4.8],
            ['page' => 'https://smartjunior.com.bd/categories/montessori', 'clicks' => 196, 'impressions' => 6100, 'ctr' => 3.21, 'position' => 4.1],
            ['page' => 'https://smartjunior.com.bd/products/wooden-shape-sorting-puzzle', 'clicks' => 124, 'impressions' => 4200, 'ctr' => 2.95, 'position' => 5.4],
            ['page' => 'https://smartjunior.com.bd/categories/stem-toys', 'clicks' => 98, 'impressions' => 3800, 'ctr' => 2.58, 'position' => 6.2],
            ['page' => 'https://smartjunior.com.bd/blog/best-learning-toys-for-toddlers', 'clicks' => 86, 'impressions' => 3400, 'ctr' => 2.53, 'position' => 7.0],
        ];

        return [
            'summary' => [
                'clicks' => $totalClicks,
                'impressions' => $totalImpressions,
                'ctr' => $overallCtr,
                'position' => 8.4,
                'clicks_change' => 14.2,
                'impressions_change' => 9.8,
            ],
            'timeline' => $timeline,
            'top_queries' => $topQueries,
            'top_pages' => $topPages,
            'period' => [
                'start_date' => $startDate,
                'end_date' => $endDate,
                'days' => $days,
            ],
            'is_demo' => true,
            'fetched_at' => $today->toIso8601String(),
        ];
    }
}
