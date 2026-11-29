<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\CommentAction;
use App\Domain\Inbox\Enums\CommentKind;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Models\User;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One comment under a Facebook Page post (F6). Unique on the Graph comment id, so a webhook delivered
 * twice writes one row. Written by the comment Actions and {@see \App\Domain\Inbox\Jobs\RunCommentOperation};
 * never deleted (a comment removed on Facebook keeps its row as `deleted`). `phone` is E.164 and only
 * ever leaves this model masked ({@see self::maskedPhone()}, rule 20).
 *
 * @property int $id
 * @property string $external_id
 * @property int $post_id
 * @property string|null $parent_external_id
 * @property string|null $commenter_id
 * @property string|null $commenter_name
 * @property string|null $message
 * @property Carbon $commented_at
 * @property CommentKind $kind
 * @property CommentStatus $status
 * @property CommentAction|null $action
 * @property int|null $saved_reply_id
 * @property string|null $public_reply_text
 * @property int|null $public_reply_by
 * @property string|null $public_reply_id
 * @property Carbon|null $public_replied_at
 * @property string|null $private_reply_text
 * @property string|null $private_reply_id
 * @property Carbon|null $private_replied_at
 * @property bool $is_hidden
 * @property bool $phone_hidden
 * @property string|null $phone
 * @property int|null $customer_id
 * @property Carbon|null $liked_at
 * @property Carbon|null $removed_at
 * @property string|null $last_error
 * @property int|null $checked_by
 * @property Carbon|null $checked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read InboxPost $post
 * @property-read SavedReply|null $savedReply
 * @property-read User|null $checker
 * @property-read User|null $replier
 */
#[Table(name: 'inbox_comments')]
final class InboxComment extends Model
{
    public const int MAX_MESSAGE = 8000;

    /** @var list<string> */
    protected $fillable = [
        'external_id', 'post_id', 'parent_external_id', 'commenter_id', 'commenter_name', 'message', 'commented_at',
        'kind', 'status', 'action', 'saved_reply_id', 'public_reply_text', 'public_reply_by', 'public_reply_id', 'public_replied_at',
        'private_reply_text', 'private_reply_id', 'private_replied_at', 'is_hidden', 'phone_hidden', 'phone', 'customer_id',
        'liked_at', 'removed_at', 'last_error', 'checked_by', 'checked_at',
    ];

    /** @var array<string, mixed> */
    protected $attributes = ['kind' => 'other', 'status' => 'to_check', 'is_hidden' => false, 'phone_hidden' => false];

    /** @var list<string> */
    protected $hidden = ['phone'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'post_id' => 'integer',
            'commented_at' => 'datetime',
            'kind' => CommentKind::class,
            'status' => CommentStatus::class,
            'action' => CommentAction::class,
            'saved_reply_id' => 'integer',
            'public_reply_by' => 'integer',
            'public_replied_at' => 'datetime',
            'private_replied_at' => 'datetime',
            'is_hidden' => 'boolean',
            'phone_hidden' => 'boolean',
            'customer_id' => 'integer',
            'liked_at' => 'datetime',
            'removed_at' => 'datetime',
            'checked_by' => 'integer',
            'checked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<InboxPost, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(InboxPost::class, 'post_id');
    }

    /** @return BelongsTo<SavedReply, $this> */
    public function savedReply(): BelongsTo
    {
        return $this->belongsTo(SavedReply::class);
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    /** @return BelongsTo<User, $this> */
    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'public_reply_by');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** `017****5678` — the only form the number ever leaves the server in (rule 20). */
    public function maskedPhone(): ?string
    {
        return $this->phone === null ? null : (PhoneNumber::tryParse($this->phone)?->masked() ?? '***');
    }
}
