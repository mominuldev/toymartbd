<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Risk;

use App\Domain\Ordering\Models\Order;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A held order after a person verified or rejected it: its id, order status and verification
 * status (audit S-10: the same three fields the endpoints answered before, now a Resource).
 *
 * @property Order $resource
 */
#[SchemaName('HeldOrderDecision')]
final class HeldOrderDecisionResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->resource->id,
            'status' => $this->resource->status->value,
            'verification_status' => $this->resource->verification_status->value,
        ];
    }
}
