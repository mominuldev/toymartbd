<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Domain\Content\Blocks\Services\LayoutChecker;
use App\Domain\Content\Blocks\Services\LayoutComparer;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The checks before publishing. `errors` stop a publish; `warnings` do not. A problem's `path` is
 * relative to the section's content, or the name of one of its settings; a problem without a
 * `uuid` is about the whole page. `changes` is null before the first publication.
 *
 * @phpstan-import-type Problem from LayoutChecker
 * @phpstan-import-type Comparison from LayoutComparer
 *
 * @property array{lock_version: int, next_version: int, errors: list<Problem>, warnings: list<Problem>, changes: Comparison|null, schedule: array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null}|null} $resource
 */
#[SchemaName('CmsLayoutCheck')]
final class CmsLayoutCheckResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $changes = $this->resource['changes'];

        return [
            /** @var int */
            'lock_version' => $this->resource['lock_version'],
            /** @var int */
            'next_version' => $this->resource['next_version'],
            /** @var list<array{uuid: string|null, type: string|null, label: string|null, path: string|null, message: string}> */
            'errors' => $this->resource['errors'],
            /** @var list<array{uuid: string|null, type: string|null, label: string|null, path: string|null, message: string}> */
            'warnings' => $this->resource['warnings'],
            /** @var CmsLayoutComparisonResource|null */
            'changes' => $changes === null ? null : new CmsLayoutComparisonResource($changes),
            /** @var array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null}|null */
            'schedule' => $this->resource['schedule'],
        ];
    }
}
