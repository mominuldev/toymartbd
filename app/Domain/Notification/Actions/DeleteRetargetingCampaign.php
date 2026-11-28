<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Models\RetargetingCampaign;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Deletes a DRAFT (it never sent anything). A campaign that sent keeps its record and figures. */
final class DeleteRetargetingCampaign
{
    public function handle(RetargetingCampaign $campaign): void
    {
        DB::transaction(function () use ($campaign): void {
            $campaign = RetargetingCampaign::query()->lockForUpdate()->findOrFail($campaign->id);
            if ($campaign->status !== RetargetingStatus::Draft || $campaign->sends()->exists()) {
                throw ValidationException::withMessages(['status' => __('retargeting.errors.not_deletable')]);
            }
            $campaign->delete();
        });
    }
}
