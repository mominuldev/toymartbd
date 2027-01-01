<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\DTOs;

use App\Domain\Content\Blocks\Enums\BlockType;

/**
 * A block ready for the storefront: visible now, in this locale. `content` is single-language
 * (`x_bn` folded into `x`, English as the fallback). `data` carries the records the block shows
 * (models), keyed per type — the HTTP resource turns them into JSON.
 *
 * `placeholder` (preview in the builder only) marks a section that is listed but not resolved.
 */
final readonly class ResolvedBlock
{
    /** Fails its type's full rules: still being filled in. */
    public const string INCOMPLETE = 'incomplete';

    /** Switched off in the builder. */
    public const string HIDDEN = 'hidden';

    /**
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public string $id,
        public BlockType $type,
        public bool $showMobile,
        public bool $showDesktop,
        public array $content,
        public array $data = [],
        public ?string $placeholder = null,
    ) {}
}
