<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Risk;

use App\Domain\Fulfilment\Services\CourierHistoryLookup;
use App\Domain\Risk\Enums\DeliveryBand;
use App\Domain\Risk\Services\CourierFraudCheck;
use App\Domain\Risk\Services\FraudCheckSettings;
use App\Support\PhoneNumber;

/**
 * The courier fraud check as the panel shows it (Figma `FraudCheck / Panel`, rule 24e): BD
 * Courier's cross-courier record first; when BD Courier gives no answer — its plan limit is
 * reached, it is down, its key is refused or none is saved — and the owner's switch "Use the
 * connected couriers' own checks" is on (FraudCheckSettings), what our CONNECTED couriers report
 * through their official endpoints (CourierHistoryLookup, rule 33b), marked with `fallback_from`.
 *
 * Composed here rather than in a domain because it joins Risk and Fulfilment, which never depend
 * on each other (deptrac). Rates and bands are computed server-side (rule 1); the record stays
 * apart from our own score (rule 24). May call providers: never inside a transaction (rule 4).
 */
final readonly class CourierFraudCheckView
{
    public function __construct(
        private CourierFraudCheck $bdCourier,
        private CourierHistoryLookup $couriers,
        private FraudCheckSettings $settings,
    ) {}

    /** @return array<string, mixed> */
    public function forPhone(PhoneNumber $phone, bool $refresh = false): array
    {
        $answer = $this->bdCourier->forPhone($phone, $refresh) + ['fallback_from' => null];
        if ($answer['connected'] || ! $this->settings->useCourierChecks()) {
            return $answer;
        }

        $fallback = $this->fromConnectedCouriers($phone);

        return $fallback === null
            ? $answer
            : $fallback + ['fallback_from' => ['source' => CourierFraudCheck::SOURCE, 'reason' => $answer['reason']]];
    }

    /**
     * The connected couriers' own records, in the panel's shape, or null when none of them could
     * answer. A courier that reports only rates (Steadfast's score endpoint) is `rate_only`: its
     * rate is shown, but it adds no parcels to the totals.
     *
     * @return array<string, mixed>|null
     */
    private function fromConnectedCouriers(PhoneNumber $phone): ?array
    {
        $rows = array_values(array_filter($this->couriers->forPhone($phone), static fn (array $p): bool => $p['connected']));
        if ($rows === []) {
            return null;
        }

        $couriers = [];
        foreach ($rows as $p) {
            $counted = $p['total_delivered'] !== null && $p['total_cancelled'] !== null;
            if ($counted) {
                $delivered = (int) $p['total_delivered'];
                $returned = (int) $p['total_cancelled'];
                $parcels = max((int) ($p['total_parcels'] ?? 0), $delivered + $returned);
                $rate = $parcels > 0 ? (int) round($delivered / $parcels * 100) : null;
            } else {
                $delivered = $returned = $parcels = 0;
                $rate = $p['delivery_ratio'] !== null ? (int) round((float) $p['delivery_ratio'] * 100) : null;
            }
            $couriers[] = [
                'code' => $p['provider'],
                'name' => $p['name'],
                'parcels' => $parcels,
                'delivered' => $delivered,
                'returned' => $returned,
                'rate' => $rate,
                'band' => DeliveryBand::fromRate($rate)->value,
                'rate_only' => ! $counted && $rate !== null,
                'parcel_range' => $p['volume'],
                'counted_on' => $p['fetched_at'] !== null ? substr($p['fetched_at'], 0, 10) : null,
            ];
        }

        $parcels = array_sum(array_column($couriers, 'parcels'));
        $delivered = array_sum(array_column($couriers, 'delivered'));
        $rate = $parcels > 0 ? (int) round($delivered / $parcels * 100) : null;
        $fetched = array_filter(array_column($rows, 'fetched_at'));
        rsort($fetched);

        return [
            'source' => 'couriers',
            'connected' => true,
            'reason' => null,
            'fetched_at' => $fetched[0] ?? now()->toIso8601String(),
            'summary' => [
                'parcels' => $parcels,
                'delivered' => $delivered,
                'returned' => array_sum(array_column($couriers, 'returned')),
                'rate' => $rate,
                'band' => DeliveryBand::fromRate($rate)->value,
                'couriers_with_history' => count(array_filter($couriers, static fn (array $c): bool => $c['parcels'] > 0 || $c['rate_only'])),
            ],
            'couriers' => $couriers,
            'reports' => [],
        ];
    }
}
