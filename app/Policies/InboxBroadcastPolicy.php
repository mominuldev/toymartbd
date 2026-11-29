<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Inbox › Broadcasts (F9, rule 21). Read with inbox.view. Writing, testing, sending, scheduling and
 * cancelling need marketing.send_campaigns AND inbox.reply: a broadcast is a marketing campaign that is
 * written into customers' chats. With the 7 default roles that is the owner and the manager.
 */
final class InboxBroadcastPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::InboxView);
    }

    public function view(User $user, Model $broadcast): bool
    {
        return $this->allows($user, Permission::InboxView);
    }

    public function create(User $user): bool
    {
        return $this->mayBroadcast($user);
    }

    public function update(User $user, Model $broadcast): bool
    {
        return $this->mayBroadcast($user);
    }

    public function send(User $user, Model $broadcast): bool
    {
        return $this->mayBroadcast($user);
    }

    public function cancel(User $user, Model $broadcast): bool
    {
        return $this->mayBroadcast($user);
    }

    private function mayBroadcast(User $user): bool
    {
        return $this->allows($user, Permission::MarketingSendCampaigns) && $this->allows($user, Permission::InboxReply);
    }
}
