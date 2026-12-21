<?php

declare(strict_types=1);

namespace App\Domain\Risk\Services;

use App\Domain\Risk\DTOs\CourierHistoryAnswer;
use App\Domain\Risk\Exceptions\FraudCheckUnavailable;
use App\Support\Logging\ExceptionContext;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * BD Courier's courier-check API (DATABASE-DESIGN §3.6, rule 24e) — one call returns a phone's
 * parcels at every courier: `POST {base}/courier-check {"phone": "01XXXXXXXXX"}` with the shop's
 * key as a bearer token. The answer is `{status, data: {<courier>: {name, total_parcel,
 * success_parcel, cancelled_parcel, success_ratio, rate_only?, parcel_range?, counts_cached_at?},
 * summary}, reports: [...]}` (tests/Fixtures/BdCourier/, from a live answer).
 *
 * The six couriers we know are always listed, in a fixed order, so a courier with no record
 * shows "No record" rather than disappearing; any other courier BD Courier names is added only
 * when it has parcels. Totals are summed here over couriers that report counts. Fraud reports
 * other merchants filed are kept without anybody's name.
 *
 * No key, a refused key or an unreadable answer throws {@see FraudCheckUnavailable} — never an
 * empty record (rule 33b). External call: never inside a database transaction (rule 4).
 */
final readonly class BdCourierClient
{
    /** Always listed, in this order (Figma `FraudCheck / Panel`). */
    public const array KNOWN_COURIERS = [
        'steadfast' => 'Steadfast',
        'pathao' => 'Pathao',
        'redx' => 'RedX',
        'paperfly' => 'Paperfly',
        'ecourier' => 'eCourier',
        'carrybee' => 'CarryBee',
    ];

    public const int MAX_REPORTS = 10;

    private const array ALIASES = ['red_x' => 'redx', 'redx_delivery' => 'redx', 'e_courier' => 'ecourier', 'carry_bee' => 'carrybee', 'steadfast_courier' => 'steadfast', 'pathao_courier' => 'pathao'];

    private const array TOTAL = ['total_parcel', 'total_parcels', 'total'];

    private const array DELIVERED = ['success_parcel', 'delivered', 'success', 'total_delivered', 'delivered_parcel'];

    private const array RETURNED = ['cancelled_parcel', 'returned', 'cancel', 'cancelled', 'total_cancelled', 'returned_parcel'];

    public function __construct(private BdCourierAccount $account, private Http $http) {}

    public function lookup(PhoneNumber $phone): CourierHistoryAnswer
    {
        $key = $this->account->apiKey();
        if ($key === '') {
            throw FraudCheckUnavailable::notConnected();
        }

        try {
            $response = $this->http->withToken($key)->acceptJson()->asJson()
                ->timeout((int) config('risk.bdcourier.timeout', 10))
                ->post($this->account->baseUrl().'/courier-check', ['phone' => $phone->national()]);
        } catch (ConnectionException $e) {
            throw $this->unavailable($key, $phone, 'connection', $e);
        }

        $body = $response->json();
        // A used-up plan can come back as 403 with a limit message: read it before "refused".
        if (self::isLimitReached($response->status(), $body)) {
            Log::warning('risk.bdcourier.limit_reached', ['http' => $response->status()]);
            throw FraudCheckUnavailable::limitReached();
        }
        if (in_array($response->status(), [401, 403], true)) {
            Log::warning('risk.bdcourier.auth_failed', ['http' => $response->status()]);
            throw FraudCheckUnavailable::rejected();
        }
        // BD Courier's documented error for a number it has never seen (app.courier.com.bd/api,
        // read 2026-12-19): `{"status":"error","message":"Phone number not found"}`. That IS an
        // answer — no parcels at any courier — so it is a "no record" result, not an outage.
        if (self::isNotFound($body)) {
            return new CourierHistoryAnswer(self::parse(['status' => 'success', 'data' => []], allowEmpty: true) ?? [], [], 0, 0, 0);
        }
        if (! $response->successful() || ! is_array($body)) {
            throw $this->unavailable($key, $phone, 'http '.$response->status());
        }

        try {
            $couriers = self::parse($body);
        } catch (Throwable $e) {
            throw $this->unavailable($key, $phone, 'parse', $e);
        }
        if ($couriers === null) {
            throw $this->unavailable($key, $phone, 'unrecognised answer');
        }

        $counted = array_filter($couriers, static fn (array $row): bool => ! $row['rate_only']);
        $delivered = array_sum(array_column($counted, 'delivered'));
        $returned = array_sum(array_column($counted, 'returned'));

        return new CourierHistoryAnswer(
            $couriers,
            self::parseReports($body),
            array_sum(array_column($counted, 'parcels')),
            $delivered,
            $returned,
        );
    }

    /**
     * The known couriers in fixed order, then any other courier with parcels. Null when the body
     * is not recognisable as an answer — including a container with no courier entry at all
     * (`{"data": {}}`): six "no record" rows made up from nothing would show as zeros and be
     * cached for 24 h (rule 24e, audit FU-R2). `$allowEmpty` is only for BD Courier's documented
     * "Phone number not found", which is a real no-record answer.
     *
     * @param  array<array-key, mixed>  $body
     * @return list<array{code: string, name: string, parcels: int, delivered: int, returned: int, rate: int|null, rate_only: bool, parcel_range: string|null, counted_on: string|null}>|null
     */
    public static function parse(array $body, bool $allowEmpty = false): ?array
    {
        if (($body['success'] ?? null) === false || in_array($body['status'] ?? null, ['error', 'failed', 'fail'], true)) {
            return null;
        }

        $container = null;
        foreach ([['courierData'], ['data', 'courierData'], ['data']] as $path) {
            $node = $body;
            foreach ($path as $segment) {
                $node = is_array($node) && is_array($node[$segment] ?? null) ? $node[$segment] : null;
            }
            if ($node !== null) {
                $container = $node;
                break;
            }
        }
        if ($container === null) {
            return null;
        }

        $found = [];
        foreach ($container as $name => $item) {
            if (! is_array($item)) {
                continue;
            }
            if (is_int($name)) {
                $name = $item['courier'] ?? $item['name'] ?? $item['courier_name'] ?? null;
                if (! is_string($name)) {
                    continue;
                }
            }

            $code = self::courierCode($name);
            $rateOnly = ($item['rate_only'] ?? null) === true;
            if ($code === '' || $code === 'summary' || (! self::hasCounts($item) && ! $rateOnly)) {
                continue;
            }

            $delivered = self::int($item, self::DELIVERED);
            $returned = self::int($item, self::RETURNED);
            $parcels = max(self::int($item, self::TOTAL), $delivered + $returned);
            $ratio = is_numeric($item['success_ratio'] ?? null) ? (int) round((float) $item['success_ratio']) : null;
            $range = is_string($item['parcel_range'] ?? null) && trim($item['parcel_range']) !== '' ? mb_substr(trim($item['parcel_range']), 0, 20) : null;
            // A courier that shares only its success rate (and a band such as "10+"), not counts.
            $rateOnly = $rateOnly && $ratio !== null && ($ratio > 0 || $range !== null);

            if ($parcels === 0 && ! $rateOnly && ! isset(self::KNOWN_COURIERS[$code])) {
                continue;
            }

            $label = $item['name'] ?? $item['courier_name'] ?? null;
            $found[$code] = [
                'code' => $code,
                'name' => self::KNOWN_COURIERS[$code] ?? (is_string($label) && trim($label) !== '' ? mb_substr(trim($label), 0, 60) : ucwords(str_replace('_', ' ', $code))),
                'parcels' => $rateOnly ? 0 : $parcels,
                'delivered' => $rateOnly ? 0 : $delivered,
                'returned' => $rateOnly ? 0 : $returned,
                // Whole percent of parcels delivered; null when nothing is known.
                'rate' => $rateOnly ? $ratio : ($parcels > 0 ? (int) round($delivered / $parcels * 100) : null),
                'rate_only' => $rateOnly,
                'parcel_range' => $range,
                'counted_on' => self::isoDate($item['counts_cached_at'] ?? null),
            ];
        }

        if ($found === [] && ! $allowEmpty) {
            return null;
        }

        $ordered = [];
        foreach (self::KNOWN_COURIERS as $code => $name) {
            $ordered[] = $found[$code] ?? [
                'code' => $code, 'name' => $name, 'parcels' => 0, 'delivered' => 0, 'returned' => 0,
                'rate' => null, 'rate_only' => false, 'parcel_range' => null, 'counted_on' => null,
            ];
            unset($found[$code]);
        }

        return [...$ordered, ...array_values($found)];
    }

    /**
     * Reports other merchants filed on the phone, newest first, at most MAX_REPORTS. The
     * reporter's and the customer's names are never read.
     *
     * @param  array<array-key, mixed>  $body
     * @return list<array{courier: string|null, courier_name: string|null, details: string, reported_at: string|null}>
     */
    public static function parseReports(array $body): array
    {
        $list = $body['reports'] ?? (is_array($body['data'] ?? null) ? ($body['data']['reports'] ?? null) : null);
        if (! is_array($list) || ! array_is_list($list)) {
            return [];
        }

        $out = [];
        foreach ($list as $report) {
            if (! is_array($report)) {
                continue;
            }
            $name = $report['courierName'] ?? $report['courier_name'] ?? $report['courier'] ?? null;
            $name = is_string($name) && trim($name) !== '' ? trim($name) : null;
            $code = $name === null ? '' : self::courierCode($name);
            $details = $report['details'] ?? $report['detail'] ?? $report['message'] ?? '';

            $out[] = [
                'courier' => $code === '' ? null : $code,
                'courier_name' => $code === '' ? null : (self::KNOWN_COURIERS[$code] ?? mb_substr((string) $name, 0, 60)),
                'details' => is_scalar($details) ? mb_substr(trim((string) $details), 0, 500) : '',
                'reported_at' => self::isoDateTime($report['created_at'] ?? $report['reported_at'] ?? $report['date'] ?? null),
            ];
        }

        usort($out, static fn (array $a, array $b): int => self::timestamp($b['reported_at']) <=> self::timestamp($a['reported_at']));

        return array_slice($out, 0, self::MAX_REPORTS);
    }

    /**
     * The plan's calls are used up: HTTP 429 / 402, or an error answer whose message speaks of a
     * limit or quota (BD Courier's wording is not documented publicly, so both are read).
     */
    public static function isLimitReached(int $status, mixed $body): bool
    {
        if ($status === 429 || $status === 402) {
            return true;
        }
        if (! is_array($body)) {
            return false;
        }
        $failed = ($body['success'] ?? null) === false || in_array($body['status'] ?? null, ['error', 'failed', 'fail'], true) || $status >= 400;
        $message = is_string($body['message'] ?? null) ? $body['message'] : (is_string($body['error'] ?? null) ? $body['error'] : '');

        return $failed && preg_match('/limit|quota|exceed|no (?:api )?calls? (?:left|remaining)/i', $message) === 1;
    }

    /** BD Courier's "Phone number not found": the number has no parcels anywhere it knows of. */
    public static function isNotFound(mixed $body): bool
    {
        return is_array($body)
            && ($body['status'] ?? null) === 'error'
            && is_string($body['message'] ?? null)
            && preg_match('/phone\s*(number)?\s*not\s*found/i', $body['message']) === 1;
    }

    /** "Red X" / "redx_delivery" → "redx"; unknown names slugged. */
    public static function courierCode(string $name): string
    {
        $slug = trim((string) preg_replace('/[^a-z0-9]+/', '_', mb_strtolower(trim($name))), '_');

        return self::ALIASES[$slug] ?? substr($slug, 0, 32);
    }

    /** "6 Dec 2026" / "2026-12-06" → "2026-12-06"; null when absent or unreadable. */
    public static function isoDate(mixed $value): ?string
    {
        if (! is_string($value) || ($value = trim($value)) === '') {
            return null;
        }
        foreach (['!Y-m-d', '!j M Y', '!j F Y', '!M j, Y', '!F j, Y'] as $format) {
            $candidate = $format === '!Y-m-d' ? substr($value, 0, 10) : $value;
            $date = DateTimeImmutable::createFromFormat($format, $candidate);
            if ($date !== false && $date->format(ltrim($format, '!')) === $candidate) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private static function isoDateTime(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return CarbonImmutable::parse($value)->setTimezone((string) config('app.timezone'))->toIso8601String();
        } catch (Throwable) {
            return null;
        }
    }

    private static function timestamp(?string $iso): int
    {
        return $iso === null ? PHP_INT_MIN : CarbonImmutable::parse($iso)->getTimestamp();
    }

    /** @param  array<array-key, mixed>  $item */
    private static function hasCounts(array $item): bool
    {
        foreach ([...self::TOTAL, ...self::DELIVERED, ...self::RETURNED] as $field) {
            if (is_numeric($item[$field] ?? null)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<array-key, mixed>  $item
     * @param  list<string>  $fields
     */
    private static function int(array $item, array $fields): int
    {
        foreach ($fields as $field) {
            if (is_numeric($item[$field] ?? null)) {
                return max(0, (int) $item[$field]);
            }
        }

        return 0;
    }

    private function unavailable(string $key, PhoneNumber $phone, string $stage, ?Throwable $previous = null): FraudCheckUnavailable
    {
        // Neither the key nor the full phone ever reaches the log (rule 20).
        Log::warning('risk.bdcourier.failed', [
            'stage' => $stage,
            'phone' => $phone->masked(),
            'exception' => $previous === null ? null : $previous::class,
            'error' => $previous === null ? null : str_replace($key, '***', ExceptionContext::message($previous)),
        ]);

        return FraudCheckUnavailable::providerError($stage, $previous);
    }
}
