<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Models;

use App\Domain\Content\Blocks\Casts\LayoutKeyCast;
use App\Domain\Content\Blocks\Enums\LayoutScheduleStatus;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A draft frozen to go live at `publish_at` (cms_layout_schedules). Written only by
 * ScheduleLayoutPublish, CancelLayoutSchedule, RunDueLayoutSchedules and LayoutPublisher.
 *
 * @property int $id
 * @property LayoutKey $placement
 * @property string|null $pending_placement
 * @property list<array<string, mixed>> $blocks
 * @property int $block_count
 * @property string $content_hash
 * @property CarbonImmutable $publish_at
 * @property string|null $note
 * @property LayoutScheduleStatus $status
 * @property string|null $failure_reason
 * @property int|null $published_version
 * @property int|null $created_by
 * @property CarbonImmutable|null $completed_at
 * @property-read User|null $creator
 */
final class CmsLayoutSchedule extends Model
{
    protected $table = 'cms_layout_schedules';

    /** @var list<string> */
    protected $fillable = [
        'placement', 'pending_placement', 'blocks', 'block_count', 'content_hash', 'publish_at', 'note',
        'status', 'failure_reason', 'published_version', 'created_by', 'completed_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'pending'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'placement' => LayoutKeyCast::class,
            'blocks' => 'array',
            'block_count' => 'integer',
            'publish_at' => 'immutable_datetime',
            'status' => LayoutScheduleStatus::class,
            'published_version' => 'integer',
            'completed_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @param  Builder<self>  $query */
    #[Scope]
    protected function pendingFor(Builder $query, LayoutKey $placement): void
    {
        $query->where('pending_placement', $placement->value);
    }

    /** Leaves `pending` for good; the placement is free for the next schedule. */
    public function finish(LayoutScheduleStatus $status, ?int $publishedVersion = null, ?string $failureReason = null): void
    {
        $this->forceFill([
            'status' => $status,
            'pending_placement' => null,
            'published_version' => $publishedVersion,
            'failure_reason' => $failureReason,
            'completed_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }
}
