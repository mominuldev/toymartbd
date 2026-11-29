<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An inbox saved reply (docs/_design/10-inbox-free-replies.md, F1; Figma B · 48). Shared with the
 * team when `owner_user_id` is null (written with inbox.manage_saved_replies), otherwise private
 * to its owner (written with inbox.reply). Written only by the saved-reply Actions; archived,
 * never deleted.
 *
 * @property int $id
 * @property string $name
 * @property string $shortcut
 * @property string|null $folder
 * @property int|null $owner_user_id
 * @property bool $auto_send
 * @property bool $comment_enabled
 * @property string|null $comment_public_text
 * @property list<string>|null $comment_variants
 * @property int $comment_use_count
 * @property int $use_count
 * @property Carbon|null $last_used_at
 * @property Carbon|null $archived_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Collection<int, SavedReplyMessage> $messages
 * @property-read User|null $updater
 * @property-read Collection<int, SavedReplyTrigger> $triggers
 */
#[Table(name: 'saved_replies')]
final class SavedReply extends Model
{
    /** Saved replies in all (shared and private, archived included). */
    public const int MAX_REPLIES = 500;

    public const int MAX_MESSAGES = 5;

    public const int MAX_PRODUCTS = 3;

    /** F1b: photos, videos and voice notes per reply. */
    public const int MAX_MEDIA = 3;

    public const int MAX_BODY = 1000;

    /** F6: the public line and its other wordings under a Facebook comment. */
    public const int MAX_COMMENT_TEXT = 500;

    public const int MAX_COMMENT_VARIANTS = 10;

    /** A shortcut: starts with a letter or digit; lower-case letters, digits and dashes after it. */
    public const string SHORTCUT_PATTERN = '/^[a-z0-9][a-z0-9-]{0,39}$/';

    /** @var list<string> */
    protected $fillable = ['name', 'shortcut', 'folder', 'owner_user_id', 'auto_send', 'comment_enabled', 'comment_public_text', 'comment_variants', 'archived_at', 'created_by', 'updated_by'];

    /** @var array<string, mixed> */
    protected $attributes = ['use_count' => 0, 'auto_send' => false, 'comment_enabled' => false, 'comment_use_count' => 0];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'owner_user_id' => 'integer',
            'auto_send' => 'boolean',
            'comment_enabled' => 'boolean',
            'comment_variants' => 'array',
            'comment_use_count' => 'integer',
            'use_count' => 'integer',
            'last_used_at' => 'datetime',
            'archived_at' => 'datetime',
            'created_by' => 'integer',
            'updated_by' => 'integer',
        ];
    }

    /** @return HasMany<SavedReplyMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(SavedReplyMessage::class)->orderBy('position');
    }

    /** @return HasMany<SavedReplyTrigger, $this> */
    public function triggers(): HasMany
    {
        return $this->hasMany(SavedReplyTrigger::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function updater(): BelongsTo
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function isShared(): bool
    {
        return $this->owner_user_id === null;
    }

    /**
     * The replies that may answer a customer by themselves: shared, switched on, not archived.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeAutoAnswering(Builder $query): Builder
    {
        return $query->where('auto_send', true)->whereNull('owner_user_id')->whereNull('archived_at');
    }

    /**
     * F6: the replies that may answer a Facebook comment by themselves: shared, "Answer comments with
     * this" on, not archived.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeCommentAnswering(Builder $query): Builder
    {
        return $query->where('comment_enabled', true)->whereNull('owner_user_id')->whereNull('archived_at');
    }

    /**
     * F6: the public line and its other wordings, in order, blanks still `{key}`.
     *
     * @return list<string>
     */
    public function commentTexts(): array
    {
        $texts = [];
        foreach ([$this->comment_public_text, ...($this->comment_variants ?? [])] as $text) {
            if (is_string($text) && trim($text) !== '') {
                $texts[] = $text;
            }
        }

        return $texts;
    }

    /**
     * The replies a staff member may see: the team's and their own.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->where(static fn (Builder $q) => $q->whereNull('owner_user_id')->orWhere('owner_user_id', $user->id));
    }
}
