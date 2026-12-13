<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Models;

use App\Domain\Ordering\Enums\FollowUpOutcome;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One staff call (or note) about an unfinished order — `cart_follow_ups`. Insert-only: the
 * history of who called, when, and what the customer said is the record.
 *
 * @property int $id
 * @property int $cart_id
 * @property FollowUpOutcome $outcome
 * @property string|null $note
 * @property Carbon|null $callback_at
 * @property int|null $user_id
 * @property Carbon|null $created_at
 * @property-read User|null $user
 */
final class CartFollowUp extends Model
{
    public const null UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = ['cart_id', 'outcome', 'note', 'callback_at', 'user_id'];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('A follow-up is insert-only.'));
        self::deleting(static fn (): never => throw new LogicException('A follow-up is insert-only.'));
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'cart_id' => 'integer',
            'outcome' => FollowUpOutcome::class,
            'callback_at' => 'datetime',
            'user_id' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
