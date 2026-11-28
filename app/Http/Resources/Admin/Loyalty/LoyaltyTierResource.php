<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Loyalty;

use App\Domain\Loyalty\DTOs\LoyaltyTier;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A tier as configured (Figma B · 50). The perk is display text only.
 *
 * @property LoyaltyTier $resource
 */
#[SchemaName('LoyaltyTier')]
final class LoyaltyTierResource extends ApiResource
{
    /** @return array{code: string, name_en: string, name_bn: string, threshold: string, multiplier: string, perk_en: string|null, perk_bn: string|null} */
    public function toArray(Request $request): array
    {
        return $this->resource->toArray();
    }
}
