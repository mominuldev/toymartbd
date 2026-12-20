<?php

declare(strict_types=1);

namespace App\Domain\Seo\Contracts;

/**
 * A SeoSubjectProvider that can resolve many ids' current slug and path in one query, so the
 * redirect map is not built with one find() — and its eager loads — per renamed subject
 * (audit A-7). Optional: RedirectMap falls back to find() for a provider without it.
 */
interface SeoSubjectPaths
{
    /**
     * The current slug and path of each id that find() would return (the same scopes, any
     * status); ids it would not are absent.
     *
     * @param  list<int>  $ids
     * @return array<int, array{slug: string, path: string}>
     */
    public function pathsByIds(array $ids): array;
}
