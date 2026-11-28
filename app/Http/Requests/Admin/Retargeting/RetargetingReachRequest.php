<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Retargeting;

use App\Domain\Notification\Models\RetargetingCampaign;

/**
 * `POST /retargeting/reach` — count who an (unsaved) campaign would reach right now, split by
 * consent, opt-out and the frequency cap, with the estimated cost and the message preview
 * (B · 53 reach bar, preview, "Before you schedule"). Reads only; marketing.view. Same fields as
 * the builder; the name may be empty while the campaign is being built.
 */
final class RetargetingReachRequest extends StoreRetargetingCampaignRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('viewAny', RetargetingCampaign::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['name' => ['nullable', 'string', 'max:120']] + parent::rules();
    }
}
