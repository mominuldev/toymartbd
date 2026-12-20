<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Cart\Models\Cart;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingSkip;
use App\Domain\Notification\Enums\RetargetingStatus;
use App\Domain\Notification\Enums\RetargetingTiming;
use App\Domain\Notification\Jobs\SendNotification;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Models\RetargetingSend;
use App\Domain\Notification\Retargeting\RetargetingAudienceQuery;
use App\Domain\Notification\Retargeting\RetargetingEligibility;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Domain\Notification\Retargeting\RetargetingWindow;
use App\Support\DhakaDate;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * The scheduler run (every 10 minutes, `toymart:retargeting:run`). Only campaigns someone
 * SCHEDULED are touched — a draft never sends. For each live campaign inside its send window and
 * outside the quiet hours, whose channel can send, it queues up to `retargeting.batch` new
 * messages, one transaction per customer:
 *
 *  1. lock the customer row, so two campaigns (or two runs) decide one customer one at a time;
 *  2. re-check the stop rules (ordered since qualifying, cart converted) and eligibility
 *     (consent, opt-out, the store-wide frequency cap) under that lock;
 *  3. insert the UNIQUE (campaign, customer, subject) send row — a retry or a second scheduler
 *     fails there and rolls back, so nobody is messaged twice — and its `notification_logs` row
 *     (category marketing, masked recipient + hash, rule 20);
 *  4. after commit, {@see SendNotification} sends it through the normal path (rule 4).
 *
 * A skipped customer leaves no row: consent or the cap is re-checked next run. A dated campaign
 * goes live on its Dhaka day and completes the day after.
 */
final readonly class RunRetargetingCampaigns
{
    public function __construct(
        private RetargetingAudienceQuery $audience,
        private RetargetingEligibility $eligibility,
        private RetargetingMessage $message,
        private RetargetingWindow $window,
    ) {}

    /** @return array{queued: int, skipped: array<string, int>} */
    public function handle(?DateTimeInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $tally = ['queued' => 0, 'skipped' => []];
        if (! (bool) config('retargeting.enabled', true)) {
            return $tally;
        }

        $this->advanceDated($now);

        $campaigns = RetargetingCampaign::query()->where('status', RetargetingStatus::Live->value)->orderBy('id')->get();
        foreach ($campaigns as $campaign) {
            if (! $this->window->allows($campaign, $now) || $this->message->blocker($campaign) !== null) {
                continue;
            }
            $this->run($campaign, $now, $tally);
            $campaign->forceFill(['last_run_at' => $now])->save();
        }

        return $tally;
    }

    /** @param  array{queued: int, skipped: array<string, int>}  $tally */
    private function run(RetargetingCampaign $campaign, CarbonImmutable $now, array &$tally): void
    {
        $batch = max(1, (int) config('retargeting.batch', 200));
        $queued = 0;

        // Keyset pages over the whole audience (audit A-5); the sends already made are looked up
        // per page, never loaded for the whole campaign.
        foreach ($this->audience->pages($campaign, $now) as $page) {
            $done = [];
            $ids = array_values(array_unique(array_map(static fn (array $c): int => $c['customer']->id, $page)));
            foreach (RetargetingSend::query()->where('campaign_id', $campaign->id)->whereIn('customer_id', $ids)->get(['customer_id', 'subject']) as $send) {
                $done[$send->customer_id.'|'.$send->subject] = true;
            }

            foreach ($page as $candidate) {
                if ($queued >= $batch) {
                    return;
                }
                if (isset($done[$candidate['customer']->id.'|'.$candidate['subject']])) {
                    continue;
                }
                $outcome = $this->one($campaign, $candidate['customer']->id, $candidate['subject'], $candidate['cart_id'], $now);
                if ($outcome === true) {
                    $queued++;
                    $tally['queued']++;
                    $done[$candidate['customer']->id.'|'.$candidate['subject']] = true;
                } elseif ($outcome instanceof RetargetingSkip) {
                    $tally['skipped'][$outcome->value] = ($tally['skipped'][$outcome->value] ?? 0) + 1;
                }
            }
        }
    }

    /** True when queued, the reason when skipped, null when another run took it. */
    private function one(RetargetingCampaign $campaign, int $customerId, string $subject, ?int $cartId, CarbonImmutable $now): RetargetingSkip|bool|null
    {
        try {
            $result = DB::transaction(function () use ($campaign, $customerId, $subject, $cartId, $now): RetargetingSkip|NotificationLog {
                $customer = Customer::query()->lockForUpdate()->find($customerId);
                if ($customer === null) {
                    return RetargetingSkip::NoPhone;
                }
                $stop = $this->stopped($campaign, $customer, $subject, $cartId);
                $skip = $stop ?? $this->eligibility->check($customer, $campaign->channel, $campaign->audience, RetargetingEligibility::capDays($campaign->frequency_cap_days), $now);
                $phone = PhoneNumber::tryParse($customer->phone);
                if ($skip !== null || $phone === null) {
                    return $skip ?? RetargetingSkip::NoPhone;
                }

                $send = RetargetingSend::query()->create([
                    'campaign_id' => $campaign->id,
                    'customer_id' => $customer->id,
                    'subject' => $subject,
                    'phone_hash' => NotificationLog::hashRecipient($phone->e164()),
                    'cart_id' => $cartId,
                ]);
                $locale = $customer->preferred_language === 'en' ? 'en' : 'bn';
                $log = NotificationLog::query()->create([
                    'channel' => $campaign->channel,
                    'template' => (string) $campaign->template_key,
                    'category' => NotificationCategory::Marketing,
                    'locale' => $locale,
                    'recipient' => $phone->masked(),
                    'recipient_hash' => NotificationLog::hashRecipient($phone->e164()),
                    'notifiable_type' => NotificationLog::NOTIFIABLE_CUSTOMER,
                    'notifiable_id' => $customer->id,
                    'payload' => $this->message->variables($campaign, $customer, $locale),
                    'status' => NotificationStatus::Queued,
                    'queued_at' => $now,
                ]);
                $send->notification_log_id = $log->id;
                $send->save();

                return $log;
            });
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if ($result instanceof NotificationLog) {
            SendNotification::dispatch($result->id);

            return true;
        }

        return $result;
    }

    /** Stop rules re-checked under the lock: the customer ordered since qualifying, or the cart became an order. */
    private function stopped(RetargetingCampaign $campaign, Customer $customer, string $subject, ?int $cartId): ?RetargetingSkip
    {
        if ($cartId !== null) {
            $cart = Cart::query()->find($cartId);

            return $cart === null || $cart->converted_at !== null || $cart->merged_into_cart_id !== null ? RetargetingSkip::Ordered : null;
        }
        if ($campaign->stop_on_order && str_starts_with($subject, 'last_order:')
            && in_array($campaign->audience, [RetargetingAudience::Lapsed, RetargetingAudience::VipAtRisk], true)) {
            $day = $customer->last_order_at === null ? null : DhakaDate::dayOf($customer->last_order_at);

            return $day === substr($subject, strlen('last_order:')) ? null : RetargetingSkip::Ordered;
        }

        return null;
    }

    /** A dated campaign goes live on its Dhaka day and is completed once that day has passed. */
    private function advanceDated(CarbonImmutable $now): void
    {
        $today = DhakaDate::dayOf($now);
        $dated = RetargetingCampaign::query()
            ->where('timing', RetargetingTiming::Once->value)
            ->whereIn('status', [RetargetingStatus::Scheduled->value, RetargetingStatus::Live->value])
            ->get();
        foreach ($dated as $campaign) {
            $day = $campaign->send_on === null ? $today : DhakaDate::dayOf($campaign->send_on);
            $next = match (true) {
                $day < $today => RetargetingStatus::Completed,
                $day === $today => RetargetingStatus::Live,
                default => $campaign->status,
            };
            if ($next !== $campaign->status) {
                $campaign->forceFill(['status' => $next, 'completed_at' => $next === RetargetingStatus::Completed ? $now : null])->save();
            }
        }
    }
}
