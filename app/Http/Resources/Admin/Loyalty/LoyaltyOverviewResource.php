<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Loyalty;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * The loyalty overview (Figma B · 49), every figure computed by the server (rule 1). Earn only
 * (owner decision 2026-11-28): no redemption, expiry or store-credit figures exist to show.
 *
 * @property array{enabled: bool, saved: bool, figures: array<string, mixed>, top_members: list<\App\Domain\Loyalty\Models\LoyaltyAccount>, recent: list<\App\Domain\Loyalty\Models\LoyaltyTransaction>} $resource
 */
#[SchemaName('LoyaltyOverview')]
final class LoyaltyOverviewResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        /** @var array{members: int, customers_with_delivered: int, members_share_percent: int, points_outstanding: int, repeat_rate: array{overall_percent: int|null, members_percent: int|null, others_percent: int|null}, tiers: list<array{code: string, name_en: string, name_bn: string, threshold: string, multiplier: string, perk_en: string|null, perk_bn: string|null, members: int, share_percent: int}>, flow: array{from: string, to: string, issued: int, reversed: int, adjusted: int, net: int}} $figures */
        $figures = $this->resource['figures'];

        return [
            /**
             * The program is switched on.
             *
             * @var bool
             */
            'enabled' => $this->resource['enabled'],
            /**
             * The owner has saved the settings (false: placeholder defaults).
             *
             * @var bool
             */
            'saved' => $this->resource['saved'],
            /** @var int */
            'members' => $figures['members'],
            /** @var int */
            'customers_with_delivered' => $figures['customers_with_delivered'],
            /**
             * Members as a share of customers with a delivered order, 0–100.
             *
             * @var int
             */
            'members_share_percent' => $figures['members_share_percent'],
            /** @var int */
            'points_outstanding' => $figures['points_outstanding'],
            /**
             * Share of customers with a delivered order who have two or more, 0–100 (null: nobody to count).
             *
             * @var array{overall_percent: int|null, members_percent: int|null, others_percent: int|null}
             */
            'repeat_rate' => $figures['repeat_rate'],
            /** @var list<array{code: string, name_en: string, name_bn: string, threshold: string, multiplier: string, perk_en: string|null, perk_bn: string|null, members: int, share_percent: int}> */
            'tiers' => $figures['tiers'],
            /**
             * Points in the last 30 Dhaka days (`from`, `to` are Y-m-d). Signed: `reversed` is ≤ 0.
             *
             * @var array{from: string, to: string, issued: int, reversed: int, adjusted: int, net: int}
             */
            'flow' => $figures['flow'],
            /** By delivered spend in the last 12 months, top 5. */
            'top_members' => LoyaltyMemberResource::collection($this->resource['top_members']),
            /** Newest 5 ledger rows. */
            'recent' => LoyaltyEntryResource::collection($this->resource['recent']),
        ];
    }
}
