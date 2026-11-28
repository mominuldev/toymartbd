<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Loyalty;

use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\DTOs\LoyaltyTier;
use App\Domain\Loyalty\Enums\RoundingMode;
use App\Domain\Loyalty\Models\LoyaltyAccount;
use App\Http\Requests\ApiFormRequest;
use App\Support\Money;
use Closure;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * `PUT /loyalty/settings` — the whole program (Figma B · 50); needs settings.update. Earn side
 * only (owner decision 2026-11-28): there are no redeem or expiry fields to send yet.
 */
final class UpdateLoyaltySettingsRequest extends ApiFormRequest
{
    public const int MAX_TIERS = 6;

    public function authorize(): bool
    {
        return $this->user()?->can('updateSettings', LoyaltyAccount::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Program on: delivered orders earn points. Off: nothing new is earned; balances are kept. */
            'enabled' => ['required', 'boolean'],
            /** Whole points per ৳100 of delivered goods value after discounts (delivery excluded), e.g. `1`. */
            'points_per_100' => ['required', 'integer', 'min:0', 'max:100'],
            'rounding' => ['required', 'string', Rule::in(RoundingMode::values())],
            /** Counter (POS) sales earn too. A sale needs a known customer with a valid phone. */
            'earn_pos' => ['required', 'boolean'],
            'first_order_bonus_enabled' => ['required', 'boolean'],
            /** Points credited with a customer's first delivered order, e.g. `200`. */
            'first_order_bonus_points' => ['required', 'integer', 'min:0', 'max:100000'],
            /** The most points staff other than the owner may add or deduct at once, e.g. `1000`. */
            'adjust_limit_points' => ['required', 'integer', 'min:0', 'max:1000000'],
            /** 1–6 tiers, lowest first; the first qualifies from ৳0. */
            'tiers' => ['required', 'array', 'min:1', 'max:'.self::MAX_TIERS],
            /** Stable id, e.g. `gold` (lowercase letters, digits, `_`). */
            'tiers.*.code' => ['required', 'string', 'regex:/^[a-z0-9_]{1,30}$/', 'distinct'],
            'tiers.*.name_en' => ['required', 'string', 'max:40'],
            'tiers.*.name_bn' => ['required', 'string', 'max:40'],
            /** Delivered spend in the last 12 months to qualify, in taka, e.g. `20000`. */
            'tiers.*.threshold' => ['required', 'string', 'regex:/^\d{1,12}(\.\d{1,2})?$/'],
            /** Points multiplier, e.g. `1.5`. */
            'tiers.*.multiplier' => ['required', 'string', 'regex:/^\d{1,2}(\.\d{1,2})?$/'],
            /** Shown to the customer only; no perk changes a price. */
            'tiers.*.perk_en' => ['nullable', 'string', 'max:80'],
            'tiers.*.perk_bn' => ['nullable', 'string', 'max:80'],
        ];
    }

    /** @return list<Closure(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $tiers = $this->input('tiers');
            if (! is_array($tiers) || $validator->errors()->isNotEmpty()) {
                return;
            }
            $previous = null;
            foreach (array_values($tiers) as $i => $tier) {
                $threshold = Money::of((string) ($tier['threshold'] ?? '0'));
                $multiplier = (string) ($tier['multiplier'] ?? '0');
                if ($i === 0 && ! $threshold->isZero()) {
                    $validator->errors()->add('tiers.0.threshold', (string) __('loyalty.first_tier_from_zero'));
                }
                if ($previous !== null && $threshold->compareTo($previous) <= 0) {
                    $validator->errors()->add("tiers.{$i}.threshold", (string) __('loyalty.tiers_ascending'));
                }
                if (bccomp($multiplier, '1', 2) < 0 || bccomp($multiplier, '10', 2) > 0) {
                    $validator->errors()->add("tiers.{$i}.multiplier", (string) __('loyalty.multiplier_range'));
                }
                $previous = $threshold;
            }
        }];
    }

    public function program(): LoyaltyProgram
    {
        /** @var list<array<string, mixed>> $tiers */
        $tiers = array_values((array) $this->input('tiers'));

        return new LoyaltyProgram(
            enabled: $this->boolean('enabled'),
            pointsPer100: $this->integer('points_per_100'),
            rounding: RoundingMode::from($this->string('rounding')->toString()),
            earnOnline: true,
            earnPos: $this->boolean('earn_pos'),
            firstOrderBonusEnabled: $this->boolean('first_order_bonus_enabled'),
            firstOrderBonusPoints: $this->integer('first_order_bonus_points'),
            adjustLimitPoints: $this->integer('adjust_limit_points'),
            tiers: array_map(static fn (array $row): LoyaltyTier => LoyaltyTier::fromArray(array_map(
                static fn (mixed $v): mixed => is_string($v) ? trim($v) : $v,
                $row,
            )), $tiers),
        );
    }
}
