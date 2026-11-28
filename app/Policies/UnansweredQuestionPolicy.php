<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The inbox learning list, "Questions nobody answered for free" (rule 21; F4): read with
 * inbox.view, acted on (dismiss, add as a line to a shared reply) with inbox.manage_saved_replies —
 * the right that writes the shared replies' automatic triggers.
 */
final class UnansweredQuestionPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::InboxView);
    }

    public function view(User $user, Model $question): bool
    {
        return $this->allows($user, Permission::InboxView);
    }

    public function update(User $user, Model $question): bool
    {
        return $this->allows($user, Permission::InboxManageSavedReplies);
    }

    public function dismiss(User $user, Model $question): bool
    {
        return $this->update($user, $question);
    }
}
