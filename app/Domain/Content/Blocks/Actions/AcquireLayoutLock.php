<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\DTOs\LayoutLock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Takes or renews the advisory editing lock for one browser tab (`$token`). Held by another tab,
 * the answer names that editor, unless `$force` takes it over. It lapses by itself when the tab
 * stops renewing it. It only tells people about each other: `lock_version` protects the data.
 */
final class AcquireLayoutLock
{
    public const int TTL_SECONDS = 90;

    public function handle(LayoutKey $placement, User $user, string $token, bool $force = false): LayoutLock
    {
        return DB::transaction(static function () use ($placement, $user, $token, $force): LayoutLock {
            $draft = CmsLayoutDraft::lockFor($placement);
            $mine = $draft->lock_token === $token && $draft->locked_by === $user->id;

            if ($draft->isLocked() && ! $mine && ! $force) {
                return new LayoutLock((string) $draft->lockHolder?->name, false, $draft->lock_version);
            }

            $draft->forceFill([
                'locked_by' => $user->id,
                'lock_token' => $token,
                'locked_until' => CarbonImmutable::now('UTC')->addSeconds(self::TTL_SECONDS),
            ])->save();

            return new LayoutLock($user->name, true, $draft->lock_version);
        }, attempts: 3);
    }
}
