<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Domain\Content\Blocks\Models\CmsLayoutSchedule;
use App\Domain\Content\Blocks\Services\LayoutSchedules;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A publish waiting for its time. `publish_at` is UTC; the builder shows it in Asia/Dhaka.
 *
 * @property CmsLayoutSchedule $resource
 */
#[SchemaName('CmsLayoutSchedule')]
final class CmsLayoutScheduleResource extends ApiResource
{
    /**
     * @return array{id: int, publish_at: string, note: string|null, created_by: array{id: int, name: string}|null}
     */
    public function toArray(Request $request): array
    {
        return LayoutSchedules::present($this->resource);
    }
}
