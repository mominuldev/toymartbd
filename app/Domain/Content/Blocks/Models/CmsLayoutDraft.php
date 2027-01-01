<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Models;

use App\Domain\Content\Blocks\Casts\LayoutKeyCast;
use App\Domain\Content\Blocks\Exceptions\DraftConflict;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A placement's draft as a whole: its version counter, who saved it last and who is editing it.
 * One row per placement, created by the first write; until then the draft is at version 1.
 *
 * Every Action that writes the draft, or freezes it into a version, calls lockFor() FIRST inside
 * its transaction: that row is what serialises two writers of one placement.
 *
 * @property int $id
 * @property LayoutKey $placement
 * @property int $lock_version
 * @property int|null $updated_by
 * @property CarbonImmutable|null $saved_at
 * @property int|null $locked_by
 * @property string|null $lock_token
 * @property CarbonImmutable|null $locked_until
 * @property-read User|null $editor
 * @property-read User|null $lockHolder
 */
final class CmsLayoutDraft extends Model
{
    protected $table = 'cms_layout_drafts';

    /** @var list<string> */
    protected $fillable = ['placement', 'lock_version', 'updated_by', 'saved_at', 'locked_by', 'lock_token', 'locked_until'];

    /** @var array<string, mixed> */
    protected $attributes = ['lock_version' => 1];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'placement' => LayoutKeyCast::class,
            'lock_version' => 'integer',
            'saved_at' => 'immutable_datetime',
            'locked_until' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    /** @return BelongsTo<User, $this> */
    public function lockHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /** The placement's row without locking it: an unsaved one at version 1 before the first write. */
    public static function current(LayoutKey $placement): self
    {
        return self::query()->where('placement', $placement->value)->first() ?? new self(['placement' => $placement]);
    }

    /**
     * The placement's row, `SELECT … FOR UPDATE`, created when missing. Inside a transaction, and
     * before any other read: the locking read comes first so that InnoDB takes the transaction's
     * snapshot only once the previous writer has committed.
     */
    public static function lockFor(LayoutKey $placement): self
    {
        $row = self::query()->where('placement', $placement->value)->lockForUpdate()->first();
        if ($row === null) {
            self::query()->insertOrIgnore(['placement' => $placement->value, 'lock_version' => 1, 'created_at' => now(), 'updated_at' => now()]);
            $row = self::query()->where('placement', $placement->value)->lockForUpdate()->firstOrFail();
        }

        return $row;
    }

    /** Refuse a write or a publish based on an older draft than the stored one; null = not checked. */
    public function assertVersion(?int $version): void
    {
        if ($version !== null && $version !== $this->lock_version) {
            throw new DraftConflict($this->placement);
        }
    }

    /** Record that the draft's blocks changed. */
    public function bump(?int $userId): void
    {
        $this->forceFill([
            'lock_version' => $this->lock_version + 1,
            'updated_by' => $userId,
            'saved_at' => CarbonImmutable::now('UTC'),
        ])->save();
    }

    /** Whether someone holds the advisory editing lock at this moment. */
    public function isLocked(): bool
    {
        return $this->locked_by !== null && $this->lock_token !== null && $this->locked_until?->isFuture() === true;
    }
}
