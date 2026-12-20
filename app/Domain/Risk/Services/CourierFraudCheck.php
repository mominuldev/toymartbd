<?php

declare(strict_types=1);

namespace App\Domain\Risk\Services;

use App\Domain\Risk\DTOs\CourierHistoryAnswer;
use App\Domain\Risk\Enums\DeliveryBand;
use App\Domain\Risk\Exceptions\FraudCheckUnavailable;
use App\Domain\Risk\Models\FraudCheckLookup;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/**
 * The courier fraud check (Figma `FraudCheck / Panel`, DATABASE-DESIGN §3.6, rules 24, 24e,
 * 33b): what BD Courier reports about a phone at every courier — or why it reports nothing.
 *
 * A successful answer is stored in `fraud_check_lookups` and reused for
 * `risk.bdcourier.ttl_hours` (each call is billed by BD Courier). A failed call stores nothing
 * and is shown as such — never as zeros. Rates and bands are computed HERE (rule 1). The result
 * is external evidence: it is returned on its own, timestamped, and never added to our risk
 * score (rule 24); it never holds or cancels anything (rules 23, 24b).
 *
 * May make an external call: never call it inside a database transaction (rule 4).
 */
final readonly class CourierFraudCheck
{
    public const string SOURCE = 'bdcourier';

    public function __construct(private BdCourierClient $client, private BdCourierAccount $account) {}

    /**
     * @return array{source: string, connected: bool, reason: string|null, fetched_at: string|null, summary: array{parcels: int, delivered: int, returned: int, rate: int|null, band: string, couriers_with_history: int}|null, couriers: list<array{code: string, name: string, parcels: int, delivered: int, returned: int, rate: int|null, band: string, rate_only: bool, parcel_range: string|null, counted_on: string|null}>, reports: list<array{courier: string|null, courier_name: string|null, details: string, reported_at: string|null}>}
     */
    public function forPhone(PhoneNumber $phone, bool $refresh = false): array
    {
        if (! $this->account->isConnected()) {
            return self::unavailable('not_connected');
        }

        $cached = $refresh ? null : $this->cached($phone);
        if ($cached !== null) {
            return self::present($cached);
        }

        try {
            $answer = $this->client->lookup($phone);
        } catch (FraudCheckUnavailable $e) {
            return self::unavailable($e->reason);
        }

        return self::present($this->store($phone, $answer));
    }

    /** Ask BD Courier now unless a fresh answer is stored (the after-order warm-up). Never throws. */
    public function warm(PhoneNumber $phone): void
    {
        if ($this->account->isConnected() && $this->cached($phone) === null) {
            $this->forPhone($phone);
        }
    }

    /**
     * The order board's one-line courier record per phone, from STORED answers only — the board
     * never calls BD Courier (a page of 25 rows would be 25 billed calls). A phone never checked
     * is absent from the map.
     *
     * @param  list<string>  $e164s
     * @return array<string, array{rate: int|null, parcels: int, band: string, fetched_at: string}>
     */
    public static function storedSummaries(array $e164s): array
    {
        $e164s = array_values(array_unique(array_filter($e164s)));
        if ($e164s === []) {
            return [];
        }

        $rows = FraudCheckLookup::query()
            ->where('source', self::SOURCE)
            ->whereIn('phone', $e164s)
            ->orderByDesc('fetched_at')->orderByDesc('id')
            ->get(['phone', 'total_parcels', 'total_delivered', 'fetched_at']);

        $out = [];
        foreach ($rows as $row) {
            if (isset($out[$row->phone])) {
                continue;
            }
            $rate = self::rate($row->total_delivered, $row->total_parcels);
            $out[$row->phone] = [
                'rate' => $rate,
                'parcels' => $row->total_parcels,
                'band' => DeliveryBand::fromRate($rate)->value,
                'fetched_at' => $row->fetched_at->toIso8601String(),
            ];
        }

        return $out;
    }

    private function cached(PhoneNumber $phone): ?FraudCheckLookup
    {
        $ttl = (int) config('risk.bdcourier.ttl_hours', 24);

        return FraudCheckLookup::query()
            ->where('source', self::SOURCE)
            ->where('phone', $phone->e164())
            ->where('fetched_at', '>=', CarbonImmutable::now()->subHours($ttl))
            ->latest('fetched_at')->latest('id')
            ->first();
    }

    private function store(PhoneNumber $phone, CourierHistoryAnswer $answer): FraudCheckLookup
    {
        return FraudCheckLookup::query()->create([
            'source' => self::SOURCE,
            'phone' => $phone->e164(),
            'total_parcels' => $answer->parcels,
            'total_delivered' => $answer->delivered,
            'total_returned' => $answer->returned,
            'couriers' => $answer->couriers,
            'reports' => $answer->reports,
            'fetched_at' => CarbonImmutable::now(),
        ]);
    }

    /** Whole percent delivered, or null when there is nothing to judge (never 0 for "unknown"). */
    private static function rate(int $delivered, int $parcels): ?int
    {
        return $parcels > 0 ? (int) round($delivered / $parcels * 100) : null;
    }

    /** @return array{source: string, connected: bool, reason: string|null, fetched_at: string|null, summary: null, couriers: list<never>, reports: list<never>} */
    private static function unavailable(string $reason): array
    {
        return ['source' => self::SOURCE, 'connected' => false, 'reason' => $reason, 'fetched_at' => null, 'summary' => null, 'couriers' => [], 'reports' => []];
    }

    /**
     * @return array{source: string, connected: bool, reason: null, fetched_at: string, summary: array{parcels: int, delivered: int, returned: int, rate: int|null, band: string, couriers_with_history: int}, couriers: list<array{code: string, name: string, parcels: int, delivered: int, returned: int, rate: int|null, band: string, rate_only: bool, parcel_range: string|null, counted_on: string|null}>, reports: list<array{courier: string|null, courier_name: string|null, details: string, reported_at: string|null}>}
     */
    private static function present(FraudCheckLookup $row): array
    {
        $couriers = array_map(static fn (array $c): array => [
            'code' => $c['code'],
            'name' => $c['name'],
            'parcels' => $c['parcels'],
            'delivered' => $c['delivered'],
            'returned' => $c['returned'],
            'rate' => $c['rate'],
            'band' => DeliveryBand::fromRate($c['rate'])->value,
            'rate_only' => $c['rate_only'],
            'parcel_range' => $c['parcel_range'],
            'counted_on' => $c['counted_on'],
        ], $row->couriers);
        $rate = self::rate($row->total_delivered, $row->total_parcels);

        return [
            'source' => self::SOURCE,
            'connected' => true,
            'reason' => null,
            'fetched_at' => $row->fetched_at->toIso8601String(),
            'summary' => [
                'parcels' => $row->total_parcels,
                'delivered' => $row->total_delivered,
                'returned' => $row->total_returned,
                'rate' => $rate,
                'band' => DeliveryBand::fromRate($rate)->value,
                'couriers_with_history' => count(array_filter($couriers, static fn (array $c): bool => $c['parcels'] > 0 || $c['rate_only'])),
            ],
            'couriers' => $couriers,
            'reports' => $row->reports ?? [],
        ];
    }
}
