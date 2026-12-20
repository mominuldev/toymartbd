<?php

declare(strict_types=1);

namespace App\Domain\Risk\Enums;

/**
 * How a courier's (or all couriers') delivery record for a phone reads, from the delivered share
 * alone (Figma `FraudCheck / CourierCard`, Band). Computed here, never in the browser (rule 1).
 * It describes the COURIERS' record and is never added to our own risk score (rule 24), and it
 * never holds or cancels anything by itself (rules 23, 24b).
 *
 * Trusted ≥ 90 % · Good 75–89 % · Watch 50–74 % · Risky < 50 % · NoRecord: no parcel to judge.
 */
enum DeliveryBand: string
{
    case Trusted = 'trusted';
    case Good = 'good';
    case Watch = 'watch';
    case Risky = 'risky';
    case NoRecord = 'no_record';

    /** @param  int|null  $rate  delivered share, whole percent */
    public static function fromRate(?int $rate): self
    {
        return match (true) {
            $rate === null => self::NoRecord,
            $rate >= 90 => self::Trusted,
            $rate >= 75 => self::Good,
            $rate >= 50 => self::Watch,
            default => self::Risky,
        };
    }
}
