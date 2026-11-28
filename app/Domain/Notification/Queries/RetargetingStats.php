<?php

declare(strict_types=1);

namespace App\Domain\Notification\Queries;

use App\Domain\Cart\Models\Cart;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\CustomerChild;
use App\Domain\Notification\Enums\AutomationKind;
use App\Domain\Notification\Enums\MessageConsentPurpose;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use App\Domain\Notification\Enums\WhatsAppDeliveryStatus;
use App\Domain\Notification\Models\MessageConsent;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationPreference;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Models\RetargetingSend;
use App\Domain\Notification\Retargeting\RetargetingAudienceQuery;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Domain\Notification\Retargeting\RetargetingWindow;
use App\Domain\Notification\Services\MessagingSettings;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Models\User;
use App\Support\DhakaDate;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Campaign figures (B · 52), all from the server (rule 1):
 *
 *  - sent: messages the provider accepted (an SMS fallback of a failed WhatsApp send counts);
 *  - delivered: WhatsApp's delivered / read receipts — SMS gives no receipt, so null there;
 *  - clicked: null — campaign links carry UTM tags but no click is recorded per message yet
 *    (only the cart reminder's restore link is tracked, shown as "link opened");
 *  - orders: orders credited to a message ({@see \App\Domain\Notification\Actions\MarkRetargetingRecovered});
 *  - revenue: grand totals of those orders that are DELIVERED or completed (rule 10);
 *  - cost: what every message of the campaign cost, as logged per message.
 *
 * The overview adds the cart reminder and birthday automations — they are the same kind of
 * marketing message and share the frequency cap — so the totals are the store's retargeting.
 */
final readonly class RetargetingStats
{
    public function __construct(
        private RetargetingAudienceQuery $audience,
        private CartRecoveryReport $cartReport,
        private MessagingSettings $messaging,
        private RetargetingWindow $window,
    ) {}

    /**
     * @param  list<int>  $campaignIds
     * @return array<int, array{sent: int, queued: int, delivered: int|null, clicked: null, orders: int, delivered_orders: int, revenue: string, cost: string}>
     */
    public function forCampaigns(array $campaignIds, ?string $from = null, ?string $to = null): array
    {
        $out = [];
        foreach ($campaignIds as $id) {
            $out[$id] = ['sent' => 0, 'queued' => 0, 'delivered' => null, 'clicked' => null, 'orders' => 0, 'delivered_orders' => 0, 'revenue' => '0.00', 'cost' => '0.00'];
        }
        if ($campaignIds === []) {
            return $out;
        }

        $sends = RetargetingSend::query()->whereIn('campaign_id', $campaignIds);
        if ($from !== null && $to !== null) {
            $sends->where('created_at', '>=', DhakaDate::utcBounds($from)[0])->where('created_at', '<', DhakaDate::utcBounds($to)[1]);
        }
        $sends = $sends->get(['campaign_id', 'notification_log_id', 'recovered_order_id']);

        $logIds = $sends->pluck('notification_log_id')->filter()->values()->all();
        $logs = $logIds === [] ? collect() : NotificationLog::query()
            ->where(static fn ($q) => $q->whereIn('id', $logIds)->orWhereIn('fallback_of_id', $logIds))
            ->get(['id', 'fallback_of_id', 'channel', 'status', 'cost', 'delivery_status']);
        $logCampaign = [];
        foreach ($sends as $send) {
            if ($send->notification_log_id !== null) {
                $logCampaign[$send->notification_log_id] = $send->campaign_id;
            }
        }
        $costs = [];
        foreach ($logs as $log) {
            $campaign = $logCampaign[$log->fallback_of_id ?? $log->id] ?? null;
            if ($campaign === null) {
                continue;
            }
            $costs[$campaign] = ($costs[$campaign] ?? Money::zero())->plus($log->cost);
            if ($log->status === NotificationStatus::Sent) {
                $out[$campaign]['sent']++;
            } elseif ($log->status === NotificationStatus::Queued) {
                $out[$campaign]['queued']++;
            }
            if ($log->channel === NotificationChannel::WhatsApp) {
                $out[$campaign]['delivered'] ??= 0;
                if (in_array($log->delivery_status, [WhatsAppDeliveryStatus::Delivered, WhatsAppDeliveryStatus::Read], true)) {
                    $out[$campaign]['delivered']++;
                }
            }
        }

        $orderIds = $sends->pluck('recovered_order_id')->filter()->values()->all();
        $delivered = $orderIds === [] ? collect() : Order::query()->whereIn('id', $orderIds)
            ->whereIn('status', [OrderStatus::Delivered->value, OrderStatus::Completed->value])->get(['id', 'grand_total'])->keyBy('id');
        $revenue = [];
        foreach ($sends as $send) {
            if ($send->recovered_order_id === null) {
                continue;
            }
            $out[$send->campaign_id]['orders']++;
            $order = $delivered->get($send->recovered_order_id);
            if ($order !== null) {
                $out[$send->campaign_id]['delivered_orders']++;
                $revenue[$send->campaign_id] = ($revenue[$send->campaign_id] ?? Money::zero())->plus($order->grand_total);
            }
        }
        foreach ($out as $id => $row) {
            $out[$id]['revenue'] = ($revenue[$id] ?? Money::zero())->toDecimal();
            $out[$id]['cost'] = ($costs[$id] ?? Money::zero())->toDecimal();
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function overview(string $from, string $to, CarbonImmutable $now): array
    {
        $campaigns = RetargetingCampaign::query()->orderByDesc('id')->get();
        $stats = $this->forCampaigns($campaigns->pluck('id')->all(), $from, $to);
        $channelOf = $campaigns->mapWithKeys(static fn (RetargetingCampaign $c): array => [$c->id => $c->channel->value])->all();

        $cart = $this->cartReport->summary($from, $to);
        $birthday = $this->birthdayAutomation($from, $to);

        $sent = ['whatsapp' => 0, 'sms' => 0, 'email' => 0];
        $orders = 0;
        $revenue = Money::zero();
        $cost = Money::zero();
        foreach ($stats as $id => $row) {
            $sent[$channelOf[$id]] += $row['sent'];
            $orders += $row['orders'];
            $revenue = $revenue->plus(Money::of($row['revenue']));
            $cost = $cost->plus(Money::of($row['cost']));
        }
        $sent['sms'] += $cart['sent'];
        $sent['sms'] += $birthday['sms'];
        $sent['whatsapp'] += $birthday['whatsapp'];
        $orders += $cart['recovered'];
        $revenue = $revenue->plus(Money::of($cart['revenue_recovered']));
        $cost = $cost->plus(Money::of($cart['cost']))->plus(Money::of($birthday['cost']));

        $quiet = $this->window->quietHours();

        return [
            'from' => $from,
            'to' => $to,
            'kpis' => [
                'sent' => array_sum($sent),
                'sent_whatsapp' => $sent['whatsapp'],
                'sent_sms' => $sent['sms'],
                'clicked' => null,
                'links_opened' => $cart['restored'],
                'recovered_orders' => $orders,
                'revenue_recovered' => $revenue->toDecimal(),
                'cost' => $cost->toDecimal(),
                'cost_per_order' => $orders === 0 ? null : $cost->times(bcdiv('1', (string) $orders, 8))->toDecimal(),
            ],
            'audiences' => $this->audiences($campaigns, $stats, $cart, $birthday, $now),
            'automations' => [
                'cart_recovery' => [
                    'enabled' => (bool) config('cart_recovery.enabled', true),
                    'sent' => $cart['sent'],
                    'links_opened' => $cart['restored'],
                    'orders' => $cart['recovered'],
                    'revenue' => $cart['revenue_recovered'],
                    'cost' => $cart['cost'],
                ],
                'birthday' => [
                    'enabled' => $birthday['enabled'],
                    'channel' => $birthday['whatsapp'] > 0 ? 'whatsapp' : 'sms',
                    'sent' => $birthday['sms'] + $birthday['whatsapp'],
                    'cost' => $birthday['cost'],
                ],
            ],
            'channels' => $this->channels(),
            'guardrails' => [
                'quiet_from' => $quiet['from'],
                'quiet_to' => $quiet['to'],
                'frequency_cap_days' => max(1, (int) config('retargeting.frequency_cap_days', 7)),
                'attribution_days' => max(1, (int) config('retargeting.attribution_days', 7)),
            ],
            'campaign_count' => $campaigns->count(),
            'generated_at' => $now->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * The six audience cards (B · 52): size, how many opted in, status, channels and figures.
     *
     * @param  Collection<int, RetargetingCampaign>  $campaigns
     * @param  array<int, array{sent: int, queued: int, delivered: int|null, clicked: null, orders: int, delivered_orders: int, revenue: string, cost: string}>  $stats
     * @param  array<string, mixed>  $cart
     * @param  array{enabled: bool, sms: int, whatsapp: int, cost: string}  $birthday
     * @return list<array<string, mixed>>
     */
    private function audiences(Collection $campaigns, array $stats, array $cart, array $birthday, CarbonImmutable $now): array
    {
        $cards = [];
        foreach (RetargetingAudience::cases() as $audience) {
            $mine = $campaigns->filter(static fn (RetargetingCampaign $c): bool => $c->audience === $audience);
            $perf = ['sent' => 0, 'clicked' => null, 'links_opened' => null, 'orders' => 0, 'revenue' => Money::zero()];
            foreach ($mine as $c) {
                $perf['sent'] += $stats[$c->id]['sent'];
                $perf['orders'] += $stats[$c->id]['orders'];
                $perf['revenue'] = $perf['revenue']->plus(Money::of($stats[$c->id]['revenue']));
            }
            $channels = $mine->map(static fn (RetargetingCampaign $c): string => $c->channel->value)->unique()->values()->all();

            [$size, $reachable] = match ($audience) {
                RetargetingAudience::Lapsed, RetargetingAudience::VipAtRisk => $this->segmentCounts($audience, $now),
                RetargetingAudience::AbandonedCart => $this->cartCounts($now),
                RetargetingAudience::Birthday => $this->birthdayCounts($now),
                default => [null, null],
            };
            $automation = false;
            if ($audience === RetargetingAudience::AbandonedCart) {
                $perf['sent'] += $cart['sent'];
                $perf['links_opened'] = $cart['restored'];
                $perf['orders'] += $cart['recovered'];
                $perf['revenue'] = $perf['revenue']->plus(Money::of($cart['revenue_recovered']));
                $channels = array_values(array_unique(['sms', ...$channels]));
                $automation = (bool) config('cart_recovery.enabled', true);
            }
            if ($audience === RetargetingAudience::Birthday) {
                $perf['sent'] += $birthday['sms'] + $birthday['whatsapp'];
                $channels = array_values(array_unique([...($birthday['whatsapp'] > 0 ? ['whatsapp'] : []), 'sms', ...$channels]));
                $automation = $birthday['enabled'];
            }

            $paused = $mine->first(static fn (RetargetingCampaign $c): bool => $c->status === RetargetingStatus::Paused);
            $status = match (true) {
                ! $audience->available() => 'unavailable',
                $mine->contains(static fn (RetargetingCampaign $c): bool => $c->status === RetargetingStatus::Live) || $automation => 'live',
                $mine->contains(static fn (RetargetingCampaign $c): bool => $c->status === RetargetingStatus::Scheduled) => 'scheduled',
                $paused !== null => 'paused',
                default => 'none',
            };

            $shownPause = $status === 'paused' ? $paused : null;
            $cards[] = [
                'audience' => $audience->value,
                'available' => $audience->available(),
                'status' => $status,
                'size' => $size,
                'reachable' => $reachable,
                'channels' => $channels,
                'delay' => $audience->delay(),
                'segment_days' => $this->segmentDays($audience),
                'cart_max_age_hours' => (int) config('cart_recovery.max_age_hours', 48),
                'paused_by' => $shownPause?->paused_by === null ? null : User::query()->whereKey($shownPause->paused_by)->value('name'),
                'paused_at' => $shownPause?->paused_at?->utc()->format('Y-m-d\TH:i:s\Z'),
                'performance' => $audience->available() ? [
                    'sent' => $perf['sent'],
                    'clicked' => null,
                    'links_opened' => $perf['links_opened'],
                    'orders' => $perf['orders'],
                    'revenue' => $perf['revenue']->toDecimal(),
                ] : null,
            ];
        }

        return $cards;
    }

    /** @return array{0: int, 1: int} everyone in the segment, and those opted in to marketing on SMS or WhatsApp */
    private function segmentCounts(RetargetingAudience $audience, CarbonImmutable $now): array
    {
        $probe = new RetargetingCampaign(['audience' => $audience, 'timing' => RetargetingTiming::Once, 'filters' => [], 'frequency_cap_days' => 7]);
        $ids = array_map(static fn (array $c): int => $c['customer']->id, $this->audience->candidates($probe, $now));

        return [count($ids), $this->optedIn($ids)];
    }

    /** @return array{0: int, 1: int} carts left in the last `max_age_hours`, and those with consent */
    private function cartCounts(CarbonImmutable $now): array
    {
        $carts = Cart::query()
            ->whereNull('converted_at')->whereNull('merged_into_cart_id')
            ->where('item_count', '>', 0)
            ->where(static fn ($q) => $q->whereNotNull('phone')->orWhereNotNull('customer_id'))
            ->where('updated_at', '>', $now->subHours(max(1, (int) config('cart_recovery.max_age_hours', 48)))->utc()->format('Y-m-d H:i:s'))
            ->where('updated_at', '<=', $now->subMinutes(max(1, (int) config('cart_recovery.after_minutes', 60)))->utc()->format('Y-m-d H:i:s'))
            ->get(['id', 'customer_id', 'marketing_consent']);
        $opted = array_flip($this->optedInIds($carts->pluck('customer_id')->filter()->map(static fn ($v): int => (int) $v)->unique()->values()->all()));
        $reachable = $carts->filter(static fn (Cart $c): bool => $c->marketing_consent || ($c->customer_id !== null && isset($opted[$c->customer_id])))->count();

        return [$carts->count(), $reachable];
    }

    /** @return array{0: int, 1: int} children whose birthday falls this Dhaka month, and those whose parent consented */
    private function birthdayCounts(CarbonImmutable $now): array
    {
        $month = (int) DhakaDate::local($now)->format('n');
        $thisMonth = CustomerChild::query()->where('birth_month', $month)->get(['id', 'customer_id']);
        $consented = MessageConsent::query()->where('purpose', MessageConsentPurpose::Birthday->value)->where('consented', true)
            ->whereIn('customer_id', $thisMonth->pluck('customer_id')->unique()->all())->pluck('customer_id')->flip();

        return [$thisMonth->count(), $thisMonth->filter(static fn (CustomerChild $c): bool => $consented->has($c->customer_id))->count()];
    }

    /** @param  list<int>  $customerIds */
    private function optedIn(array $customerIds): int
    {
        return count($this->optedInIds($customerIds));
    }

    /**
     * @param  list<int>  $customerIds
     * @return list<int>
     */
    private function optedInIds(array $customerIds): array
    {
        $out = [];
        foreach (array_chunk($customerIds, 1000) as $chunk) {
            foreach (NotificationPreference::query()->whereIn('customer_id', $chunk)->where('category', NotificationCategory::Marketing->value)
                ->whereIn('channel', [NotificationChannel::Sms->value, NotificationChannel::WhatsApp->value])
                ->where('enabled', true)->distinct()->pluck('customer_id') as $id) {
                $out[(int) $id] = (int) $id;
            }
        }

        return array_values($out);
    }

    /** @return array{enabled: bool, sms: int, whatsapp: int, cost: string} */
    private function birthdayAutomation(string $from, string $to): array
    {
        $logs = NotificationLog::query()->where('template', AutomationKind::Birthday->template())
            ->where('created_at', '>=', DhakaDate::utcBounds($from)[0])->where('created_at', '<', DhakaDate::utcBounds($to)[1])
            ->get(['channel', 'status', 'cost']);
        $cost = Money::zero();
        foreach ($logs as $log) {
            $cost = $cost->plus($log->cost);
        }
        $sent = $logs->where('status', NotificationStatus::Sent);

        return [
            'enabled' => NotificationTemplate::query()->where('key', AutomationKind::Birthday->template())->where('is_active', true)->exists(),
            'sms' => $sent->where('channel', NotificationChannel::Sms)->count(),
            'whatsapp' => $sent->where('channel', NotificationChannel::WhatsApp)->count(),
            'cost' => $cost->toDecimal(),
        ];
    }

    /** Days the segment rule uses, so the card says "no order for 180+ days" from config, not a guess. */
    private function segmentDays(RetargetingAudience $audience): ?int
    {
        return match ($audience) {
            RetargetingAudience::Lapsed => (int) config('customers.segments.lapsed_after_days', 180),
            RetargetingAudience::VipAtRisk => (int) config('customers.segments.at_risk_after_days', 90),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function channels(): array
    {
        $whatsapp = RetargetingMessage::marketingTemplates(NotificationChannel::WhatsApp)->where('is_active', true)->get(['whatsapp_status']);
        $customers = Customer::query()->count();
        $withEmail = Customer::query()->whereNotNull('email')->where('email', '!=', '')->count();

        return [
            'whatsapp' => [
                'enabled' => $this->messaging->whatsappEnabled(),
                'approved' => $whatsapp->filter(static fn (NotificationTemplate $t): bool => $t->whatsapp_status === WhatsAppApprovalStatus::Approved)->count(),
                'pending' => $whatsapp->filter(static fn (NotificationTemplate $t): bool => $t->whatsapp_status === WhatsAppApprovalStatus::Submitted)->count(),
                'rate_confirmed' => RetargetingMessage::whatsAppMarketingRate() !== null,
            ],
            'sms' => [
                'driver' => $this->messaging->smsDriver(),
                'cost_per_segment' => $this->messaging->costPerSegment()->toDecimal(),
                'marketing_templates' => RetargetingMessage::marketingTemplates(NotificationChannel::Sms)->where('is_active', true)->count(),
            ],
            'email' => [
                'available' => false,
                'customers_with_email_percent' => $customers === 0 ? 0 : (int) round($withEmail * 100 / $customers),
            ],
            'meta_audience' => ['connected' => false],
        ];
    }
}
