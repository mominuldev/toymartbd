<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Domain\Content\Blocks\DTOs\LayoutLock;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Who is editing the draft: `mine` is true when the asking tab now holds the lock. `lock_version`
 * tells a waiting tab that the holder has saved.
 *
 * @property LayoutLock $resource
 */
#[SchemaName('CmsLayoutLock')]
final class CmsLayoutLockResource extends ApiResource
{
    /** @return array{name: string, mine: bool, lock_version: int} */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->resource->name,
            'mine' => $this->resource->mine,
            'lock_version' => $this->resource->lockVersion,
        ];
    }
}
