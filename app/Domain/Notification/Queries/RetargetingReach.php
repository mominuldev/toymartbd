<?php

declare(strict_types=1);

namespace App\Domain\Notification\Queries;

use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Retargeting\RetargetingAudienceQuery;
use App\Domain\Notification\Retargeting\RetargetingEligibility;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Domain\Notification\Retargeting\RetargetingWindow;
use App\Domain\Notification\Services\MessagingSettings;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * The reach bar and "Before you schedule" (B · 53), counted by the server: how many customers
 * qualify now, and how many of them can actually be messaged — the rest split into no marketing
 * consent, opted out and messaged inside the frequency cap (plus blocked / no valid phone).
 *
 * The estimated cost is reachable × the per-message rate the send will log: SMS = the template's
 * measured segments in each customer's language × the per-segment rate; WhatsApp = Meta's
 * MARKETING rate, which is null (not confirmed) until the owner sets it — never the utility rate.
 * Email cannot send campaigns yet. Every figure is computed here (rule 1).
 */
final readonly class RetargetingReach
{
    public function __construct(
        private RetargetingAudienceQuery $audience,
        private RetargetingEligibility $eligibility,
        private RetargetingMessage $message,
        private RetargetingWindow $window,
        private MessagingSettings $settings,
    ) {}

    /**
     * @return array{in_audience: int, reachable: int, no_consent: int, opted_out: int, recently_messaged: int, unreachable: int, with_email: int, frequency_cap_days: int, estimated_cost: string|null, rate_confirmed: bool, first_send_at: string|null, blocker: string|null, link: string, preview: array{bn: string|null, en: string|null, sample_name: array{bn: string, en: string}}, counted_at: string}
     */
    public function count(RetargetingCampaign $campaign, CarbonImmutable $now): array
    {
        $customers = [];
        foreach ($this->audience->candidates($campaign, $now) as $candidate) {
            $customers[$candidate['customer']->id] = $candidate['customer'];
        }
        $customers = array_values($customers);
        $cap = RetargetingEligibility::capDays($campaign->frequency_cap_days);
        $split = $this->eligibility->breakdown($customers, $campaign->channel, $campaign->audience, $cap, $now);
        $reachable = $split['reachable'];
        [$cost, $confirmed] = $this->estimate($campaign, $reachable);
        $first = $this->window->firstSend($campaign, $now);

        return [
            'in_audience' => count($customers),
            'reachable' => count($reachable),
            'no_consent' => $split['no_consent'],
            'opted_out' => $split['opted_out'],
            'recently_messaged' => $split['recently_messaged'],
            'unreachable' => $split['unreachable'],
            'with_email' => count(array_filter($customers, static fn (Customer $c): bool => is_string($c->email) && $c->email !== '')),
            'frequency_cap_days' => $cap,
            'estimated_cost' => $cost?->toDecimal(),
            'rate_confirmed' => $confirmed,
            'first_send_at' => $first?->utc()->format('Y-m-d\TH:i:s\Z'),
            'blocker' => $this->message->blocker($campaign),
            'link' => RetargetingMessage::link($campaign, 'bn'),
            'preview' => $this->message->preview($campaign),
            'counted_at' => $now->utc()->format('Y-m-d\TH:i:s\Z'),
        ];
    }

    /**
     * @param  list<Customer>  $reachable
     * @return array{0: Money|null, 1: bool}
     */
    private function estimate(RetargetingCampaign $campaign, array $reachable): array
    {
        $en = count(array_filter($reachable, static fn (Customer $c): bool => $c->preferred_language === 'en'));
        $bn = count($reachable) - $en;

        return match ($campaign->channel) {
            NotificationChannel::Sms => (function () use ($campaign, $en, $bn): array {
                $template = $this->message->template($campaign);
                if ($template === null) {
                    return [null, true];
                }
                $segments = max(1, (int) $template->segments_en) * $en + max(1, (int) $template->segments_bn) * $bn;

                return [$this->settings->costPerSegment()->times($segments), true];
            })(),
            NotificationChannel::WhatsApp => ($rate = RetargetingMessage::whatsAppMarketingRate()) === null
                ? [null, false]
                : [$rate->times($en + $bn), true],
            NotificationChannel::Email => [null, true],
            // Not a campaign channel (StoreRetargetingCampaignRequest): utility messages only.
            NotificationChannel::Messenger => [null, false],
        };
    }
}
