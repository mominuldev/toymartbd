<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Retargeting;

use App\Domain\Notification\Models\RetargetingCampaign;
use App\Support\PhoneNumber;

/**
 * `POST /retargeting/test` — send the builder's message, with sample values, to ONE staff number
 * (B · 53 "Send a test to my WhatsApp"); marketing.manage. `phone` is a Bangladesh mobile
 * (013–019, rule 30); `locale` picks the Bangla or English copy.
 */
final class RetargetingTestRequest extends StoreRetargetingCampaignRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('test', RetargetingCampaign::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^(?:\+?880|0)1[3-9]\d{8}$/'],
            'locale' => ['required', 'string', 'in:bn,en'],
            'template_key' => ['required', 'string', 'max:64'],
        ] + parent::rules();
    }

    public function phone(): PhoneNumber
    {
        return PhoneNumber::parse((string) $this->validated('phone'));
    }
}
