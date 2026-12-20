<?php

declare(strict_types=1);

namespace App\Domain\Risk\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One cached aggregator answer for one phone (DATABASE-DESIGN §3.6, rules 24, 33b): what BD
 * Courier reported about the phone at every courier, with when. Verified external data — shown
 * beside our risk score, never blended into it. Only successful lookups are stored.
 *
 * @property int $id
 * @property string $source
 * @property string $phone
 * @property int $total_parcels
 * @property int $total_delivered
 * @property int $total_returned
 * @property list<array{code: string, name: string, parcels: int, delivered: int, returned: int, rate: int|null, rate_only: bool, parcel_range: string|null, counted_on: string|null}> $couriers
 * @property list<array{courier: string|null, courier_name: string|null, details: string, reported_at: string|null}>|null $reports
 * @property Carbon $fetched_at
 */
final class FraudCheckLookup extends Model
{
    /** @var list<string> */
    protected $fillable = ['source', 'phone', 'total_parcels', 'total_delivered', 'total_returned', 'couriers', 'reports', 'fetched_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'total_parcels' => 'integer',
            'total_delivered' => 'integer',
            'total_returned' => 'integer',
            'couriers' => 'array',
            'reports' => 'array',
            'fetched_at' => 'datetime',
        ];
    }
}
