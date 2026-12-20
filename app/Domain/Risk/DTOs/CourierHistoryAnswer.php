<?php

declare(strict_types=1);

namespace App\Domain\Risk\DTOs;

/**
 * One aggregator answer about one phone, as parsed (rules 24, 33b). Totals are over the couriers
 * that report COUNTS; a courier that shares only a rate (`rate_only`) shows its rate but adds no
 * parcels, so the totals never mix a guess into a count.
 */
final readonly class CourierHistoryAnswer
{
    /**
     * @param  list<array{code: string, name: string, parcels: int, delivered: int, returned: int, rate: int|null, rate_only: bool, parcel_range: string|null, counted_on: string|null}>  $couriers
     * @param  list<array{courier: string|null, courier_name: string|null, details: string, reported_at: string|null}>  $reports
     */
    public function __construct(
        public array $couriers,
        public array $reports,
        public int $parcels,
        public int $delivered,
        public int $returned,
    ) {}
}
