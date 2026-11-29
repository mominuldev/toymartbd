<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Inbox\Models\InboxComment;
use App\Domain\Inbox\Models\InboxPost;
use App\Models\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Facebook Page comments and their posts (rule 21; docs/_design/10-inbox-free-replies.md, F6). inbox.view
 * reads the Comments screen; inbox.reply acts on a comment (Done, Reply publicly, Hide, Unhide, Delete) and
 * fixes a post's product; inbox.manage_saved_replies writes the comment rules ({@see self::manageRules()}).
 */
final class InboxCommentPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::InboxView);
    }

    public function view(User $user, Model $model): bool
    {
        return ($model instanceof InboxComment || $model instanceof InboxPost) && $this->allows($user, Permission::InboxView);
    }

    /** Done, reply publicly, hide, unhide, delete — and "Fix product" on a post. */
    public function act(User $user, Model $model): bool
    {
        return ($model instanceof InboxComment || $model instanceof InboxPost) && $this->allows($user, Permission::InboxReply);
    }

    public function manageRules(User $user): bool
    {
        return $this->allows($user, Permission::InboxManageSavedReplies);
    }
}
