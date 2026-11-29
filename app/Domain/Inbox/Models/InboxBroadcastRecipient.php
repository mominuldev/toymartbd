<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One chat a broadcast reached or skipped (F9). Unique per (broadcast, conversation). Written by the
 * broadcast Actions and, when its message is sent, withdrawn or fails, through
 * {@see \App\Domain\Inbox\Actions\RecordBroadcastDelivery} from the send job.
 *
 * @property int $id
 * @property int $broadcast_id
 * @property int $conversation_id
 * @property BroadcastRecipientStatus $status
 * @property BroadcastSkipReason|null $skip_reason
 * @property list<int>|null $message_ids
 * @property Carbon|null $written_at
 * @property Carbon|null $sent_at
 * @property Carbon|null $replied_at
 * @property Carbon|null $ordered_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read InboxBroadcast $broadcast
 * @property-read Conversation $conversation
 */
#[Table(name: 'inbox_broadcast_recipients')]
final class InboxBroadcastRecipient extends Model
{
    /** @var list<string> */
    protected $fillable = [
        'broadcast_id', 'conversation_id', 'status', 'skip_reason', 'message_ids', 'written_at', 'sent_at', 'replied_at', 'ordered_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'queued'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'broadcast_id' => 'integer',
            'conversation_id' => 'integer',
            'status' => BroadcastRecipientStatus::class,
            'skip_reason' => BroadcastSkipReason::class,
            'message_ids' => 'array',
            'written_at' => 'datetime',
            'sent_at' => 'datetime',
            'replied_at' => 'datetime',
            'ordered_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<InboxBroadcast, $this> */
    public function broadcast(): BelongsTo
    {
        return $this->belongsTo(InboxBroadcast::class, 'broadcast_id');
    }

    /** @return BelongsTo<Conversation, $this> */
    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
