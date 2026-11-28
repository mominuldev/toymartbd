<?php

declare(strict_types=1);

namespace App\Domain\Notification\DTOs;

/**
 * A campaign as the builder sends it (B · 53), validated by the FormRequest. Enum values are
 * plain strings here (this DTO sits in the NotificationContracts layer, which depends on Support
 * only). `filters`: `last_order`, `district_id`, `min_lifetime_value` (decimal string). The
 * coupon is resolved by Http (which may read Marketing) to its code: a campaign only NAMES it.
 */
final readonly class RetargetingCampaignData
{
    /** @param  array{last_order?: string|null, district_id?: int|null, min_lifetime_value?: string|null}  $filters */
    public function __construct(
        public string $name,
        public string $audience,
        public array $filters,
        public string $channel,
        public ?string $templateKey,
        public ?int $couponId,
        public ?string $couponCode,
        public string $utmCampaign,
        public string $timing,
        public ?int $delay,
        public ?string $sendOn,
        public string $windowFrom,
        public string $windowTo,
        public int $frequencyCapDays,
        public bool $stopOnOrder,
        public bool $stopOnReply,
    ) {}

    /** @return array<string, mixed> the columns of `retargeting_campaigns` */
    public function attributes(): array
    {
        return [
            'name' => $this->name,
            'audience' => $this->audience,
            'filters' => $this->filters,
            'channel' => $this->channel,
            'template_key' => $this->templateKey,
            'coupon_id' => $this->couponId,
            'coupon_code' => $this->couponCode,
            'utm_campaign' => $this->utmCampaign,
            'timing' => $this->timing,
            'delay' => $this->delay,
            'send_on' => $this->sendOn,
            'window_from' => $this->windowFrom,
            'window_to' => $this->windowTo,
            'frequency_cap_days' => $this->frequencyCapDays,
            'stop_on_order' => $this->stopOnOrder,
            'stop_on_reply' => $this->stopOnReply,
        ];
    }
}
