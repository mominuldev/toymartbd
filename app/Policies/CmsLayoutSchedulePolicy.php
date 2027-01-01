<?php

declare(strict_types=1);

namespace App\Policies;

use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Models\Enums\Permission;
use App\Models\User;

/** Scheduled publishes of a layout: seen with content.view; set, replaced and cancelled with content.manage. */
final class CmsLayoutSchedulePolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->allows($user, Permission::ContentView);
    }

    public function view(User $user, CmsLayoutSchedule $schedule): bool
    {
        return $this->allows($user, Permission::ContentView);
    }

    public function create(User $user): bool
    {
        return $this->allows($user, Permission::ContentManage);
    }

    /** Class-level: the one pending schedule of a layout is cancelled by layout, not by id. */
    public function cancel(User $user): bool
    {
        return $this->allows($user, Permission::ContentManage);
    }
}
