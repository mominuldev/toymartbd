<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Seo;

use App\Domain\Seo\Models\SeoMeta;
use App\Http\Requests\ApiFormRequest;

/**
 * `GET /seo/search-console/performance` — needs seo.view (audit S-3).
 *
 * `days` keeps its old clamp to 7–90 rather than refusing a value outside it, so no caller that
 * worked before gets a 422 now; only a non-integer is refused.
 */
final class SearchConsolePerformanceRequest extends ApiFormRequest
{
    public const int MIN_DAYS = 7;

    public const int MAX_DAYS = 90;

    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', SeoMeta::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'days' => ['sometimes', 'integer'],
            'refresh' => ['sometimes', 'boolean'],
        ];
    }

    public function days(): int
    {
        return max(self::MIN_DAYS, min(self::MAX_DAYS, $this->integer('days', 28)));
    }

    /** Asked to skip the cache. The controller still limits how often that reaches Google. */
    public function refresh(): bool
    {
        return $this->boolean('refresh');
    }
}
