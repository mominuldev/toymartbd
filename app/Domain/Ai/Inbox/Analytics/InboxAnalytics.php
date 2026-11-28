<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\Analytics;

use App\Domain\Ai\Enums\AiFeature;
use App\Domain\Ai\Models\AiRequest;
use App\Domain\Finance\Reports\Enums\ReportGranularity;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Reporting\Support\DateRange;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Inbox analytics (F10, docs/_design/10-inbox-free-replies.md): who answered the customers who
 * wrote in a Dhaka-date range (rule 11), how fast, what the AI cost and what the free layer
 * saved. Read-only. Every figure — counts, shares, medians, money — is computed here (rule 1).
 *
 * Definitions:
 *  - **Burst**: a run of customer messages (`direction in`) in one conversation up to the first
 *    outbound *answer*. A burst belongs to the period when its first message does; its answer may
 *    come up to {@see self::ANSWER_GRACE_HOURS} after the period ends (Meta's reply window).
 *  - **Answer** (first one after a burst), by author: `meta.author = auto` → free, `ai` (not the
 *    holding line) → ai, `sender_user_id` set → team. A welcome (`welcome`), a follow-up
 *    (`follow_up`, F8), the AI's holding line, a failed send, notes and system lines are NOT answers.
 *  - **First reply**: burst's first message → the answer's `sent_at` (its `created_at` while queued).
 *  - **AI spend** (USD — `ai_requests.cost_usd`; the shop stores no exchange rate): every
 *    `inbox_reply` request in the period, which covers auto-replies AND staff "Draft with AI".
 *  - **Saved by free answers**: free answers × average cost of one successful `inbox_reply` request
 *    in the period; null when there was none to price it by.
 *  - **Orders from chat**: no order records the conversation it came from (`orders.source` is the
 *    sales channel, which phone orders share), so this counts orders placed in the period, not
 *    cancelled, by a customer linked to a conversation who wrote within 7 days before ordering.
 */
final class InboxAnalytics
{
    public const int ANSWER_GRACE_HOURS = 24;

    public const int CHAT_BEFORE_ORDER_DAYS = 7;

    public const int TOP_REPLIES = 5;

    public const string ORDERS_BASIS = 'customer_wrote_within_7_days';

    /**
     * @return array{
     *     range: array{preset: string, from: string, to: string},
     *     customers_who_wrote: int,
     *     answered: array{free: int, ai: int, team: int, unanswered: int},
     *     automatic_share: array{total: string, free: string, ai: string}|null,
     *     first_reply_seconds: array{automatic_median: int|null, team_median: int|null},
     *     ai_spend_usd: string,
     *     saved_by_free_usd: string|null,
     *     daily: list<array{date: string, free: int, ai: int, team: int}>,
     *     top_saved_replies: list<array{saved_reply_id: int, shortcut: string, name: string, free: int, sent_by_staff: null}>,
     *     orders_from_chat: array{count: int, total: string, basis: string},
     *     welcomes_sent: int,
     *     follow_ups_sent: int
     * }
     */
    public function report(DateRange $range): array
    {
        [$start, $end] = $range->period()->utcBounds();
        $walk = $this->walk($start, $end);

        $daily = [];
        foreach ($range->period()->buckets(ReportGranularity::Day) as $bucket) {
            $day = $walk['daily'][$bucket['key']] ?? ['free' => 0, 'ai' => 0, 'team' => 0];
            $daily[] = ['date' => $bucket['key'], ...$day];
        }

        [$spend, $savedByFree] = $this->spend($start, $end, $walk['answered']['free']);

        return [
            'range' => ['preset' => $range->preset, 'from' => $range->fromDate(), 'to' => $range->toDate()],
            'customers_who_wrote' => count($walk['wrote']),
            'answered' => $walk['answered'],
            'automatic_share' => self::share($walk['answered']),
            'first_reply_seconds' => ['automatic_median' => self::median($walk['gaps_auto']), 'team_median' => self::median($walk['gaps_team'])],
            'ai_spend_usd' => $spend,
            'saved_by_free_usd' => $savedByFree,
            'daily' => $daily,
            'top_saved_replies' => $this->topReplies($walk['free_by_reply']),
            'orders_from_chat' => $this->ordersFromChat($start, $end),
            'welcomes_sent' => $walk['welcomes'],
            'follow_ups_sent' => $walk['follow_ups'],
        ];
    }

    /**
     * One streamed pass over the period's sent messages (plus the answer grace), in thread order.
     *
     * @return array{
     *     wrote: array<int, true>,
     *     answered: array{free: int, ai: int, team: int, unanswered: int},
     *     gaps_auto: list<int>,
     *     gaps_team: list<int>,
     *     daily: array<string, array{free: int, ai: int, team: int}>,
     *     free_by_reply: array<int, array<string, true>>,
     *     welcomes: int,
     *     follow_ups: int
     * }
     */
    private function walk(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $out = [
            'wrote' => [],
            'answered' => ['free' => 0, 'ai' => 0, 'team' => 0, 'unanswered' => 0],
            'gaps_auto' => [],
            'gaps_team' => [],
            'daily' => [],
            'free_by_reply' => [],
            'welcomes' => 0,
            'follow_ups' => 0,
        ];

        $messages = ConversationMessage::query()
            ->whereIn('kind', MessageKind::sentValues())
            ->where('created_at', '>=', $start)
            ->where('created_at', '<', $end->addHours(self::ANSWER_GRACE_HOURS))
            ->orderBy('conversation_id')->orderBy('id')
            ->select(['id', 'conversation_id', 'direction', 'meta', 'sender_user_id', 'delivery_status', 'created_at', 'sent_at'])
            ->cursor();

        $conversation = null;
        /** @var CarbonImmutable|null $burst first message of the open burst, when it is in the period */
        $burst = null;
        $open = false;

        foreach ($messages as $m) {
            if ($m->conversation_id !== $conversation) {
                if ($open && $burst !== null) {
                    $out['answered']['unanswered']++;
                }
                $conversation = $m->conversation_id;
                $burst = null;
                $open = false;
            }
            if ($m->created_at === null) {
                continue;
            }
            $at = CarbonImmutable::instance($m->created_at);
            $inPeriod = $at->greaterThanOrEqualTo($start) && $at->lessThan($end);

            if ($m->direction === MessageDirection::In) {
                if ($inPeriod) {
                    $out['wrote'][$m->conversation_id] = true;
                }
                if (! $open) {
                    $open = true;
                    $burst = $inPeriod ? $at : null;
                }

                continue;
            }

            if ($m->delivery_status === DeliveryStatus::Failed) {
                continue;
            }
            $meta = $m->meta ?? [];
            $author = is_string($meta['author'] ?? null) ? $meta['author'] : null;

            if ($inPeriod && $author === 'welcome') {
                $out['welcomes']++;
            }
            if ($inPeriod && $author === 'follow_up') {
                $out['follow_ups']++;
            }
            if ($inPeriod && $author === 'auto' && is_int($meta['saved_reply_id'] ?? null)) {
                // One free answer may be several messages (text + product cards): count it once.
                $out['free_by_reply'][$meta['saved_reply_id']][(string) ($meta['auto_for'] ?? $m->id)] = true;
            }

            $kind = match (true) {
                $author === 'auto' => 'free',
                $author === 'ai' && ($meta['holding'] ?? false) !== true => 'ai',
                $author === null && $m->sender_user_id !== null => 'team',
                default => null,
            };
            if ($kind === null || ! $open) {
                continue;
            }
            $open = false;
            if ($burst === null) {
                continue; // the burst began before the period
            }

            $out['answered'][$kind]++;
            $day = DhakaDate::dayOf($burst);
            $out['daily'][$day] ??= ['free' => 0, 'ai' => 0, 'team' => 0];
            $out['daily'][$day][$kind]++;

            $answeredAt = $m->sent_at instanceof DateTimeInterface ? $m->sent_at : $at;
            $gap = max(0, $answeredAt->getTimestamp() - $burst->getTimestamp());
            if ($kind === 'team') {
                $out['gaps_team'][] = $gap;
            } else {
                $out['gaps_auto'][] = $gap;
            }
            $burst = null;
        }
        if ($open && $burst !== null) {
            $out['answered']['unanswered']++;
        }

        return $out;
    }

    /**
     * @param  array{free: int, ai: int, team: int, unanswered: int}  $answered
     * @return array{total: string, free: string, ai: string}|null
     */
    private static function share(array $answered): ?array
    {
        $all = array_sum($answered);
        if ($all === 0) {
            return null;
        }
        $pct = static fn (int $n): string => number_format(round($n * 100 / $all, 1), 1, '.', '');

        return ['total' => $pct($answered['free'] + $answered['ai']), 'free' => $pct($answered['free']), 'ai' => $pct($answered['ai'])];
    }

    /**
     * AI spend on inbox replies (USD, 2 places) and what the free answers would have cost.
     *
     * @return array{0: string, 1: string|null}
     */
    private function spend(CarbonImmutable $start, CarbonImmutable $end, int $free): array
    {
        $row = AiRequest::query()
            ->where('feature', AiFeature::InboxReply->value)
            ->where('created_at', '>=', $start)->where('created_at', '<', $end)
            ->selectRaw('COALESCE(SUM(cost_usd), 0) AS spent')
            ->selectRaw('COALESCE(SUM(CASE WHEN status = ? THEN cost_usd ELSE 0 END), 0) AS ok_spent', [AiRequest::OK])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS ok_count', [AiRequest::OK])
            ->toBase()->first();

        $spent = self::decimal($row->spent ?? '0');
        $okSpent = self::decimal($row->ok_spent ?? '0');
        $okCount = (int) ($row->ok_count ?? 0);

        $saved = $okCount === 0 ? null : self::round2(bcmul(bcdiv($okSpent, (string) $okCount, 8), (string) $free, 8));

        return [self::round2($spent), $saved];
    }

    /**
     * @param  array<int, array<string, true>>  $byReply
     * @return list<array{saved_reply_id: int, shortcut: string, name: string, free: int, sent_by_staff: null}>
     */
    private function topReplies(array $byReply): array
    {
        $counts = array_map(count(...), $byReply);
        if ($counts === []) {
            return [];
        }
        $replies = SavedReply::query()->whereKey(array_keys($counts))->get(['id', 'name', 'shortcut'])->keyBy('id');

        $rows = [];
        foreach ($counts as $id => $n) {
            $reply = $replies->get($id);
            if ($reply instanceof SavedReply) {
                // Staff sends (SendSavedReply) are written as plain staff messages with no saved-reply id,
                // so they cannot be attributed per period: null, never a guess.
                $rows[] = ['saved_reply_id' => $id, 'shortcut' => $reply->shortcut, 'name' => $reply->name, 'free' => $n, 'sent_by_staff' => null];
            }
        }
        usort($rows, static fn (array $a, array $b): int => [$b['free'], $a['shortcut']] <=> [$a['free'], $b['shortcut']]);

        return array_slice($rows, 0, self::TOP_REPLIES);
    }

    /** @return array{count: int, total: string, basis: string} */
    private function ordersFromChat(CarbonImmutable $start, CarbonImmutable $end): array
    {
        $wrote = [];
        ConversationMessage::query()
            ->join('inbox_conversations', 'inbox_conversations.id', '=', 'inbox_messages.conversation_id')
            ->whereNotNull('inbox_conversations.customer_id')
            ->where('inbox_messages.direction', MessageDirection::In->value)
            ->where('inbox_messages.created_at', '>=', $start->subDays(self::CHAT_BEFORE_ORDER_DAYS))
            ->where('inbox_messages.created_at', '<', $end)
            ->orderBy('inbox_messages.created_at')
            ->toBase()
            ->select(['inbox_conversations.customer_id', 'inbox_messages.created_at'])
            ->get()
            ->each(function (object $row) use (&$wrote): void {
                $wrote[(int) $row->customer_id][] = CarbonImmutable::parse((string) $row->created_at, 'UTC')->getTimestamp();
            });

        $count = 0;
        $total = '0.00';
        if ($wrote !== []) {
            foreach (array_chunk(array_keys($wrote), 500) as $ids) {
                $orders = Order::query()
                    ->whereIn('customer_id', $ids)
                    ->whereNotNull('placed_at')
                    ->where('placed_at', '>=', $start)->where('placed_at', '<', $end)
                    ->where('status', '!=', OrderStatus::Cancelled->value)
                    ->toBase()->get(['customer_id', 'placed_at', 'grand_total']);
                foreach ($orders as $order) {
                    $placed = CarbonImmutable::parse((string) $order->placed_at, 'UTC')->getTimestamp();
                    $from = $placed - self::CHAT_BEFORE_ORDER_DAYS * 86400;
                    foreach ($wrote[(int) $order->customer_id] ?? [] as $t) {
                        if ($t >= $from && $t <= $placed) {
                            $count++;
                            $total = bcadd($total, self::decimal($order->grand_total), 2);
                            break;
                        }
                    }
                }
            }
        }

        return ['count' => $count, 'total' => $total, 'basis' => self::ORDERS_BASIS];
    }

    /** @param  list<int>  $values */
    private static function median(array $values): ?int
    {
        if ($values === []) {
            return null;
        }
        sort($values);
        $mid = intdiv(count($values), 2);

        return count($values) % 2 === 1 ? $values[$mid] : intdiv($values[$mid - 1] + $values[$mid], 2);
    }

    /** @return numeric-string */
    private static function decimal(mixed $value): string
    {
        $text = is_scalar($value) ? trim((string) $value) : '0';

        return is_numeric($text) ? $text : '0';
    }

    /** Half-up to 2 places, for a non-negative decimal string. */
    private static function round2(string $value): string
    {
        return bcadd(self::decimal($value), '0.005', 2);
    }
}
