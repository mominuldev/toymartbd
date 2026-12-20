<?php

declare(strict_types=1);

namespace App\Domain\Risk\Services;

use App\Models\Enums\SettingGroup;
use App\Models\Setting;

/**
 * Fraud & risk › Risk rules › Courier fraud check (owner request 2026-12-19): whether the
 * connected couriers' OWN official fraud checks (Steadfast's `/fraud_check/score`, rule 33b) are
 * used when BD Courier gives no answer — its plan limit is reached, it is down, its key is refused
 * or no key is saved. On by default. Settings key `risk.fraud_check`.
 */
final class FraudCheckSettings
{
    public const string KEY = 'risk.fraud_check';

    public function useCourierChecks(): bool
    {
        $doc = Setting::get(self::KEY, []);

        return ! is_array($doc) || ! array_key_exists('use_courier_checks', $doc) || (bool) $doc['use_courier_checks'];
    }

    public function save(bool $useCourierChecks, ?int $userId): void
    {
        Setting::put(self::KEY, ['use_courier_checks' => $useCourierChecks], SettingGroup::Risk, updatedBy: $userId);
    }
}
