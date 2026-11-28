<?php

declare(strict_types=1);

namespace App\Domain\Notification\Retargeting;

use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Services\AutomationSettings;
use App\Domain\Notification\Support\QuietHours;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;

/**
 * When a campaign may send: inside its own Dhaka send window AND outside the store's quiet
 * hours (Automations › quiet hours, 21:00–09:00 by default — locked for every campaign), and for
 * a dated campaign only on its day. A message due in quiet hours waits for the next allowed moment.
 */
final readonly class RetargetingWindow
{
    public function __construct(private AutomationSettings $settings) {}

    public function allows(RetargetingCampaign $campaign, CarbonImmutable $now): bool
    {
        $quiet = $this->settings->quietHours();
        if (QuietHours::contains($now, $quiet['from'], $quiet['to'])) {
            return false;
        }
        if ($campaign->timing === RetargetingTiming::Once && $campaign->send_on !== null
            && DhakaDate::dayOf($now) !== DhakaDate::dayOf($campaign->send_on)) {
            return false;
        }
        $t = DhakaDate::local($now)->format('H:i');

        return $campaign->window_from < $campaign->window_to
            ? $t >= $campaign->window_from && $t < $campaign->window_to
            : $t >= $campaign->window_from || $t < $campaign->window_to;
    }

    /** The first moment (15-minute steps, within 8 days) this campaign may send; null if none. */
    public function firstSend(RetargetingCampaign $campaign, CarbonImmutable $now): ?CarbonImmutable
    {
        $start = $now;
        if ($campaign->timing === RetargetingTiming::Once && $campaign->send_on !== null) {
            $day = CarbonImmutable::instance($campaign->send_on);
            $start = $day->greaterThan($now) ? $day : $now;
        }
        $at = $start->setSecond(0)->setMicrosecond(0);
        $minute = (int) $at->format('i');
        if ($minute % 15 !== 0) {
            $at = $at->addMinutes(15 - $minute % 15);
        }
        for ($i = 0; $i < 8 * 96; $i++) {
            if ($this->allows($campaign, $at)) {
                return $at;
            }
            $at = $at->addMinutes(15);
        }

        return null;
    }

    /** @return array{from: string, to: string} */
    public function quietHours(): array
    {
        return $this->settings->quietHours();
    }
}
