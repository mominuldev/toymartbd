<?php

declare(strict_types=1);

namespace App\Domain\Notification\Retargeting;

use App\Domain\Customer\Enums\CustomerStatus;
use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Enums\MessageConsentPurpose;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Enums\RetargetingAudience;
use App\Domain\Notification\Enums\RetargetingSkip;
use App\Domain\Notification\Models\MessageConsent;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationPreference;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;

/**
 * May this customer get this marketing message on this channel now? (B · 53 reach bar,
 * guardrails on B · 52.) In order:
 *
 *  1. blocked, or no valid phone → never;
 *  2. an explicit marketing opt-out on the channel → never (always wins);
 *  3. consent: an explicit marketing opt-in on the channel, or — for the birthday audience
 *     only — the `birthday` purpose consent ("birthday reminders with offers"). Marketing is
 *     off by default (NotificationCategory), and a guest's tick on a cart covers that one cart
 *     reminder only, so it is not campaign consent;
 *  4. the store-wide frequency cap: no marketing message of ANY kind (campaigns, the cart
 *     reminder, birthday reminders) queued or sent to this phone in the last N days. Counted
 *     on `notification_logs.recipient_hash`, so it holds across campaigns and automations.
 *
 * {@see self::check()} is one customer, used under the customer's row lock when queuing;
 * {@see self::breakdown()} is the same rules in bulk, for the reach count.
 */
final class RetargetingEligibility
{
    public function check(Customer $customer, NotificationChannel $channel, RetargetingAudience $audience, int $capDays, CarbonImmutable $now): ?RetargetingSkip
    {
        $phone = PhoneNumber::tryParse($customer->phone);
        if ($customer->status === CustomerStatus::Blocked) {
            return RetargetingSkip::Blocked;
        }
        if ($phone === null) {
            return RetargetingSkip::NoPhone;
        }

        $explicit = NotificationPreference::query()
            ->where('customer_id', $customer->id)
            ->where('channel', $channel->value)
            ->where('category', NotificationCategory::Marketing->value)
            ->first();
        if ($explicit !== null && ! $explicit->enabled) {
            return RetargetingSkip::OptedOut;
        }
        $consented = $explicit?->enabled === true
            || ($audience === RetargetingAudience::Birthday && MessageConsent::given($customer->id, MessageConsentPurpose::Birthday));
        if (! $consented) {
            return RetargetingSkip::NoConsent;
        }

        return self::messagedWithin(NotificationLog::hashRecipient($phone->e164()), $capDays, $now) ? RetargetingSkip::FrequencyCap : null;
    }

    /**
     * The reach breakdown for a list of candidate customers (one per customer; a customer with
     * two carts counts once).
     *
     * @param  list<Customer>  $customers
     * @return array{reachable: list<Customer>, no_consent: int, opted_out: int, recently_messaged: int, unreachable: int}
     */
    public function breakdown(array $customers, NotificationChannel $channel, RetargetingAudience $audience, int $capDays, CarbonImmutable $now): array
    {
        $ids = array_map(static fn (Customer $c): int => $c->id, $customers);
        $preferences = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (NotificationPreference::query()->whereIn('customer_id', $chunk)->where('channel', $channel->value)
                ->where('category', NotificationCategory::Marketing->value)->get(['customer_id', 'enabled']) as $row) {
                $preferences[$row->customer_id] = $row->enabled;
            }
        }
        $birthday = [];
        if ($audience === RetargetingAudience::Birthday) {
            foreach (array_chunk($ids, 1000) as $chunk) {
                foreach (MessageConsent::query()->whereIn('customer_id', $chunk)->where('purpose', MessageConsentPurpose::Birthday->value)
                    ->where('consented', true)->pluck('customer_id') as $id) {
                    $birthday[(int) $id] = true;
                }
            }
        }

        $hashes = [];
        foreach ($customers as $customer) {
            $phone = PhoneNumber::tryParse($customer->phone);
            if ($phone !== null) {
                $hashes[$customer->id] = NotificationLog::hashRecipient($phone->e164());
            }
        }
        $recent = [];
        foreach (array_chunk(array_values(array_unique($hashes)), 1000) as $chunk) {
            foreach (self::recentQuery($capDays, $now)->whereIn('recipient_hash', $chunk)->distinct()->pluck('recipient_hash') as $hash) {
                $recent[(string) $hash] = true;
            }
        }

        $out = ['reachable' => [], 'no_consent' => 0, 'opted_out' => 0, 'recently_messaged' => 0, 'unreachable' => 0];
        foreach ($customers as $customer) {
            $pref = $preferences[$customer->id] ?? null;
            $hash = $hashes[$customer->id] ?? null;
            if ($customer->status === CustomerStatus::Blocked || $hash === null) {
                $out['unreachable']++;
            } elseif ($pref === false) {
                $out['opted_out']++;
            } elseif ($pref !== true && ! isset($birthday[$customer->id])) {
                $out['no_consent']++;
            } elseif (isset($recent[$hash])) {
                $out['recently_messaged']++;
            } else {
                $out['reachable'][] = $customer;
            }
        }

        return $out;
    }

    public static function messagedWithin(string $recipientHash, int $days, CarbonImmutable $now): bool
    {
        return self::recentQuery($days, $now)->where('recipient_hash', $recipientHash)->exists();
    }

    /** The store-wide cap in days: the config floor, or the campaign's own longer gap. */
    public static function capDays(int $campaignDays): int
    {
        return max(1, (int) config('retargeting.frequency_cap_days', 7), $campaignDays);
    }

    /** @return \Illuminate\Database\Eloquent\Builder<NotificationLog> */
    private static function recentQuery(int $days, CarbonImmutable $now): \Illuminate\Database\Eloquent\Builder
    {
        return NotificationLog::query()
            ->where('category', NotificationCategory::Marketing->value)
            ->whereIn('status', [NotificationStatus::Queued->value, NotificationStatus::Sent->value])
            ->where('created_at', '>=', $now->subDays(max(1, $days))->utc()->format('Y-m-d H:i:s'));
    }
}
