<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Seo;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Search Console figures for one period. `is_demo` is true only in demo mode (the owner's
 * explicit switch); otherwise every figure is Google's, and `clicks_change` /
 * `impressions_change` compare with the previous period of the same length (0 when that
 * period has no data). `ctr` is a percentage (3.39 = 3.39%).
 *
 * @property array{
 *     summary: array{clicks: int, impressions: int, ctr: float, position: float, clicks_change: float, impressions_change: float},
 *     timeline: list<array{date: string, clicks: int, impressions: int, ctr: float, position: float}>,
 *     top_queries: list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}>,
 *     top_pages: list<array{page: string, clicks: int, impressions: int, ctr: float, position: float}>,
 *     period: array{start_date: string, end_date: string, days: int},
 *     is_demo: bool,
 *     fetched_at: string
 * } $resource
 */
#[SchemaName('SearchConsolePerformance')]
final class SearchConsolePerformanceResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var array{clicks: int, impressions: int, ctr: float, position: float, clicks_change: float, impressions_change: float} */
            'summary' => $this->resource['summary'],
            /** @var list<array{date: string, clicks: int, impressions: int, ctr: float, position: float}> */
            'timeline' => $this->resource['timeline'],
            /** @var list<array{query: string, clicks: int, impressions: int, ctr: float, position: float}> */
            'top_queries' => $this->resource['top_queries'],
            /** @var list<array{page: string, clicks: int, impressions: int, ctr: float, position: float}> */
            'top_pages' => $this->resource['top_pages'],
            /** @var array{start_date: string, end_date: string, days: int} */
            'period' => $this->resource['period'],
            /** @var bool */
            'is_demo' => $this->resource['is_demo'],
            /** @var string */
            'fetched_at' => $this->resource['fetched_at'],
        ];
    }
}
