<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\DTOs\RetargetingCampaignData;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Support\DhakaDate;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Creates a campaign as a DRAFT, or edits a draft or paused one (B · 53 "Save draft"). Saving
 * never sends anything and never changes the status: only {@see ScheduleRetargetingCampaign}
 * does, with marketing.send_campaigns. A scheduled or live campaign must be paused first.
 * `send_on` arrives as a Dhaka date and is stored as that day's Dhaka midnight (rule 11).
 */
final class SaveRetargetingCampaign
{
    public function handle(RetargetingCampaignData $data, ?RetargetingCampaign $campaign, ?int $userId): RetargetingCampaign
    {
        return DB::transaction(function () use ($data, $campaign, $userId): RetargetingCampaign {
            $attributes = $data->attributes();
            $attributes['send_on'] = $data->sendOn === null ? null : DhakaDate::utcBounds($data->sendOn)[0];

            if ($campaign === null) {
                $campaign = RetargetingCampaign::draft($data);
                $campaign->forceFill(['created_by' => $userId, 'updated_by' => $userId])->save();

                return $campaign;
            }

            $campaign = RetargetingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if (! $campaign->status->editable()) {
                throw ValidationException::withMessages(['status' => __('retargeting.errors.not_editable')]);
            }
            $campaign->forceFill($attributes + ['updated_by' => $userId])->save();

            return $campaign;
        });
    }
}
