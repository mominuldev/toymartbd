<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A customer question no saved reply answered for free (F4; docs/_design/10-inbox-free-replies.md
 * §10). A rebuildable projection of inbound text — written only by
 * {@see \App\Domain\Inbox\Actions\RecordUnansweredQuestions} and
 * {@see \App\Domain\Inbox\Actions\RebuildUnansweredQuestions}; staff only dismiss one.
 *
 * @property int $id
 * @property string $normalized
 * @property string $sample
 * @property int $count
 * @property Carbon $first_seen_at
 * @property Carbon $last_seen_at
 * @property int|null $last_conversation_id
 * @property int|null $last_message_id
 * @property Carbon|null $dismissed_at
 * @property int|null $count_at_dismiss
 */
#[Table(name: 'inbox_unanswered_questions')]
final class UnansweredQuestion extends Model
{
    /** The list shows questions asked within this many days. */
    public const int WINDOW_DAYS = 30;

    /** A dismissed question comes back once it has been asked this many more times. */
    public const int RETURN_AFTER = 3;

    /** A message longer than this is a conversation, not a question to teach. */
    public const int MAX_WORDS = 12;

    public const int MAX_SAMPLE = 500;

    public $timestamps = false;

    /** @var list<string> */
    protected $fillable = ['normalized', 'sample', 'count', 'first_seen_at', 'last_seen_at', 'last_conversation_id', 'last_message_id', 'dismissed_at', 'count_at_dismiss'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'count' => 'integer',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'last_conversation_id' => 'integer',
            'last_message_id' => 'integer',
            'dismissed_at' => 'datetime',
            'count_at_dismiss' => 'integer',
        ];
    }

    /**
     * Not dismissed and asked within the last {@see self::WINDOW_DAYS} days.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('dismissed_at')->where('last_seen_at', '>=', now()->subDays(self::WINDOW_DAYS));
    }
}
