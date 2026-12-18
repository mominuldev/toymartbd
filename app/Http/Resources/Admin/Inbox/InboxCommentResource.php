<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Enums\CommentAction;
use App\Domain\Inbox\Enums\CommentKind;
use App\Domain\Inbox\Enums\CommentStatus;
use App\Domain\Inbox\Models\InboxComment;
use App\Http\Resources\ApiResource;
use App\Models\User;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One Facebook comment on the Comments screen (F6). The phone a commenter wrote is NEVER returned in full
 * (rule 20): `phone_masked` only. `outcome` is what the free rules or the team did, for the chip:
 *
 *  - `answered_free` (a saved reply, `saved_reply.shortcut`), `thanked`, `answered_by_staff`;
 *  - `hidden_phone`, `hidden_blocked`, `hidden_complaint`, `hidden_by_staff`, `deleted_blocked`, `deleted`;
 *  - `flagged_complaint`, `needs_you`, `done`;
 *  - `waiting` — decided but not confirmed by Facebook yet (with no Page connected, it stays so);
 *  - `checking` — just arrived.
 *
 * @property InboxComment $resource
 */
#[SchemaName('InboxComment')]
final class InboxCommentResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource;
        $post = $c->post;
        $product = $post->product;
        $user = $request->user();

        return [
            'id' => $c->id,
            /** Where the comment was written. */
            'platform' => $post->platform->value,
            /** @var array{id: int, caption: string|null, permalink: string|null, product: array{id: int, name: string}|null, product_source: 'caption'|'staff'|null} */
            'post' => [
                'id' => $post->id,
                'caption' => $post->caption,
                'permalink' => $post->permalink,
                'product' => $product === null ? null : ['id' => $product->id, 'name' => $product->name],
                'product_source' => $post->product_source,
            ],
            /** A reply to another comment rather than to the post. */
            'is_reply' => $c->parent_external_id !== null,
            /** @var string|null */
            'commenter_name' => $c->commenter_name,
            /** @var string|null */
            'message' => $c->message,
            'commented_at' => $c->commented_at->toIso8601String(),
            /** @var 'question'|'praise'|'complaint'|'junk'|'other' */
            'kind' => $c->kind->value,
            /** @var 'to_check'|'answered'|'needs_you'|'hidden'|'deleted'|'done' */
            'status' => $c->status->value,
            /** @var 'answered_free'|'thanked'|'answered_by_staff'|'hidden_phone'|'hidden_blocked'|'hidden_complaint'|'hidden_by_staff'|'deleted_blocked'|'deleted'|'flagged_complaint'|'needs_you'|'done'|'waiting'|'checking' */
            'outcome' => self::outcome($c),
            /** @var array{id: int, shortcut: string}|null */
            'saved_reply' => $c->savedReply === null ? null : ['id' => $c->savedReply->id, 'shortcut' => $c->savedReply->shortcut],
            /** @var array{text: string, by: string|null, sent: bool}|null The public line under the comment; `by` null = the free rules. */
            'public_reply' => $c->public_reply_text === null ? null : [
                'text' => $c->public_reply_text,
                'by' => $c->replier?->name,
                'sent' => $c->public_reply_id !== null,
            ],
            /** The one private reply went to the person. */
            'private_replied' => $c->private_replied_at !== null,
            'is_hidden' => $c->is_hidden,
            /** @var string|null `017****5678` — never the full number (rule 20). */
            'phone_masked' => $c->maskedPhone(),
            'liked' => $c->liked_at !== null,
            'removed' => $c->removed_at !== null,
            /** @var string|null Facebook's refusal code, if the last call was refused. */
            'last_error' => $c->last_error,
            /** @var array{by: string|null, at: string}|null */
            'checked' => $c->checked_at === null ? null : ['by' => $c->checker?->name, 'at' => $c->checked_at->toIso8601String()],
            'can_act' => $user instanceof User && $user->can('act', $c),
        ];
    }

    public static function outcome(InboxComment $c): string
    {
        return match ($c->status) {
            CommentStatus::Deleted => $c->action === CommentAction::DeleteBlocked ? 'deleted_blocked' : 'deleted',
            CommentStatus::Hidden => match ($c->action) {
                CommentAction::HidePhone => 'hidden_phone',
                CommentAction::HideBlocked => 'hidden_blocked',
                CommentAction::HideComplaint => 'hidden_complaint',
                default => 'hidden_by_staff',
            },
            CommentStatus::Answered => $c->public_reply_by !== null ? 'answered_by_staff' : ($c->action === CommentAction::Thanks ? 'thanked' : 'answered_free'),
            CommentStatus::NeedsYou => $c->kind === CommentKind::Complaint ? 'flagged_complaint' : 'needs_you',
            CommentStatus::Done => 'done',
            CommentStatus::ToCheck => $c->action !== null || $c->public_reply_text !== null ? 'waiting' : 'checking',
        };
    }
}
