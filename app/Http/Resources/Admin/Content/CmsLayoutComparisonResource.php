<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Domain\Content\Blocks\Services\LayoutComparer;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * What changed between two states of a layout. `moved` is the smallest set of moves, with 1-based
 * positions. A change's `path` is a setting (`is_enabled`, `starts_at`) or `content.…`; `from`
 * and `to` are the stored values, whatever their type.
 *
 * @phpstan-import-type Comparison from LayoutComparer
 *
 * @property Comparison $resource
 */
#[SchemaName('CmsLayoutComparison')]
final class CmsLayoutComparisonResource extends ApiResource
{
    /**
     * @return array{
     *     added: list<array{uuid: string, type: string, label: string|null}>,
     *     removed: list<array{uuid: string, type: string, label: string|null}>,
     *     moved: list<array{uuid: string, type: string, label: string|null, from: int, to: int}>,
     *     changed: list<array{uuid: string, type: string, label: string|null, changes: list<array{path: string, from: mixed, to: mixed}>}>
     * }
     */
    public function toArray(Request $request): array
    {
        return [
            /** @var list<array{uuid: string, type: string, label: string|null}> */
            'added' => $this->resource['added'],
            /** @var list<array{uuid: string, type: string, label: string|null}> */
            'removed' => $this->resource['removed'],
            /** @var list<array{uuid: string, type: string, label: string|null, from: int, to: int}> */
            'moved' => $this->resource['moved'],
            /** @var list<array{uuid: string, type: string, label: string|null, changes: list<array{path: string, from: mixed, to: mixed}>}> */
            'changed' => $this->resource['changed'],
        ];
    }
}
