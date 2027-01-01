<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Gives up the editing lock when this tab still holds it; anyone else's is left alone. */
final class ReleaseLayoutLock
{
    public function handle(LayoutKey $placement, User $user, string $token): void
    {
        DB::transaction(static function () use ($placement, $user, $token): void {
            $draft = CmsLayoutDraft::lockFor($placement);
            if ($draft->lock_token === $token && $draft->locked_by === $user->id) {
                $draft->forceFill(['locked_by' => null, 'lock_token' => null, 'locked_until' => null])->save();
            }
        }, attempts: 3);
    }
}
