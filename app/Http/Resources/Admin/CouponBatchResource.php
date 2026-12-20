<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Marketing\Models\Coupon;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A generated coupon batch: `{batch, count, codes}` (audit S-10: the same fields as before).
 *
 * @property array{batch: string, coupons: list<Coupon>} $resource
 */
#[SchemaName('CouponBatch')]
final class CouponBatchResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var string */
            'batch' => $this->resource['batch'],
            /** @var int */
            'count' => count($this->resource['coupons']),
            /** @var list<string> */
            'codes' => array_map(static fn (Coupon $c): string => $c->code, $this->resource['coupons']),
        ];
    }
}
