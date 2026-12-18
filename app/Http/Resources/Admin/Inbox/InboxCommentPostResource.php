<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Domain\Inbox\Models\InboxPost;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A Facebook post that received comments (F6) and the product it shows.
 *
 * @property InboxPost $resource
 */
#[SchemaName('InboxCommentPost')]
final class InboxCommentPostResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $p = $this->resource;

        return [
            'id' => $p->id,
            'platform' => $p->platform->value,
            /** @var string|null */
            'caption' => $p->caption,
            /** @var string|null */
            'permalink' => $p->permalink,
            /** @var array{id: int, name: string}|null */
            'product' => $p->product === null ? null : ['id' => $p->product->id, 'name' => $p->product->name],
            /** @var 'caption'|'staff'|null */
            'product_source' => $p->product_source,
        ];
    }
}
