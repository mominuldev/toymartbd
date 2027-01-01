<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Actions;

use App\Domain\Content\Blocks\DTOs\DraftBlock;
use App\Domain\Content\Blocks\Enums\BlockType;
use App\Domain\Content\Blocks\Exceptions\DraftConflict;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Services\CmsBlockMedia;
use App\Domain\Content\Blocks\Services\VideoLengths;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Saves a placement's whole draft in one go: sections are matched by uuid, so one save adds,
 * edits, moves and removes them, and the array order is the page order. A save based on an older
 * draft is refused (DraftConflict); one that changes nothing writes nothing and keeps the version.
 */
final class SaveLayoutDraft
{
    /**
     * @param  list<DraftBlock>  $blocks
     *
     * @throws DraftConflict
     * @throws ValidationException a uuid of another layout, or a changed type
     */
    public function handle(LayoutKey $placement, int $lockVersion, array $blocks, ?int $userId): void
    {
        DB::transaction(static function () use ($placement, $lockVersion, $blocks, $userId): void {
            $draft = CmsLayoutDraft::lockFor($placement); // first: serialises the writers of one draft
            $draft->assertVersion($lockVersion);

            $stored = CmsBlock::query()->inPlacement($placement)->lockForUpdate()->get()
                ->toBase() // an Eloquent collection's except() goes by id, not by uuid
                ->keyBy(static fn (CmsBlock $block): string => strtolower($block->uuid));
            self::assertIdentities($placement, $blocks, $stored->all());

            $removed = $stored->except(array_column($blocks, 'uuid'));
            if ($removed->isNotEmpty()) {
                CmsBlock::query()->whereKey($removed->pluck('id')->all())->delete();
            }

            $changed = $removed->isNotEmpty();
            foreach ($blocks as $position => $item) {
                $block = $stored->get($item->uuid) ?? new CmsBlock([
                    'uuid' => $item->uuid,
                    'placement' => $placement,
                    'type' => $item->type,
                    'content' => $item->type->schema()->normalize($item->type->schema()->defaults()),
                    'created_by' => $userId,
                ]);
                $changed = self::write($block, $item, $position, $userId) || $changed;
            }

            if ($changed) {
                CmsBlockMedia::syncDraft($placement); // Media Library "where used", once for the whole save
                $draft->bump($userId);
            }
        }, attempts: 3);
    }

    /** Whether the section was new or different. */
    private static function write(CmsBlock $block, DraftBlock $item, int $position, ?int $userId): bool
    {
        $attributes = $item->settings->attributes();
        $newContent = isset($attributes['content']) && ! self::sameJson($attributes['content'], $block->content);
        if (! $newContent) {
            unset($attributes['content']); // an equal value with other key order must not count as a change
        }

        $block->fill([...$attributes, 'position' => $position]);
        if ($block->exists && ! $block->isDirty()) {
            return false;
        }

        $added = ! $block->exists;
        $block->updated_by = $userId;
        $block->save();
        if ($block->type === BlockType::VideoReel && ($added || $newContent)) {
            VideoLengths::queueFor($block->content); // looked up after commit (rule 4)
        }

        return true;
    }

    /**
     * @param  list<DraftBlock>  $blocks
     * @param  array<array-key, CmsBlock>  $stored  by uuid
     */
    private static function assertIdentities(LayoutKey $placement, array $blocks, array $stored): void
    {
        $foreign = array_flip(CmsBlock::query()->whereIn('uuid', array_column($blocks, 'uuid'))
            ->where('placement', '!=', $placement->value)->pluck('uuid')->map(strtolower(...))->all());

        $errors = [];
        foreach ($blocks as $index => $item) {
            if (isset($foreign[$item->uuid])) {
                $errors["blocks.{$index}.uuid"] = (string) __('cms_draft.foreign_section');
            } elseif (isset($stored[$item->uuid]) && $stored[$item->uuid]->type !== $item->type) {
                $errors["blocks.{$index}.type"] = (string) __('cms_draft.type_fixed');
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
    }

    /** Equal as stored JSON: key order, `{}` or `[]`, and 4 or 4.0 make no difference. */
    public static function sameJson(mixed $a, mixed $b): bool
    {
        return self::canonical($a) === self::canonical($b);
    }

    private static function canonical(mixed $value): string
    {
        $sort = static function (mixed $value) use (&$sort): mixed {
            if (! is_array($value)) {
                return $value;
            }
            if (! array_is_list($value)) {
                ksort($value);
            }

            return array_map($sort, $value);
        };

        return json_encode($sort($value), JSON_THROW_ON_ERROR);
    }
}
