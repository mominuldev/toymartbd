<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Inbox analytics ({@see \App\Domain\Ai\Inbox\Analytics\InboxAnalytics} has every definition).
 * Dates are Dhaka dates; money is a decimal string (rule 6) and AI money is in US dollars,
 * as `ai_requests` records it. Every figure is the server's (rule 1).
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('InboxAnalytics')]
final class InboxAnalyticsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var array{preset: string, from: string, to: string} Dhaka dates, inclusive. */
            'range' => $r['range'],
            /** @var int Conversations with a customer message in the period. */
            'customers_who_wrote' => $r['customers_who_wrote'],
            /**
             * Customer bursts that began in the period, by who sent the first answer after them:
             * a free saved reply, the AI or the team. Welcomes and follow-ups are not answers.
             *
             * @var array{free: int, ai: int, team: int, unanswered: int}
             */
            'answered' => $r['answered'],
            /** @var array{total: string, free: string, ai: string}|null Percent of all bursts, one place; null with no bursts. */
            'automatic_share' => $r['automatic_share'],
            /** @var array{automatic_median: int|null, team_median: int|null} Median seconds from a burst's first message to its answer. */
            'first_reply_seconds' => $r['first_reply_seconds'],
            /** @var string USD, 2 places: every inbox_reply AI request in the period (auto-replies and staff drafts). */
            'ai_spend_usd' => $r['ai_spend_usd'],
            /** @var string|null USD: free answers × average cost of one successful inbox_reply request; null with none to price by. */
            'saved_by_free_usd' => $r['saved_by_free_usd'],
            /** @var list<array{date: string, free: int, ai: int, team: int}> Every Dhaka day of the range, zero-filled, by the burst's day. */
            'daily' => $r['daily'],
            /**
             * At most 5, most free answers first. `sent_by_staff` is always null: a staff send of a
             * saved reply is stored as a plain staff message, so it cannot be counted per period.
             *
             * @var list<array{saved_reply_id: int, shortcut: string, name: string, free: int, sent_by_staff: int|null}>
             */
            'top_saved_replies' => $r['top_saved_replies'],
            /**
             * Orders carry no conversation link, so `basis` names the rule used:
             * `customer_wrote_within_7_days` — placed in the period, not cancelled, by a linked
             * customer who wrote within the 7 days before. `total` is placed value (grand total), not revenue.
             *
             * @var array{count: int, total: string, basis: 'customer_wrote_within_7_days'}
             */
            'orders_from_chat' => $r['orders_from_chat'],
            /** @var int Welcome messages sent in the period (F3). */
            'welcomes_sent' => $r['welcomes_sent'],
            /** @var int Follow-ups sent in the period (F8). */
            'follow_ups_sent' => $r['follow_ups_sent'],
        ];
    }
}
