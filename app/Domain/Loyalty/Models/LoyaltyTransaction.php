<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Models;

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\Enums\AdjustmentReason;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Exceptions\LoyaltyLedgerViolation;
use App\Domain\Ordering\Models\Order;
use App\Models\Builders\InsertOnlyBuilder;
use App\Models\User;
use App\Support\Casts\MoneyCast;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One append-only points ledger row (rule 8). Insert-only: saving an existing row or
 * deleting one throws, and bulk update/delete through the query builder throws too
 * ({@see InsertOnlyBuilder}). Written only through
 * {@see \App\Domain\Loyalty\Services\LoyaltyLedger}.
 *
 * @property int $id
 * @property int $customer_id
 * @property LoyaltyEntryType $type
 * @property int $points
 * @property int $balance_after
 * @property Money $basis_amount
 * @property int|null $order_id
 * @property string|null $source_type
 * @property int|null $source_id
 * @property string $idempotency_key
 * @property string|null $tier_code
 * @property string|null $multiplier
 * @property AdjustmentReason|null $reason
 * @property string|null $note
 * @property int|null $created_by
 * @property CarbonImmutable $occurred_on a Dhaka calendar date, stored as `Y-m-d`
 * @property Carbon|null $created_at
 * @property-read Customer $customer
 * @property-read User|null $creator
 * @property-read Order|null $order
 */
#[UseEloquentBuilder(InsertOnlyBuilder::class)]
final class LoyaltyTransaction extends Model
{
    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'customer_id', 'type', 'points', 'balance_after', 'basis_amount', 'order_id', 'source_type', 'source_id',
        'idempotency_key', 'tier_code', 'multiplier', 'reason', 'note', 'created_by', 'occurred_on',
    ];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw LoyaltyLedgerViolation::appendOnly());
        self::deleting(static fn (): never => throw LoyaltyLedgerViolation::appendOnly());
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Stored as a bare `Y-m-d` (rule 11: a Dhaka date, not an instant), so date-range filters
     * compare like for like on every database.
     *
     * @return Attribute<CarbonImmutable, string|DateTimeInterface>
     */
    protected function occurredOn(): Attribute
    {
        return Attribute::make(
            get: static fn (string $value): CarbonImmutable => CarbonImmutable::parse(substr($value, 0, 10)),
            set: static fn (string|DateTimeInterface $value): string => $value instanceof DateTimeInterface ? $value->format('Y-m-d') : substr($value, 0, 10),
        );
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'customer_id' => 'integer',
            'type' => LoyaltyEntryType::class,
            'points' => 'integer',
            'balance_after' => 'integer',
            'basis_amount' => MoneyCast::class,
            'order_id' => 'integer',
            'source_id' => 'integer',
            'reason' => AdjustmentReason::class,
            'created_by' => 'integer',
            'created_at' => 'datetime',
        ];
    }
}
