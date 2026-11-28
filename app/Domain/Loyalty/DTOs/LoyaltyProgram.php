<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\DTOs;

use App\Domain\Loyalty\Enums\RoundingMode;
use App\Support\Money;

/**
 * The owner-editable loyalty program (Figma B · 50), earn side only — owner decision
 * 2026-11-28: points are earned and shown but cannot be spent at checkout yet, so nothing
 * here touches PriceBreakdown, checkout or POS totals. Every default is a PLACEHOLDER
 * business value (UI-UX-DESIGN-SPEC §10) until the owner saves the page; see
 * {@see self::placeholder()}.
 */
final readonly class LoyaltyProgram
{
    /**
     * @param  list<LoyaltyTier>  $tiers  ordered by threshold, the first from ৳0
     */
    public function __construct(
        public bool $enabled,
        /** Whole points per ৳100 of delivered goods value (after discounts, delivery excluded). */
        public int $pointsPer100,
        public RoundingMode $rounding,
        /** Website, Messenger, WhatsApp, phone and admin orders. Always on (Figma "Always on"). */
        public bool $earnOnline,
        /** Counter sales; a sale needs a known customer with a valid phone to earn. */
        public bool $earnPos,
        public bool $firstOrderBonusEnabled,
        public int $firstOrderBonusPoints,
        /** The most points a non-owner may add or deduct in one adjustment. */
        public int $adjustLimitPoints,
        public array $tiers,
    ) {}

    /**
     * The defaults shown until the owner saves the page. PLACEHOLDERS, not decisions:
     * the program starts OFF so no customer earns at a sample rate; 1 point per ৳100, round
     * down, POS off, a 200-point first-order bonus, a 1,000-point staff adjustment limit and
     * the Member / Silver (৳8,000, 1.5×) / Gold (৳20,000, 2×) tiers are the Figma sample values.
     */
    public static function placeholder(): self
    {
        return new self(
            enabled: false,
            pointsPer100: 1,
            rounding: RoundingMode::Down,
            earnOnline: true,
            earnPos: false,
            firstOrderBonusEnabled: true,
            firstOrderBonusPoints: 200,
            adjustLimitPoints: 1000,
            tiers: [
                new LoyaltyTier('member', 'Member', 'সদস্য', Money::of('0'), '1', null, null),
                new LoyaltyTier('silver', 'Silver', 'সিলভার', Money::of('8000'), '1.5', 'Free gift wrap', 'ফ্রি গিফট র‍্যাপ'),
                new LoyaltyTier('gold', 'Gold', 'গোল্ড', Money::of('20000'), '2', 'Free delivery in Dhaka', 'ঢাকায় ফ্রি ডেলিভারি'),
            ],
        );
    }

    /** @param array<string, mixed> $value a saved `loyalty.program` setting */
    public static function fromArray(array $value): self
    {
        $default = self::placeholder();
        $tiers = [];
        foreach (is_array($value['tiers'] ?? null) ? $value['tiers'] : [] as $row) {
            if (is_array($row)) {
                /** @var array<string, mixed> $row */
                $tiers[] = LoyaltyTier::fromArray($row);
            }
        }
        usort($tiers, static fn (LoyaltyTier $a, LoyaltyTier $b): int => $a->threshold->compareTo($b->threshold));

        return new self(
            enabled: (bool) ($value['enabled'] ?? $default->enabled),
            pointsPer100: self::int($value['points_per_100'] ?? null, $default->pointsPer100),
            rounding: RoundingMode::tryFrom((string) ($value['rounding'] ?? '')) ?? $default->rounding,
            earnOnline: true,
            earnPos: (bool) ($value['earn_pos'] ?? $default->earnPos),
            firstOrderBonusEnabled: (bool) ($value['first_order_bonus_enabled'] ?? $default->firstOrderBonusEnabled),
            firstOrderBonusPoints: self::int($value['first_order_bonus_points'] ?? null, $default->firstOrderBonusPoints),
            adjustLimitPoints: self::int($value['adjust_limit_points'] ?? null, $default->adjustLimitPoints),
            tiers: $tiers === [] ? $default->tiers : $tiers,
        );
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'enabled' => $this->enabled,
            'points_per_100' => $this->pointsPer100,
            'rounding' => $this->rounding->value,
            'earn_online' => $this->earnOnline,
            'earn_pos' => $this->earnPos,
            'first_order_bonus_enabled' => $this->firstOrderBonusEnabled,
            'first_order_bonus_points' => $this->firstOrderBonusPoints,
            'adjust_limit_points' => $this->adjustLimitPoints,
            'tiers' => array_map(static fn (LoyaltyTier $t): array => $t->toArray(), $this->tiers),
        ];
    }

    /** The highest tier whose threshold the 12-month spend reaches (the first tier always applies). */
    public function tierFor(Money $spend12m): LoyaltyTier
    {
        $current = $this->tiers[0];
        foreach ($this->tiers as $tier) {
            if ($spend12m->compareTo($tier->threshold) >= 0) {
                $current = $tier;
            }
        }

        return $current;
    }

    /** The next tier above the one this spend reaches, or null at the top. */
    public function nextTierAfter(Money $spend12m): ?LoyaltyTier
    {
        foreach ($this->tiers as $tier) {
            if ($spend12m->compareTo($tier->threshold) < 0) {
                return $tier;
            }
        }

        return null;
    }

    private static function int(mixed $value, int $default): int
    {
        return is_int($value) ? $value : (is_string($value) && ctype_digit($value) ? (int) $value : $default);
    }
}
