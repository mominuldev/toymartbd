<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Inbox\Models\SavedReply;
use App\Models\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Inbox saved replies (rule 21; docs/_design/10-inbox-free-replies.md, F1). Anyone with inbox.view
 * sees the team's replies and their own; nobody sees another member's private reply. A shared
 * reply is written with inbox.manage_saved_replies; a private one by its owner with inbox.reply.
 * Sending one into a chat needs inbox.reply (ConversationPolicy::reply) and that the sender may
 * see it.
 */
final class SavedReplyPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::InboxView);
    }

    public function view(User $user, Model $reply): bool
    {
        return $reply instanceof SavedReply
            && $this->allows($user, Permission::InboxView)
            && ($reply->isShared() || $reply->owner_user_id === $user->id);
    }

    /** `$shared`: a team reply (inbox.manage_saved_replies) rather than the user's own (inbox.reply). */
    public function create(User $user, bool $shared = false): bool
    {
        return $this->allows($user, $shared ? Permission::InboxManageSavedReplies : Permission::InboxReply);
    }

    public function update(User $user, Model $reply): bool
    {
        if (! $reply instanceof SavedReply) {
            return false;
        }

        return $reply->isShared()
            ? $this->allows($user, Permission::InboxManageSavedReplies)
            : $reply->owner_user_id === $user->id && $this->allows($user, Permission::InboxReply);
    }

    public function archive(User $user, Model $reply): bool
    {
        return $this->update($user, $reply);
    }

    public function send(User $user, Model $reply): bool
    {
        return $this->view($user, $reply) && $this->allows($user, Permission::InboxReply);
    }
}
