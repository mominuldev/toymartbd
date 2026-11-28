<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Loyalty;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The loyalty program (Figma B · 50). While `saved` is false every value is the PLACEHOLDER
 * default (UI-UX-DESIGN-SPEC §10). Earn only (owner decision 2026-11-28): `redeem_available`,
 * `expiry_available`, `store_credit_available` and `review_bonus_available` are false until
 * those parts are built. `example` is the server's own calculation for ৳1,950 of goods at the
 * first tier with the saved settings — the admin never computes points.
 *
 * @property array{program: LoyaltyProgram, saved: bool, updated_at: string|null, updated_by: array{id: int, name: string}|null, example: array{basis: string, points: int}} $resource
 */
#[SchemaName('LoyaltySettings')]
final class LoyaltySettingsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $program = $this->resource['program'];

        return [
            /** @var bool */
            'enabled' => $program->enabled,
            /** @var int */
            'points_per_100' => $program->pointsPer100,
            /** @var 'down'|'nearest' */
            'rounding' => $program->rounding->value,
            /**
             * Always true: website, Messenger, WhatsApp, phone and admin orders earn.
             *
             * @var bool
             */
            'earn_online' => $program->earnOnline,
            /** @var bool */
            'earn_pos' => $program->earnPos,
            /** @var bool */
            'first_order_bonus_enabled' => $program->firstOrderBonusEnabled,
            /** @var int */
            'first_order_bonus_points' => $program->firstOrderBonusPoints,
            /** @var int */
            'adjust_limit_points' => $program->adjustLimitPoints,
            'tiers' => LoyaltyTierResource::collection($program->tiers),
            /**
             * False while the placeholder defaults apply.
             *
             * @var bool
             */
            'saved' => $this->resource['saved'],
            /** @var string|null */
            'updated_at' => $this->resource['updated_at'],
            /** @var array{id: int, name: string}|null */
            'updated_by' => $this->resource['updated_by'],
            /** @var array{basis: string, points: int} */
            'example' => $this->resource['example'],
            /** @var false */
            'redeem_available' => false,
            /** @var false */
            'expiry_available' => false,
            /** @var false */
            'store_credit_available' => false,
            /** @var false */
            'review_bonus_available' => false,
        ];
    }
}
