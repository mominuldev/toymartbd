<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Content\Blocks\Enums\BlockType;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * What stands between a snapshot and its publication. The draft saves half-finished sections, so
 * this is where they are stopped: a switched-on section that breaks its schema is an ERROR when
 * it is new or changed since the live version, and only a WARNING when it is already live as it
 * is (an old section must not hold back an unrelated edit). Everything else is a warning.
 *
 * `path` is relative to the section's content (`slides.0.headline`); for a setting it is the
 * setting's name (`ends_at`).
 *
 * @phpstan-type Problem array{uuid: string|null, type: string|null, label: string|null, path: string|null, message: string}
 * @phpstan-type Snapshot list<array<string, mixed>>
 */
final class LayoutChecker
{
    public function __construct(private readonly LayoutComparer $comparer) {}

    /**
     * @param  Snapshot  $blocks
     * @param  Snapshot|null  $live  null before the first publication
     * @return array{errors: list<Problem>, warnings: list<Problem>}
     */
    public function check(array $blocks, ?array $live): array
    {
        $errors = [];
        $warnings = [];
        foreach ($this->failures($blocks, $live) as $failure) {
            $problem = self::problem($blocks[$failure['index']], $failure['path'], $failure['message']);
            if ($failure['blocking']) {
                $errors[] = $problem;
            } else {
                $warnings[] = $problem;
            }
        }

        return ['errors' => $errors, 'warnings' => [...$warnings, ...self::advice($blocks)]];
    }

    /**
     * @param  Snapshot  $blocks
     * @param  Snapshot|null  $live
     *
     * @throws ValidationException keyed `blocks.{index}.content.{path}`
     */
    public function assertPublishable(array $blocks, ?array $live): void
    {
        $messages = [];
        foreach ($this->failures($blocks, $live) as $failure) {
            if ($failure['blocking']) {
                $field = 'blocks.'.$failure['index'].'.content'.($failure['path'] === '' ? '' : '.'.$failure['path']);
                $messages[$field][] = $failure['message'];
            }
        }

        if ($messages !== []) {
            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * Schema failures of the switched-on sections, in page order.
     *
     * @param  Snapshot  $blocks
     * @param  Snapshot|null  $live
     * @return list<array{index: int, path: string, message: string, blocking: bool}>
     */
    private function failures(array $blocks, ?array $live): array
    {
        $touched = $this->comparer->touched($live ?? [], $blocks);
        $out = [];
        foreach ($blocks as $index => $block) {
            if (! self::enabled($block)) {
                continue;
            }
            foreach (StrictBlockValidator::errors($block) as $path => $messages) {
                foreach ($messages as $message) {
                    $out[] = ['index' => $index, 'path' => (string) $path, 'message' => $message, 'blocking' => isset($touched[self::uuid($block)])];
                }
            }
        }

        return $out;
    }

    /**
     * @param  Snapshot  $blocks
     * @return list<Problem>
     */
    private static function advice(array $blocks): array
    {
        if ($blocks === []) {
            return [self::pageProblem('empty')];
        }
        $enabled = array_values(array_filter($blocks, self::enabled(...)));
        if ($enabled === []) {
            return [self::pageProblem('nothing_enabled')];
        }

        $described = self::describedMedia($enabled);
        $now = CarbonImmutable::now('UTC');
        $out = [];
        foreach ($enabled as $block) {
            $content = self::content($block);
            array_push($out, ...self::visibility($block, $now));

            $type = BlockType::tryFrom(is_string($block['type'] ?? null) ? $block['type'] : '');
            if ($type === BlockType::Image && ! is_numeric($content['media_id'] ?? null)) {
                $out[] = self::problem($block, 'media_id', self::text('no_image'));
            }
            if ($type === BlockType::VideoReel && ($content['items'] ?? []) === []) {
                $out[] = self::problem($block, 'items', self::text('no_videos'));
            }

            $bare = self::imagesWithoutAlt($content, $described);
            if ($bare !== []) {
                $out[] = self::problem($block, $bare[0], self::text('image_without_alt', count($bare)));
            }

            $english = (bool) ($block['show_bn'] ?? true) ? self::missingBangla($content) : [];
            if ($english !== []) {
                $out[] = self::problem($block, $english[0], self::text('missing_bangla', count($english)));
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return list<Problem>
     */
    private static function visibility(array $block, CarbonImmutable $now): array
    {
        $starts = self::instant($block['starts_at'] ?? null);
        $ends = self::instant($block['ends_at'] ?? null);
        $out = [];
        if ($starts !== null && $ends !== null && $ends->lessThanOrEqualTo($starts)) {
            $out[] = self::problem($block, 'ends_at', self::text('window_reversed'));
        } elseif ($ends !== null && $ends->lessThanOrEqualTo($now)) {
            $out[] = self::problem($block, 'ends_at', self::text('window_over'));
        }
        if (! (bool) ($block['show_en'] ?? true) && ! (bool) ($block['show_bn'] ?? true)) {
            $out[] = self::problem($block, 'show_en', self::text('no_language'));
        }
        if (! (bool) ($block['show_mobile'] ?? true) && ! (bool) ($block['show_desktop'] ?? true)) {
            $out[] = self::problem($block, 'show_mobile', self::text('no_device'));
        }

        return $out;
    }

    /**
     * Paths of Bangla fields left empty beside a filled English one. Alt texts are left out:
     * they have their own check, and the library image may describe itself in Bangla.
     *
     * @param  array<array-key, mixed>  $content
     * @return list<string>
     */
    private static function missingBangla(array $content, string $prefix = ''): array
    {
        $out = [];
        foreach ($content as $key => $value) {
            if (is_array($value)) {
                array_push($out, ...self::missingBangla($value, $prefix.$key.'.'));
            } elseif ($key !== 'alt' && array_key_exists($key.'_bn', $content) && ! self::blank($value) && self::blank($content[$key.'_bn'])) {
                $out[] = $prefix.$key.'_bn';
            }
        }

        return $out;
    }

    /**
     * Paths of images described neither here nor in the media library.
     *
     * @param  array<array-key, mixed>  $content
     * @param  array<int, true>  $described  library images with an alt text of their own
     * @return list<string>
     */
    private static function imagesWithoutAlt(array $content, array $described, string $prefix = ''): array
    {
        $out = [];
        foreach ($content as $key => $value) {
            if ($key === 'media_id' && is_numeric($value)) {
                if (self::blank($content['alt'] ?? null) && ! isset($described[(int) $value])) {
                    $out[] = $prefix.(array_key_exists('alt', $content) ? 'alt' : 'media_id');
                }
            } elseif ($key === 'media_ids' && is_array($value)) {
                foreach ($value as $i => $id) {
                    if (is_numeric($id) && ! isset($described[(int) $id])) {
                        $out[] = $prefix.'media_ids.'.$i;
                    }
                }
            } elseif (is_array($value)) {
                array_push($out, ...self::imagesWithoutAlt($value, $described, $prefix.$key.'.'));
            }
        }

        return $out;
    }

    /**
     * @param  Snapshot  $blocks
     * @return array<int, true>
     */
    private static function describedMedia(array $blocks): array
    {
        $ids = [];
        foreach ($blocks as $block) {
            array_push($ids, ...CmsBlockMedia::mediaIds(self::content($block)));
        }
        if ($ids === []) {
            return [];
        }

        $out = [];
        foreach (Media::query()->whereIn('id', array_unique($ids))->get(['id', 'alt_text']) as $media) {
            if (! self::blank($media->alt_text)) {
                $out[$media->id] = true;
            }
        }

        return $out;
    }

    /** @param  array<string, mixed>  $block */
    private static function enabled(array $block): bool
    {
        return (bool) ($block['is_enabled'] ?? true);
    }

    /** @param  array<string, mixed>  $block */
    private static function uuid(array $block): string
    {
        return is_string($block['uuid'] ?? null) ? $block['uuid'] : '';
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<array-key, mixed>
     */
    private static function content(array $block): array
    {
        return is_array($block['content'] ?? null) ? $block['content'] : [];
    }

    private static function blank(mixed $value): bool
    {
        return $value === null || (is_string($value) && trim(strip_tags($value)) === '');
    }

    private static function instant(mixed $value): ?CarbonImmutable
    {
        return is_string($value) && $value !== '' ? CarbonImmutable::parse($value)->utc() : null;
    }

    private static function text(string $key, int $count = 1): string
    {
        return trans_choice('cms_layout.check.'.$key, $count, ['count' => $count]);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return Problem
     */
    private static function problem(array $block, string $path, string $message): array
    {
        return [...LayoutComparer::ref($block), 'path' => $path === '' ? null : $path, 'message' => $message];
    }

    /** @return Problem */
    private static function pageProblem(string $key): array
    {
        return ['uuid' => null, 'type' => null, 'label' => null, 'path' => null, 'message' => self::text($key)];
    }
}
