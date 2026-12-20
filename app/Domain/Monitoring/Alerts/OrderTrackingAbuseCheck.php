<?php

declare(strict_types=1);

namespace App\Domain\Monitoring\Alerts;

use App\Domain\Monitoring\Contracts\AlertCheck;
use App\Domain\Monitoring\DTOs\AlertResult;
use App\Domain\Monitoring\Enums\AlertSeverity;
use App\Domain\Monitoring\Services\MonitoringSettings;
use App\Domain\Ordering\Services\TrackingLookupGuard;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;

/**
 * Someone is guessing at public order tracking (audit S-2, owner decision 2026-12-21): today
 * (Dhaka) at least one order number reached TrackingLookupGuard's daily cap of failed look-ups.
 * Those orders answer 429 to tracking for the rest of the 24 hours; a real customer asking why
 * can be told their status by phone.
 */
final readonly class OrderTrackingAbuseCheck implements AlertCheck
{
    public function name(): string
    {
        return 'order_tracking_abuse';
    }

    public function severity(): AlertSeverity
    {
        return AlertSeverity::Warning;
    }

    public function evaluate(MonitoringSettings $settings, CarbonImmutable $now): AlertResult
    {
        $count = TrackingLookupGuard::cappedOn(DhakaDate::dayOf($now));

        return $count > 0
            ? AlertResult::firing('monitoring.summary.order_tracking_abuse', ['count' => $count, 'cap' => TrackingLookupGuard::FAILURES_PER_DAY])
            : AlertResult::ok();
    }

    public function sample(MonitoringSettings $settings): AlertResult
    {
        return AlertResult::firing('monitoring.summary.order_tracking_abuse', ['count' => 1, 'cap' => TrackingLookupGuard::FAILURES_PER_DAY]);
    }
}
