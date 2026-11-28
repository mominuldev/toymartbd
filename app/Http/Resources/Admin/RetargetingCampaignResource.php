<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Http\Resources\ApiResource;
use App\Support\DhakaDate;
use DateTimeInterface;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One retargeting campaign (B · 52 table, B · 53 builder) with its figures, all from the server
 * (rule 1). `stats.clicked` is always null — clicks are not tracked per campaign message yet;
 * `stats.delivered` is null for SMS (no receipt). Revenue counts delivered orders only. Times are
 * ISO 8601 UTC; `send_on` is a Dhaka date.
 *
 * @property RetargetingCampaign $resource
 */
#[SchemaName('RetargetingCampaign')]
final class RetargetingCampaignResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $c = $this->resource;
        /** @var array{sent: int, queued: int, delivered: int|null, clicked: null, orders: int, delivered_orders: int, revenue: string, cost: string}|null $stats */
        $stats = $c->getAttribute('stats');
        $filters = $c->filters ?? [];

        return [
            'id' => $c->id,
            'name' => $c->name,
            /** @var 'lapsed'|'vip_at_risk'|'abandoned_cart'|'birthday'|'back_in_stock'|'viewed_not_bought' */
            'audience' => $c->audience->value,
            /** @var array{last_order: 'any'|'90_180'|'180_365'|'365_plus'|null, district_id: int|null, min_lifetime_value: string|null} */
            'filters' => [
                'last_order' => isset($filters['last_order']) ? (string) $filters['last_order'] : null,
                'district_id' => isset($filters['district_id']) ? (int) $filters['district_id'] : null,
                'min_lifetime_value' => isset($filters['min_lifetime_value']) ? (string) $filters['min_lifetime_value'] : null,
            ],
            /** @var 'sms'|'whatsapp'|'email' */
            'channel' => $c->channel->value,
            'template_key' => $c->template_key,
            /** @var string|null */
            'template_name' => $c->getAttribute('template_name'),
            'coupon_id' => $c->coupon_id,
            'coupon_code' => $c->coupon_code,
            'utm_campaign' => $c->utm_campaign,
            'link' => RetargetingMessage::link($c, 'bn'),
            /** @var 'trigger'|'once' */
            'timing' => $c->timing->value,
            'delay' => $c->delay,
            /** @var 'days'|'hours' */
            'delay_unit' => $c->audience->delay()['unit'],
            /** @var string|null */
            'send_on' => $c->send_on === null ? null : DhakaDate::dayOf($c->send_on),
            'window_from' => $c->window_from,
            'window_to' => $c->window_to,
            'frequency_cap_days' => $c->frequency_cap_days,
            'stop_on_order' => $c->stop_on_order,
            'stop_on_reply' => $c->stop_on_reply,
            /** @var 'draft'|'scheduled'|'live'|'paused'|'completed' */
            'status' => $c->status->value,
            /** @var 'template_missing'|'template_inactive'|'not_approved'|'whatsapp_off'|'channel_unavailable'|null */
            'blocker' => $c->getAttribute('blocker'),
            /** @var string|null */
            'scheduled_at' => self::iso($c->scheduled_at),
            /** @var string|null */
            'paused_at' => self::iso($c->paused_at),
            /** @var string|null */
            'paused_by' => $c->getAttribute('paused_by_name'),
            /** @var string|null */
            'last_run_at' => self::iso($c->last_run_at),
            /** @var string|null */
            'created_at' => self::iso($c->created_at),
            /** @var array{sent: int, queued: int, delivered: int|null, clicked: null, orders: int, delivered_orders: int, revenue: string, cost: string} */
            'stats' => $stats ?? ['sent' => 0, 'queued' => 0, 'delivered' => null, 'clicked' => null, 'orders' => 0, 'delivered_orders' => 0, 'revenue' => '0.00', 'cost' => '0.00'],
        ];
    }

    private static function iso(?DateTimeInterface $at): ?string
    {
        return $at === null ? null : \Carbon\CarbonImmutable::instance($at)->utc()->format('Y-m-d\TH:i:s\Z');
    }
}
