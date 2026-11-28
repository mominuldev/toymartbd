<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\DTOs;

use App\Support\Money;

/**
 * One tier (Figma B · 50 "Tiers"): reached by delivered spend in the last 12 months, it
 * multiplies the points an order earns. `perk*` is display text only — no perk is applied
 * to a price (rule 1; owner decision 2026-11-28: checkout pricing stays untouched).
 */
final readonly class LoyaltyTier
{
    public function __construct(
        public string $code,
        public string $nameEn,
        public string $nameBn,
        public Money $threshold,
        /** A decimal string, e.g. `1.5`. */
        public string $multiplier,
        public ?string $perkEn,
        public ?string $perkBn,
    ) {}

    /** @param array<string, mixed> $row */
    public static function fromArray(array $row): self
    {
        $perkEn = $row['perk_en'] ?? null;
        $perkBn = $row['perk_bn'] ?? null;

        return new self(
            code: (string) ($row['code'] ?? ''),
            nameEn: (string) ($row['name_en'] ?? ''),
            nameBn: (string) ($row['name_bn'] ?? ''),
            threshold: Money::of(self::decimal($row['threshold'] ?? '0')),
            multiplier: self::decimal($row['multiplier'] ?? '1'),
            perkEn: is_string($perkEn) && trim($perkEn) !== '' ? trim($perkEn) : null,
            perkBn: is_string($perkBn) && trim($perkBn) !== '' ? trim($perkBn) : null,
        );
    }

    /** @return array{code: string, name_en: string, name_bn: string, threshold: string, multiplier: string, perk_en: string|null, perk_bn: string|null} */
    public function toArray(): array
    {
        return [
            'code' => $this->code,
            'name_en' => $this->nameEn,
            'name_bn' => $this->nameBn,
            'threshold' => $this->threshold->toDecimal(),
            'multiplier' => $this->multiplier,
            'perk_en' => $this->perkEn,
            'perk_bn' => $this->perkBn,
        ];
    }

    private static function decimal(mixed $value): string
    {
        $string = is_int($value) || is_float($value) || is_string($value) ? (string) $value : '0';

        return is_numeric($string) ? $string : '0';
    }
}
