<?php

declare(strict_types=1);

namespace Tests\Feature\Content\CmsBlocks\Draft;

use App\Domain\Content\Blocks\Enums\BlockType;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Content\CmsBlocks\CmsKit;

/** Shared helpers for the whole-draft save tests: the editor's view of a draft. */
final class DraftKit
{
    public const array FIELDS = ['uuid', 'type', 'label', 'content', 'is_enabled', 'show_en', 'show_bn', 'show_mobile', 'show_desktop', 'starts_at', 'ends_at'];

    /**
     * A section as the editor makes one.
     *
     * @param  array<string, mixed>  $content  merged over the type's defaults
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    public static function section(string $type, array $content = [], array $attributes = []): array
    {
        return [
            'uuid' => (string) Str::uuid(), 'type' => $type, 'label' => null,
            'content' => [...BlockType::from($type)->schema()->defaults(), ...$content],
            'is_enabled' => true, 'show_en' => true, 'show_bn' => true, 'show_mobile' => true, 'show_desktop' => true,
            'starts_at' => null, 'ends_at' => null, ...$attributes,
        ];
    }

    /** @return list<array<string, mixed>> the blocks of a draft response, as a save sends them back */
    public static function document(TestResponse $response): array
    {
        return array_map(static fn (array $block): array => array_intersect_key($block, array_flip(self::FIELDS)), $response->json('blocks'));
    }

    /** @param  list<array<string, mixed>>  $blocks */
    public static function save(int $version, array $blocks, string $base = CmsKit::ADMIN): TestResponse
    {
        return test()->putJson($base.'/draft', ['lock_version' => $version, 'blocks' => $blocks]);
    }
}
