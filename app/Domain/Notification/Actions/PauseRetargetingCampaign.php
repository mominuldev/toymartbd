<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Models\RetargetingCampaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Stops a scheduled or live campaign from queuing anything more (marketing.send_campaigns).
 * Messages already queued still go out — they were decided under consent and the cap.
 */
final class PauseRetargetingCampaign
{
    public function handle(RetargetingCampaign $campaign, int $userId): RetargetingCampaign
    {
        return DB::transaction(function () use ($campaign, $userId): RetargetingCampaign {
            $campaign = RetargetingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! in_array($campaign->status, [RetargetingStatus::Scheduled, RetargetingStatus::Live], true)) {
                throw ValidationException::withMessages(['status' => __('retargeting.errors.not_pausable')]);
            }
            $campaign->forceFill(['status' => RetargetingStatus::Paused, 'paused_by' => $userId, 'paused_at' => now()])->save();

            return $campaign;
        });
    }
}
