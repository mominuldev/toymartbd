<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Services\CmsBlockMedia;
use Illuminate\Support\Facades\DB;

/** Removes a block from the draft and closes the gap. Published versions keep their copy. */
final class DeleteBlock
{
    public function handle(CmsBlock $block, ?int $userId = null): void
    {
        DB::transaction(static function () use ($block, $userId): void {
            $placement = $block->placement;
            $draft = CmsLayoutDraft::lockFor($placement); // first: serialises the writers of one draft
            $block->delete();

            foreach (CmsBlock::query()->inPlacement($placement)->lockForUpdate()->get()->values() as $index => $rest) {
                if ($rest->position !== $index) {
                    $rest->forceFill(['position' => $index])->save();
                }
            }
            CmsBlockMedia::syncDraft($placement); // Media Library "where used"
            $draft->bump($userId);
        });
    }
}
