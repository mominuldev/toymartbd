<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Ordering\Models\CartFollowUp;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One staff call about an unfinished order (insert-only). Times are UTC ISO-8601.
 *
 * @property CartFollowUp $resource
 */
#[SchemaName('CartFollowUp')]
final class CartFollowUpResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $f = $this->resource;

        return [
            'id' => $f->id,
            /** @var 'no_answer'|'switched_off'|'call_back'|'will_order'|'not_interested'|'wrong_number' */
            'outcome' => $f->outcome->value,
            /** @var string|null */
            'note' => $f->note,
            /** @var string|null */
            'callback_at' => $f->callback_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            /** @var string|null */
            'by' => $f->user?->name,
            /** @var string|null */
            'created_at' => $f->created_at?->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }
}
