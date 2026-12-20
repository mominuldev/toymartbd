<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Risk;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * BD Courier's record of one phone at every courier (Figma `FraudCheck / Panel`, rule 24e) —
 * verified external data with its retrieval time, kept apart from our own risk score (rule 24).
 * When BD Courier cannot answer and the owner's switch is on, the connected couriers' own
 * official checks stand in (`source: couriers`, `fallback_from`). Otherwise not connected, a
 * refused key, a used-up plan or a failed call comes back as `connected: false` with a reason
 * and NO numbers (rule 33b). Rates are whole percents and bands are the server's (rule 1).
 * Carries no phone number, no reporter or customer name, and no credential.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('CourierFraudCheck')]
final class CourierFraudCheckResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /**
             * Who answered: BD Courier, or — when it could not — our connected couriers' own checks.
             *
             * @var 'bdcourier'|'couriers'
             */
            'source' => $r['source'],
            'connected' => (bool) $r['connected'],
            /** @var 'not_connected'|'credentials_rejected'|'limit_reached'|'provider_error'|null */
            'reason' => $r['reason'],
            /**
             * Set when this is the connected couriers' answer standing in for BD Courier, with why
             * BD Courier gave none (e.g. its plan limit was reached).
             *
             * @var array{source: 'bdcourier', reason: 'not_connected'|'credentials_rejected'|'limit_reached'|'provider_error'}|null
             */
            'fallback_from' => $r['fallback_from'] ?? null,
            /** @var string|null */
            'fetched_at' => $r['fetched_at'],
            /** @var array{parcels: int, delivered: int, returned: int, rate: int|null, band: 'trusted'|'good'|'watch'|'risky'|'no_record', couriers_with_history: int}|null */
            'summary' => $r['summary'],
            /** @var list<array{code: string, name: string, parcels: int, delivered: int, returned: int, rate: int|null, band: 'trusted'|'good'|'watch'|'risky'|'no_record', rate_only: bool, parcel_range: string|null, counted_on: string|null}> */
            'couriers' => $r['couriers'],
            /** @var list<array{courier: string|null, courier_name: string|null, details: string, reported_at: string|null}> */
            'reports' => $r['reports'],
        ];
    }
}
