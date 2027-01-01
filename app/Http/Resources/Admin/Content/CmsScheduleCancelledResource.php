<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Content;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Whether a scheduled publish was still waiting to be cancelled; false when there was none (it may
 * have gone live in the meantime).
 *
 * @property array{cancelled: bool} $resource
 */
#[SchemaName('CmsScheduleCancelled')]
final class CmsScheduleCancelledResource extends ApiResource
{
    /** @return array{cancelled: bool} */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
