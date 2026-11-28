<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One customer visit's follow-up plan (F8). Written only by the follow-up Actions and, when a queued
 * reminder is withdrawn, by {@see \App\Domain\Inbox\Jobs\SendInboxMessage}. Unique per
 * (conversation, visit_started_at).
 *
 * @property int $id
 * @property int $conversation_id
 * @property Carbon $visit_started_at
 * @property Carbon $inbound_at
 * @property Carbon|null $judged_at
 * @property FollowUpTemperature $temperature
 * @property FollowUpStatus $status
 * @property int $step
 * @property Carbon|null $next_due_at
 * @property int|null $last_sent_message_id
 * @property Carbon|null $first_sent_at
 * @property Carbon|null $last_sent_at
 * @property FollowUpSkipReason|null $skip_reason
 * @property Carbon|null $replied_at
 * @property Carbon|null $ordered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Conversation $conversation
 */
#[Table(name: 'inbox_follow_ups')]
final class InboxFollowUp extends Model
{
    /** At most this many reminders per visit. */
    public const int MAX_STEPS = 2;

    /** @var list<string> */
    protected $fillable = [
        'conversation_id', 'visit_started_at', 'inbound_at', 'judged_at', 'temperature', 'status', 'step',
        'next_due_at', 'last_sent_message_id', 'first_sent_at', 'last_sent_at', 'skip_reason', 'replied_at', 'ordered_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['temperature' => 'none', 'status' => 'watching', 'step' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'conversation_id' => 'integer',
            'visit_started_at' => 'datetime',
            'inbound_at' => 'datetime',
            'judged_at' => 'datetime',
            'temperature' => FollowUpTemperature::class,
            'status' => FollowUpStatus::class,
            'step' => 'integer',
            'next_due_at' => 'datetime',
            'last_sent_message_id' => 'integer',
            'first_sent_at' => 'datetime',
            'last_sent_at' => 'datetime',
            'skip_reason' => FollowUpSkipReason::class,
            'replied_at' => 'datetime',
            'ordered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
