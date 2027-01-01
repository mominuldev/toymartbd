<?php

declare(strict_types=1);

namespace App\Domain\Content\Blocks\Services;

use App\Domain\Content\Blocks\Enums\BlockType;

/**
 * What changed between two block snapshots (versions, the live page or the draft), oldest first.
 * Sections are matched by `uuid`. Settings are reported under their own name (`is_enabled`,
 * `starts_at`), content under `content.…` down to the single field (`content.slides.0.headline`).
 *
 * Key order never counts (MySQL reorders JSON keys), and neither does a content key an old
 * snapshot lacks because its block type gained it later: it is read as the type's default.
 *
 * @phpstan-type Snapshot list<array<string, mixed>>
 * @phpstan-type SectionRef array{uuid: string, type: string, label: string|null}
 * @phpstan-type Change array{path: string, from: mixed, to: mixed}
 * @phpstan-type Comparison array{
 *     added: list<SectionRef>,
 *     removed: list<SectionRef>,
 *     moved: list<array{uuid: string, type: string, label: string|null, from: int, to: int}>,
 *     changed: list<array{uuid: string, type: string, label: string|null, changes: list<Change>}>
 * }
 */
final class LayoutComparer
{
    private const array SETTINGS = ['label', 'is_enabled', 'show_en', 'show_bn', 'show_mobile', 'show_desktop', 'starts_at', 'ends_at'];

    /**
     * @param  Snapshot  $from
     * @param  Snapshot  $to
     * @return Comparison
     */
    public function compare(array $from, array $to): array
    {
        $before = self::byUuid($from);
        $after = self::byUuid($to);

        $changed = [];
        foreach ($after as $uuid => $block) {
            $changes = isset($before[$uuid]) ? $this->blockChanges($before[$uuid], $block) : [];
            if ($changes !== []) {
                $changed[] = [...self::ref($block), 'changes' => $changes];
            }
        }

        return [
            'added' => array_values(array_map(self::ref(...), array_diff_key($after, $before))),
            'removed' => array_values(array_map(self::ref(...), array_diff_key($before, $after))),
            'moved' => self::moved($before, $after),
            'changed' => $changed,
        ];
    }

    /**
     * The sections of `$to` that are new or changed since `$from` (a move alone is not a change).
     *
     * @param  Snapshot  $from
     * @param  Snapshot  $to
     * @return array<string, true> keyed by uuid
     */
    public function touched(array $from, array $to): array
    {
        $before = self::byUuid($from);
        $touched = [];
        foreach (self::byUuid($to) as $uuid => $block) {
            if (! isset($before[$uuid]) || $this->blockChanges($before[$uuid], $block) !== []) {
                $touched[$uuid] = true;
            }
        }

        return $touched;
    }

    /**
     * @param  array<string, mixed>  $from
     * @param  array<string, mixed>  $to
     * @return list<Change>
     */
    private function blockChanges(array $from, array $to): array
    {
        $changes = [];
        foreach (self::SETTINGS as $key) {
            array_push($changes, ...self::changes($from[$key] ?? null, $to[$key] ?? null, $key));
        }

        return [...$changes, ...self::changes(self::content($from), self::content($to), 'content')];
    }

    /** @return list<Change> */
    private static function changes(mixed $from, mixed $to, string $path): array
    {
        if (! is_array($from) || ! is_array($to)) {
            return self::same($from, $to) ? [] : [['path' => $path, 'from' => $from, 'to' => $to]];
        }

        $changes = [];
        foreach (array_keys($from + $to) as $key) {
            array_push($changes, ...self::changes($from[$key] ?? null, $to[$key] ?? null, $path.'.'.$key));
        }

        return $changes;
    }

    /** JSON storage may turn 4.0 into 4; every other type difference is a change. */
    private static function same(mixed $a, mixed $b): bool
    {
        if ((is_int($a) || is_float($a)) && (is_int($b) || is_float($b))) {
            return (float) $a === (float) $b;
        }

        return $a === $b;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<array-key, mixed>
     */
    private static function content(array $block): array
    {
        /** @var array<string, mixed> $content */
        $content = is_array($block['content'] ?? null) ? $block['content'] : [];
        $schema = BlockType::tryFrom(is_string($block['type'] ?? null) ? $block['type'] : '')?->schema();

        return $schema === null ? $content : self::withMissingKeys($content, $schema->normalize($content));
    }

    /**
     * Adds only the object keys `$value` does not have; a stored value, null included, is kept.
     *
     * @param  array<array-key, mixed>  $value
     * @param  array<array-key, mixed>  $complete
     * @return array<array-key, mixed>
     */
    private static function withMissingKeys(array $value, array $complete): array
    {
        $isList = array_is_list($value) && $value !== [];
        if ($isList && count($value) !== count($complete)) {
            return $value; // the normaliser dropped rows: positions no longer match
        }
        foreach ($complete as $key => $default) {
            if (array_key_exists($key, $value)) {
                if (is_array($value[$key]) && is_array($default)) {
                    $value[$key] = self::withMissingKeys($value[$key], $default);
                }
            } elseif (! $isList) {
                $value[$key] = $default;
            }
        }

        return $value;
    }

    /**
     * The smallest set of moves: the sections outside the longest run that kept its order.
     * `from` and `to` are 1-based positions in the whole page, hidden sections included.
     *
     * @param  array<string, array<string, mixed>>  $before
     * @param  array<string, array<string, mixed>>  $after
     * @return list<array{uuid: string, type: string, label: string|null, from: int, to: int}>
     */
    private static function moved(array $before, array $after): array
    {
        $oldOrder = array_flip(array_keys($before));
        $newOrder = array_flip(array_keys($after));
        $uuids = array_keys(array_intersect_key($after, $before));

        /** @var list<list<string>> $runs the longest ordered run ending at each section */
        $runs = [];
        $kept = [];
        foreach ($uuids as $i => $uuid) {
            $best = [];
            for ($j = 0; $j < $i; $j++) {
                if ($oldOrder[$uuids[$j]] < $oldOrder[$uuid] && count($runs[$j]) > count($best)) {
                    $best = $runs[$j];
                }
            }
            $runs[$i] = [...$best, $uuid];
            if (count($runs[$i]) > count($kept)) {
                $kept = $runs[$i];
            }
        }

        $moved = [];
        foreach (array_diff($uuids, $kept) as $uuid) {
            $moved[] = [...self::ref($after[$uuid]), 'from' => $oldOrder[$uuid] + 1, 'to' => $newOrder[$uuid] + 1];
        }

        return $moved;
    }

    /**
     * @param  Snapshot  $blocks
     * @return array<string, array<string, mixed>>
     */
    private static function byUuid(array $blocks): array
    {
        $out = [];
        foreach ($blocks as $block) {
            $uuid = $block['uuid'] ?? null;
            if (is_string($uuid)) {
                $out[$uuid] = $block;
            }
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $block
     * @return SectionRef
     */
    public static function ref(array $block): array
    {
        $label = $block['label'] ?? null;

        return [
            'uuid' => is_string($block['uuid'] ?? null) ? $block['uuid'] : '',
            'type' => is_string($block['type'] ?? null) ? $block['type'] : '',
            'label' => is_string($label) ? $label : null,
        ];
    }
}
