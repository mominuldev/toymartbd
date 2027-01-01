<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Content\Blocks\Enums\BlockType;
use App\Domain\Content\Blocks\Models\CmsBlock;
use App\Domain\Content\Blocks\Models\CmsLayoutDraft;
use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Models\CmsLayoutVersion;
use App\Domain\Content\Blocks\Services\CmsBlockMedia;
use App\Domain\Content\Blocks\Services\LayoutDraft;
use App\Domain\Content\Blocks\Services\VideoLengths;
use App\Domain\Content\Blocks\ValueObjects\LayoutKey;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;

/**
 * A section builder's state (the homepage or one page): the draft blocks in order, the live version (null before the
 * first publish), whether the draft differs from live, the block types the library offers with
 * their default content, and a thumbnail for every media id the draft references.
 *
 * `lock_version` is what a whole-draft save or a publish sends back; `lock` names whoever is
 * editing right now (docs/api/cms-blocks-draft.md).
 *
 * @property array{placement: string, draft: CmsLayoutDraft, blocks: Collection<int, CmsBlock>, live: CmsLayoutVersion|null, has_unpublished_changes: bool, schedule: array<string, mixed>|null, schedule_failure: CmsLayoutSchedule|null} $resource
 */
#[SchemaName('CmsHomeDraft')]
final class CmsHomeDraftResource extends ApiResource
{
    public static function forPlacement(LayoutKey $placement): self
    {
        return new self(app(LayoutDraft::class)->state($placement));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $state = $this->resource;
        $blocks = $state['blocks'];
        $live = $state['live'];
        $draft = $state['draft'];
        $editor = $draft->editor;
        $failure = $state['schedule_failure'];

        return [
            /** `home` or `page:{id}`. */
            'placement' => $state['placement'],
            /** @var int */
            'lock_version' => $draft->lock_version,
            /** @var string|null */
            'saved_at' => CmsBlockResource::iso($draft->saved_at),
            /** @var array{id: int, name: string}|null */
            'saved_by' => $editor === null ? null : ['id' => $editor->id, 'name' => $editor->name],
            /**
             * Whoever holds the editing lock; whether that is this tab is known only from `POST …/lock`.
             *
             * @var array{name: string, mine: false}|null
             */
            'lock' => $draft->isLocked() ? ['name' => (string) $draft->lockHolder?->name, 'mine' => false] : null,
            /** @var array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null}|null */
            'schedule' => $state['schedule'],
            /**
             * The last scheduled publish, when it failed; null again once something is published or scheduled.
             *
             * @var array{publish_at: string, reason: string}|null
             */
            'schedule_failure' => $failure === null ? null : ['publish_at' => CmsBlockResource::iso($failure->publish_at), 'reason' => (string) $failure->failure_reason],
            /** @var list<array<string, mixed>> */
            'blocks' => CmsBlockResource::collection($blocks)->resolve($request),
            /** @var array<string, mixed>|null */
            'live' => $live === null ? null : (new CmsLayoutVersionResource($live, $live->version))->resolve($request),
            /** @var bool */
            'has_unpublished_changes' => $state['has_unpublished_changes'],
            /** @var list<array{type: string, defaults: array<string, mixed>}> */
            'block_types' => array_map(static fn (BlockType $type): array => ['type' => $type->value, 'defaults' => $type->schema()->normalize($type->schema()->defaults())], BlockType::cases()),
            /** @var list<array{id: int, thumb_url: string|null, alt_text: string|null, alt_text_bn: string|null}> */
            'media' => self::media($blocks),
            /**
             * What is known about each video reel link's length (looked up after save; the editor's typed length wins on the storefront).
             *
             * @var list<array{url: string, seconds: int|null, status: 'pending'|'found'|'unavailable'|'failed'|'no_key'|'unsupported'}>
             */
            'video_lengths' => self::videoLengths($blocks),
        ];
    }

    /**
     * @param  Collection<int, CmsBlock>  $blocks
     * @return list<array{url: string, seconds: int|null, status: string}>
     */
    private static function videoLengths(Collection $blocks): array
    {
        $urls = [];
        foreach ($blocks as $block) {
            if ($block->type === BlockType::VideoReel) {
                $urls = [...$urls, ...VideoLengths::urls($block->content)];
            }
        }
        $out = [];
        foreach (VideoLengths::statusFor(array_values(array_unique($urls))) as $url => $row) {
            $out[] = ['url' => $url, 'seconds' => $row['seconds'], 'status' => $row['status']];
        }

        return $out;
    }

    /**
     * @param  Collection<int, CmsBlock>  $blocks
     * @return list<array{id: int, thumb_url: string|null, alt_text: string|null, alt_text_bn: string|null}>
     */
    private static function media(Collection $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            $ids = [...$ids, ...CmsBlockMedia::mediaIds($block->content)];
        }

        if ($ids === []) {
            return [];
        }

        return array_values(Media::query()->whereIn('id', array_unique($ids))->get()->map(static fn (Media $media): array => [
            'id' => $media->id,
            'thumb_url' => $media->url(320),
            'alt_text' => $media->alt_text,
            'alt_text_bn' => $media->alt_text_bn,
        ])->all());
    }
}
