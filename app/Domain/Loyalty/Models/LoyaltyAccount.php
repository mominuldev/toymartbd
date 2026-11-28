<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Models;

use App\Domain\Customer\Models\Customer;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A loyalty member's balance: the projection of their `loyalty_transactions` (rule 8). Written
 * only by {@see \App\Domain\Loyalty\Services\LoyaltyLedger} under this row's lock, rebuilt by
 * {@see \App\Domain\Loyalty\Actions\RebuildLoyaltyAccounts}. Invariant: `points_balance` = Σ points.
 *
 * @property int $customer_id
 * @property int $points_balance
 * @property int $points_earned
 * @property int $points_reversed
 * @property int $points_adjusted
 * @property Carbon|null $last_activity_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Customer $customer
 */
final class LoyaltyAccount extends Model
{
    protected $primaryKey = 'customer_id';

    public $incrementing = false;

    /** @var list<string> */
    protected $fillable = ['customer_id', 'points_balance', 'points_earned', 'points_reversed', 'points_adjusted', 'last_activity_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['points_balance' => 0, 'points_earned' => 0, 'points_reversed' => 0, 'points_adjusted' => 0];

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'points_balance' => 'integer',
            'points_earned' => 'integer',
            'points_reversed' => 'integer',
            'points_adjusted' => 'integer',
            'last_activity_at' => 'datetime',
        ];
    }
}
