<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;
use App\Policies\Attributes\NeverAllowed;

/**
 * Sign-in codes (P4-STO-11). No staff role may read or change them — they hold only hashes,
 * and nothing in the admin needs them. #[NeverAllowed]: super_admin is refused too (audit S-6).
 */
final class CustomerOtpPolicy extends Policy
{
    #[NeverAllowed]
    public function viewAny(User $user): bool
    {
        return false;
    }

    #[NeverAllowed]
    public function view(User $user): bool
    {
        return false;
    }
}
