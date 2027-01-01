<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\DTOs;

use App\Domain\Content\Blocks\Enums\BlockType;

/**
 * One section of a whole-draft save, in page order. `uuid` is its identity, made by the editor for
 * a new section. `settings` holds the supplied fields; no `content` in it means "as stored".
 */
final readonly class DraftBlock
{
    public function __construct(
        public string $uuid,
        public BlockType $type,
        public BlockSettings $settings,
    ) {}
}
