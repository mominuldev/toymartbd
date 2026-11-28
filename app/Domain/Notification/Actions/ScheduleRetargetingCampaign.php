<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Queries\RetargetingReach;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The one step that lets a campaign send (B · 53 "Schedule campaign", marketing.send_campaigns).
 * Refused while: the audience is not available yet; the channel cannot send (no active marketing
 * template; WhatsApp off or the template not approved by Meta; email); a dated campaign's day has
 * passed; or nobody can be reached right now (B · 54 "Schedule stays off until at least one
 * customer can receive it"). A trigger campaign goes `live`; a dated one waits as `scheduled`
 * until its Dhaka day. Resuming a paused campaign is scheduling it again.
 */
final readonly class ScheduleRetargetingCampaign
{
    public function __construct(private RetargetingMessage $message, private RetargetingReach $reach) {}

    public function handle(RetargetingCampaign $campaign, int $userId, ?CarbonImmutable $now = null): RetargetingCampaign
    {
        $now ??= CarbonImmutable::now();
        if (! in_array($campaign->status, [RetargetingStatus::Draft, RetargetingStatus::Paused], true)) {
            throw ValidationException::withMessages(['status' => __('retargeting.errors.not_schedulable')]);
        }
        if (! $campaign->audience->available()) {
            throw ValidationException::withMessages(['audience' => __('retargeting.errors.audience_unavailable')]);
        }
        $blocker = $this->message->blocker($campaign);
        if ($blocker !== null) {
            throw ValidationException::withMessages(['channel' => __('retargeting.errors.blocker.'.$blocker)]);
        }
        if ($campaign->timing === RetargetingTiming::Once && ($campaign->send_on === null || DhakaDate::dayOf($campaign->send_on) < DhakaDate::dayOf($now))) {
            throw ValidationException::withMessages(['send_on' => __('retargeting.errors.send_on_past')]);
        }
        if ($this->reach->count($campaign, $now)['reachable'] === 0) {
            throw ValidationException::withMessages(['audience' => __('retargeting.errors.nobody')]);
        }

        return DB::transaction(function () use ($campaign, $userId): RetargetingCampaign {
            $campaign = RetargetingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            $campaign->forceFill([
                'status' => $campaign->timing === RetargetingTiming::Once ? RetargetingStatus::Scheduled : RetargetingStatus::Live,
                'scheduled_by' => $userId,
                'scheduled_at' => now(),
                'paused_by' => null,
                'paused_at' => null,
            ])->save();

            return $campaign;
        });
    }
}
