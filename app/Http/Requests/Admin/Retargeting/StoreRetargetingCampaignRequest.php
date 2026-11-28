<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Retargeting;

use App\Domain\Marketing\Models\Coupon;
use App\Domain\Notification\DTOs\RetargetingCampaignData;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Retargeting\RetargetingAudienceQuery;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * `POST /retargeting/campaigns` (and `PUT /retargeting/campaigns/{id}`) — a campaign from the
 * builder (B · 53), saved as a draft (marketing.manage). Saving never sends.
 *
 *  - `audience`: lapsed, vip_at_risk, abandoned_cart or birthday. `back_in_stock` and
 *    `viewed_not_bought` are refused: they have no data yet.
 *  - `channel`: sms or whatsapp. Email is refused (no campaign email path); WhatsApp needs an
 *    approved MARKETING template, checked again at Schedule.
 *  - `template_key`: a staff-made marketing template on that channel (Message templates).
 *  - `coupon_id`: an active coupon; the message names its code, the server prices it at checkout.
 *  - `timing`: `trigger` with `delay` in the audience's unit and range (segments 30–730 days
 *    after the last order, carts 1–48 hours, birthdays 1–30 days before), or `once` (segments only) with
 *    `send_on`, a Dhaka date. `window_from`/`window_to`: the Dhaka send window, HH:MM.
 *  - `frequency_cap_days`: at least the store-wide floor (config/retargeting.php).
 */
class StoreRetargetingCampaignRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $campaign = $this->route('campaign');

        return $campaign instanceof RetargetingCampaign
            ? ($this->user()?->can('update', $campaign) ?? false)
            : ($this->user()?->can('create', RetargetingCampaign::class) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $floor = max(1, (int) config('retargeting.frequency_cap_days', 7));

        return [
            'name' => ['required', 'string', 'max:120'],
            'audience' => ['required', 'string', Rule::in(RetargetingAudience::availableValues())],
            'filters' => ['nullable', 'array:last_order,district_id,min_lifetime_value'],
            'filters.last_order' => ['nullable', 'string', Rule::in(RetargetingAudienceQuery::lastOrderValues())],
            'filters.district_id' => ['nullable', 'integer', 'exists:districts,id'],
            'filters.min_lifetime_value' => ['nullable', 'string', 'regex:/^\d{1,9}(\.\d{1,2})?$/'],
            'channel' => ['required', 'string', Rule::in([NotificationChannel::Sms->value, NotificationChannel::WhatsApp->value])],
            'template_key' => ['nullable', 'string', 'max:64'],
            'coupon_id' => ['nullable', 'integer', 'exists:coupons,id'],
            'utm_campaign' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9][a-z0-9-]*$/'],
            'timing' => ['required', 'string', Rule::in(RetargetingTiming::values())],
            'delay' => ['required_if:timing,trigger', 'nullable', 'integer', 'min:1', 'max:730'],
            'send_on' => ['required_if:timing,once', 'nullable', 'date_format:Y-m-d'],
            'window_from' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'window_to' => ['required', 'string', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/', 'different:window_from'],
            'frequency_cap_days' => ['required', 'integer', 'min:'.$floor, 'max:90'],
            'stop_on_order' => ['required', 'boolean'],
            'stop_on_reply' => ['required', 'boolean'],
        ];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $audience = RetargetingAudience::tryFrom((string) $this->input('audience'));
            if ($audience !== null && $this->input('timing') === RetargetingTiming::Once->value && ! $audience->allowsOnce()) {
                $validator->errors()->add('timing', __('validation.in', ['attribute' => 'timing']));
            }
            $delay = $this->input('delay');
            if ($audience !== null && is_int($delay) && $this->input('timing') === RetargetingTiming::Trigger->value) {
                $range = $audience->delay();
                if ($delay < $range['min'] || $delay > $range['max']) {
                    $validator->errors()->add('delay', __('validation.between.numeric', ['attribute' => 'delay', 'min' => $range['min'], 'max' => $range['max']]));
                }
            }
            $channel = NotificationChannel::tryFrom((string) $this->input('channel'));
            $key = $this->input('template_key');
            if ($channel !== null && is_string($key) && $key !== '' && ! RetargetingMessage::marketingTemplates($channel)->where('key', $key)->exists()) {
                $validator->errors()->add('template_key', __('retargeting.errors.blocker.template_missing'));
            }
            $couponId = $this->input('coupon_id');
            if (is_numeric($couponId) && ! Coupon::query()->whereKey((int) $couponId)->where('is_active', true)->whereNull('customer_id')->exists()) {
                $validator->errors()->add('coupon_id', __('retargeting.errors.coupon_inactive'));
            }
        }];
    }

    public function toData(): RetargetingCampaignData
    {
        /** @var array<string, mixed> $v */
        $v = $this->validated();
        $filters = is_array($v['filters'] ?? null) ? $v['filters'] : [];
        $couponId = isset($v['coupon_id']) ? (int) $v['coupon_id'] : null;
        $name = (string) ($v['name'] ?? '');
        $utm = is_string($v['utm_campaign'] ?? null) && $v['utm_campaign'] !== '' ? $v['utm_campaign'] : (Str::slug($name) ?: 'retargeting');
        $timing = (string) $v['timing'];

        return new RetargetingCampaignData(
            name: $name,
            audience: (string) $v['audience'],
            filters: [
                'last_order' => isset($filters['last_order']) ? (string) $filters['last_order'] : null,
                'district_id' => isset($filters['district_id']) ? (int) $filters['district_id'] : null,
                'min_lifetime_value' => isset($filters['min_lifetime_value']) && $filters['min_lifetime_value'] !== '' ? (string) $filters['min_lifetime_value'] : null,
            ],
            channel: (string) $v['channel'],
            templateKey: isset($v['template_key']) && $v['template_key'] !== '' ? (string) $v['template_key'] : null,
            couponId: $couponId,
            couponCode: $couponId === null ? null : Coupon::query()->whereKey($couponId)->value('code'),
            utmCampaign: mb_substr($utm, 0, 60),
            timing: $timing,
            delay: $timing === RetargetingTiming::Trigger->value && isset($v['delay']) ? (int) $v['delay'] : null,
            sendOn: $timing === RetargetingTiming::Once->value && isset($v['send_on']) ? (string) $v['send_on'] : null,
            windowFrom: (string) $v['window_from'],
            windowTo: (string) $v['window_to'],
            frequencyCapDays: (int) $v['frequency_cap_days'],
            stopOnOrder: (bool) $v['stop_on_order'],
            stopOnReply: (bool) $v['stop_on_reply'],
        );
    }
}
