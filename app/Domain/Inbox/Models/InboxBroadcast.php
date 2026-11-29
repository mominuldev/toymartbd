<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Queries\BroadcastStats;
use App\Domain\Inbox\Services\BroadcastAudience;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A broadcast to recent chatters (F9). Written only by the broadcast Actions. `audience` is the "Who"
 * section ({@see BroadcastAudience::normalise()}); `name`, `offer_note` and `offer_valid_until` are for
 * staff only — the customer receives the saved reply, nothing else.
 *
 * @phpstan-import-type AudienceValues from BroadcastAudience
 * @phpstan-import-type BroadcastCounts from BroadcastStats
 *
 * @property int $id
 * @property string $name
 * @property BroadcastStatus $status
 * @property array<string, mixed> $audience
 * @property int|null $saved_reply_id
 * @property string|null $offer_note
 * @property Carbon|null $offer_valid_until
 * @property Carbon|null $tested_at
 * @property int|null $tested_by
 * @property Carbon|null $scheduled_at
 * @property Carbon|null $started_at
 * @property Carbon|null $finished_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read SavedReply|null $savedReply
 */
#[Table(name: 'inbox_broadcasts')]
final class InboxBroadcast extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'name', 'status', 'audience', 'saved_reply_id', 'offer_note', 'offer_valid_until', 'tested_at', 'tested_by',
        'scheduled_at', 'started_at', 'finished_at', 'cancelled_at', 'cancelled_by', 'created_by', 'updated_by',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'draft'];

    /**
     * The counts, loaded by the controller for the resource ({@see BroadcastStats}); not a column.
     *
     * @var BroadcastCounts|null
     */
    public ?array $stats = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'status' => BroadcastStatus::class,
            'audience' => 'array',
            'saved_reply_id' => 'integer',
            'offer_valid_until' => 'datetime',
            'tested_at' => 'datetime',
            'tested_by' => 'integer',
            'scheduled_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
            'cancelled_at' => 'datetime',
            'cancelled_by' => 'integer',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /** @return AudienceValues */
    public function audienceValues(): array
    {
        return BroadcastAudience::normalise($this->audience);
    }

    /** @return BelongsTo<SavedReply, $this> */
    public function savedReply(): BelongsTo
    {
        return $this->belongsTo(SavedReply::class);
    }

    /** @return HasMany<InboxBroadcastRecipient, $this> */
    public function recipients(): HasMany
    {
        return $this->hasMany(InboxBroadcastRecipient::class, 'broadcast_id');
    }
}
