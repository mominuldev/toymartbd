<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Services\LayoutSchedules;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use Illuminate\Support\Facades\DB;

/** Cancels the layout's waiting publish, if there is one. The draft is not touched. */
final class CancelLayoutSchedule
{
    public function handle(LayoutKey $placement): bool
    {
        return DB::transaction(static function () use ($placement): bool {
            CmsLayoutDraft::lockFor($placement);

            return LayoutSchedules::cancelPending($placement);
        });
    }
}
