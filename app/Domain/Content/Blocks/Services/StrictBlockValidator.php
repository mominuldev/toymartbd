<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Content\Blocks\Enums\BlockType;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Schemas\BlockSchema;
use Illuminate\Support\Facades\Validator;

/**
 * The full rules of a section's type, applied to content that is already stored. A draft saves
 * half-finished sections (BlockSchema::draftRules()); this says what is still missing before the
 * section can be shown or published.
 */
final class StrictBlockValidator
{
    /**
     * @param  CmsBlock|array<string, mixed>  $snapshotBlock  a draft row or a block snapshot
     * @return array<string, list<string>> path relative to the content (`slides.0.headline`) → messages; empty = complete
     */
    public static function errors(CmsBlock|array $snapshotBlock): array
    {
        $type = $snapshotBlock instanceof CmsBlock ? $snapshotBlock->type : BlockType::tryFrom((string) ($snapshotBlock['type'] ?? ''));
        if ($type === null) {
            return ['type' => [(string) __('validation.enum', ['attribute' => 'type'])]];
        }

        $content = $snapshotBlock instanceof CmsBlock ? $snapshotBlock->content : ($snapshotBlock['content'] ?? null);
        $rules = $type->schema()->rules();
        $validator = Validator::make(is_array($content) ? $content : [], $rules, [], BlockSchema::attributeNames(array_keys($rules)));

        $errors = [];
        foreach ($validator->errors()->messages() as $path => $messages) {
            $errors[(string) $path] = array_values($messages);
        }

        return $errors;
    }
}
