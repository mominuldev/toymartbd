<?php

declare(strict_types=1);

namespace App\Domain\Purchasing\Models;

use App\Models\User;
use App\Support\Casts\MoneyCast;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A mistaken supplier payment undone (DATABASE-DESIGN §3.2). Insert-only, like the payment
 * it reverses and the ledger entry it feeds (rule 8): the books carry the payment on its day
 * and the reversal on the day it was made. At most one per payment (UNIQUE).
 *
 * @property int $id
 * @property int $supplier_payment_id
 * @property int $supplier_id
 * @property int|null $purchase_id
 * @property Money $amount
 * @property Carbon $reversed_on
 * @property string $reason
 * @property int|null $reversed_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SupplierPayment $payment
 * @property-read User|null $reverser
 */
final class SupplierPaymentReversal extends Model
{
    /** `financial_transactions.source_type` for the mirror ledger entry a reversal writes. */
    public const string SOURCE_TYPE = 'supplier_payment_reversal';

    /** @var list<string> */
    protected $fillable = ['supplier_payment_id', 'supplier_id', 'purchase_id', 'amount', 'reversed_on', 'reason', 'reversed_by'];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('A supplier payment reversal is never changed.'));
        self::deleting(static fn (): never => throw new LogicException('A supplier payment reversal is never deleted.'));
    }

    /** @return BelongsTo<SupplierPayment, $this> */
    public function payment(): BelongsTo
    {
        return $this->belongsTo(SupplierPayment::class, 'supplier_payment_id');
    }

    /** @return BelongsTo<User, $this> */
    public function reverser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reversed_by');
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'supplier_payment_id' => 'integer',
            'supplier_id' => 'integer',
            'purchase_id' => 'integer',
            'reversed_by' => 'integer',
            'amount' => MoneyCast::class,
            'reversed_on' => 'date',
        ];
    }
}
