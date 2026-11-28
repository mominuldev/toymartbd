<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Enums\Permission;
use App\Models\User;

/**
 * Retargeting campaigns (B · 52 / B · 53). Reading campaigns, figures and reach:
 * marketing.view. Building, editing, deleting a draft and sending a test to a staff number:
 * marketing.manage. The steps that let messages reach customers — Schedule (and resume) and
 * Pause — need marketing.send_campaigns: nothing reaches a customer without it.
 */
final class RetargetingCampaignPolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::MarketingView);
    }

    public function view(User $user): bool
    {
        return $this->allows($user, Permission::MarketingView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::MarketingManage);
    }

    public function update(User $user): bool
    {
        return $this->allows($user, Permission::MarketingManage);
    }

    public function delete(User $user): bool
    {
        return $this->allows($user, Permission::MarketingManage);
    }

    public function test(User $user): bool
    {
        return $this->allows($user, Permission::MarketingManage);
    }

    public function schedule(User $user): bool
    {
        return $this->allows($user, Permission::MarketingSendCampaigns);
    }

    public function pause(User $user): bool
    {
        return $this->allows($user, Permission::MarketingSendCampaigns);
    }
}
