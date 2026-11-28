<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Inbox\Enums\SavedReplyTriggerKind;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One trigger of a {@see SavedReply} (F2): `raw` as the owner wrote it, `normalized` the comparison
 * key ({@see \App\Domain\Inbox\Support\ReplyText}) — for an exact line the joined words, for a word
 * rule the sorted words joined with `+`. Unique per kind.
 *
 * @property int $id
 * @property int $saved_reply_id
 * @property SavedReplyTriggerKind $kind
 * @property string $raw
 * @property string $normalized
 * @property-read SavedReply $savedReply
 */
#[Table(name: 'saved_reply_triggers')]
final class SavedReplyTrigger extends Model
{
    public const int MAX_EXACT = 30;

    public const int MAX_WORD_RULES = 10;

    public const int MAX_LENGTH = 200;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['saved_reply_id', 'kind', 'raw', 'normalized'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['kind' => SavedReplyTriggerKind::class];
    }

    /** @return BelongsTo<SavedReply, $this> */
    public function savedReply(): BelongsTo
    {
        return $this->belongsTo(SavedReply::class);
    }

    /** @return list<string> a word rule's words */
    public function ruleWords(): array
    {
        return array_values(array_filter(explode('+', $this->normalized), static fn (string $w): bool => $w !== ''));
    }
}
