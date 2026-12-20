<?php

declare(strict_types=1);

namespace App\Domain\Seo\Services;

use App\Domain\Seo\Contracts\SeoSubjectPaths;
use App\Domain\Seo\Models\Redirect;
use App\Domain\Seo\Models\SlugHistory;
use Illuminate\Support\Facades\Cache;

/**
 * The storefront's whole redirect table, resolved once on the server (docs/api/seo.md §3):
 * active manual redirects plus every `slug_history` row as a path, with
 *
 * - live URLs pruned (a live page always wins over a redirect),
 * - manual rows winning over automatic ones for the same source,
 * - chains collapsed (A → B → C is served A → C), and
 * - loops dropped.
 *
 * Cached; every write that changes it calls {@see self::forget()}. Renamed subjects are
 * resolved in bulk ({@see SeoSubjectPaths}), not with one find() each (audit A-7).
 *
 * @phpstan-type Entry array{id: int|null, from: string, to: string, status: int}
 */
final readonly class RedirectMap
{
    public const string CACHE_KEY = 'seo:redirect-map';

    public const int MAX_HOPS = 10;

    /** Seconds; every write that changes the map forgets it sooner. */
    public const int TTL = 300;

    /** Ids per bulk path query. */
    private const int CHUNK = 1000;

    public function __construct(private LivePaths $live, private SeoSubjects $subjects) {}

    public static function forget(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * The map, from cache. A miss is rebuilt under a lock, so concurrent requests after a
     * write or an expiry wait for one build instead of each running their own (audit A-7).
     *
     * @return list<Entry>
     */
    public function entries(): array
    {
        $cached = Cache::get(self::CACHE_KEY);
        if (is_array($cached)) {
            /** @var list<Entry> */
            return $cached;
        }

        /** @var list<Entry> */
        return Cache::lock(self::CACHE_KEY.':build', 60)->block(30, function (): array {
            $cached = Cache::get(self::CACHE_KEY);
            if (is_array($cached)) {
                return $cached;
            }
            $entries = $this->build();
            Cache::put(self::CACHE_KEY, $entries, self::TTL);

            return $entries;
        });
    }

    /** @return list<Entry> */
    public function build(): array
    {
        /** @var array<string, Entry> $map */
        $map = [];

        /** @var list<array{type: string, id: int, old_slug: string}> $history */
        $history = [];
        $ids = [];
        foreach (SlugHistory::query()->orderBy('id')->toBase()->cursor() as $row) {
            $history[] = ['type' => (string) $row->sluggable_type, 'id' => (int) $row->sluggable_id, 'old_slug' => (string) $row->old_slug];
            $ids[(string) $row->sluggable_type][(int) $row->sluggable_id] = true;
        }

        $current = $this->currentPaths($ids);
        foreach ($history as $row) {
            $subject = $current[$row['type']][$row['id']] ?? null;
            if ($subject === null || ! str_ends_with($subject['path'], '/'.$subject['slug'])) {
                continue;
            }
            $from = substr($subject['path'], 0, -strlen($subject['slug'])).$row['old_slug'];
            if ($from !== $subject['path']) {
                $map[$from] = ['id' => null, 'from' => $from, 'to' => $subject['path'], 'status' => 301];
            }
        }

        foreach (Redirect::query()->where('is_active', true)->orderBy('id')->cursor() as $row) {
            $map[$row->from_path] = ['id' => $row->id, 'from' => $row->from_path, 'to' => $row->to_path, 'status' => $row->status_code];
        }

        foreach ($this->live->liveAmong(array_keys($map)) as $path) {
            unset($map[$path]);
        }

        $resolved = [];
        foreach ($map as $from => $entry) {
            $final = self::follow($map, $entry['to'], $from);
            if ($final === null || PathNormalizer::targetPath($final) === $from) {
                continue; // a loop: never serve it
            }
            $resolved[] = ['id' => $entry['id'], 'from' => $from, 'to' => $final, 'status' => $entry['status']];
        }

        usort($resolved, static fn (array $a, array $b): int => strcmp($a['from'], $b['from']));

        return $resolved;
    }

    /**
     * The current slug and path of every renamed subject: one query per type and CHUNK ids
     * where the provider resolves in bulk (SeoSubjectPaths), find() per subject otherwise.
     * A subject that no longer exists is absent.
     *
     * @param  array<string, array<int, true>>  $ids  type → id set
     * @return array<string, array<int, array{slug: string, path: string}>>
     */
    private function currentPaths(array $ids): array
    {
        $paths = [];
        foreach ($ids as $type => $set) {
            $provider = $this->subjects->for($type);
            if ($provider === null) {
                continue;
            }
            $list = array_keys($set);
            if ($provider instanceof SeoSubjectPaths) {
                foreach (array_chunk($list, self::CHUNK) as $chunk) {
                    $paths[$type] = ($paths[$type] ?? []) + $provider->pathsByIds($chunk);
                }

                continue;
            }
            foreach ($list as $id) {
                $subject = $provider->find($id);
                if ($subject !== null) {
                    $paths[$type][$id] = ['slug' => $subject->slug, 'path' => $subject->path];
                }
            }
        }

        return $paths;
    }

    /**
     * Follow `$target` through `$map` to its final destination; null on a loop back to
     * `$origin` or past MAX_HOPS.
     *
     * @param  array<string, array{to: string}>  $map
     */
    public static function follow(array $map, string $target, string $origin): ?string
    {
        $seen = [$origin => true];

        for ($hop = 0; $hop < self::MAX_HOPS; $hop++) {
            $path = PathNormalizer::targetPath($target);
            if ($path === null || ! isset($map[$path])) {
                return $target;
            }
            if (isset($seen[$path])) {
                return null;
            }
            $seen[$path] = true;
            $target = $map[$path]['to'];
        }

        return null;
    }
}
