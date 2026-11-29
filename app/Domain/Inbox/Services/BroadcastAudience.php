<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Inbox\DTOs\BroadcastReach;
use App\Domain\Inbox\Enums\BroadcastBoughtBefore;
use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Who a broadcast reaches (F9) — one resolver for the live reach count, the composer's sample recipient
 * and the moment a broadcast starts, so the three can never disagree.
 *
 * The audience ("1 · Who"):
 *  - `channels`: the chat channels with Meta's 24-hour window ({@see self::channels()}); never live chat or
 *    the web form;
 *  - `inbound_within_hours`: the customer wrote within the last 1–23 hours ({@see self::HOURS}; 23 is Meta's
 *    24 hours minus a margin for the queue);
 *  - `interests`: hot / warm / none from the follow-up judge (F8): the conversation's latest judged visit;
 *    never judged = none. Empty = everyone;
 *  - `bought_before`: any / yes (the linked customer has a delivered or completed order) / no;
 *  - `skip_recent_hours`: skip anyone a broadcast reached within the last 6–168 hours.
 *
 * Always excluded, and counted by reason: not-a-customer chats (F5), chats that replied STOP to a broadcast
 * (`opted_out`), chats whose automatic messages are off,
 * handed over or paused ({@see FreeReplyGate::stillAllowed()}), and chats another broadcast reached recently.
 *
 * @phpstan-type AudienceValues array{channels: list<string>, inbound_within_hours: int, interests: list<string>, bought_before: string, skip_recent_hours: int}
 */
final readonly class BroadcastAudience
{
    /** "Messaged us in the last …" — never more than 23 hours (Meta's window minus a margin). */
    public const array HOURS = [1, 2, 3, 6, 12, 18, 23];

    public const int CAP_HOURS = 23;

    /** "Skip anyone messaged by a broadcast in the last …" */
    public const array SKIP_RECENT_HOURS = [6, 12, 24, 48, 72, 168];

    public const array DEFAULTS = [
        'channels' => ['whatsapp', 'messenger'],
        'inbound_within_hours' => 23,
        'interests' => [],
        'bought_before' => 'any',
        'skip_recent_hours' => 24,
    ];

    public function __construct(private FreeReplyGate $gate, private ReplyWindow $window) {}

    /**
     * The channels a broadcast may use: every sending channel with Meta's 24-hour window (WhatsApp,
     * Messenger — and Instagram once its channel exists with a window), less the channels in `inbox_broadcasts.blocked_channels` — where Meta's policy would not allow a
     * promotional message inside the window. None today: docs/_research/meta-messaging-policy-2026.md (F0) found
     * promotional content allowed inside the window on Messenger and Instagram (as `UPDATE`) and not prohibited
     * on WhatsApp.
     *
     * @return list<InboxChannel>
     */
    public static function channels(): array
    {
        $blocked = config('inbox_broadcasts.blocked_channels', []);
        $blocked = is_array($blocked) ? $blocked : [];

        return array_values(array_filter(
            InboxChannel::cases(),
            static fn (InboxChannel $c): bool => $c->canSend() && $c->hasServiceWindow() && ! in_array($c->value, $blocked, true),
        ));
    }

    /** @return list<string> */
    public static function channelValues(): array
    {
        return array_map(static fn (InboxChannel $c): string => $c->value, self::channels());
    }

    /**
     * @param  array<array-key, mixed>|null  $raw
     * @return AudienceValues
     */
    public static function normalise(?array $raw): array
    {
        $raw ??= [];
        $list = static fn (mixed $v, array $allowed): array => is_array($v) ? array_values(array_unique(array_filter($v, static fn (mixed $x): bool => is_string($x) && in_array($x, $allowed, true)))) : [];
        $hours = is_numeric($raw['inbound_within_hours'] ?? null) ? (int) $raw['inbound_within_hours'] : self::DEFAULTS['inbound_within_hours'];
        $skip = is_numeric($raw['skip_recent_hours'] ?? null) ? (int) $raw['skip_recent_hours'] : self::DEFAULTS['skip_recent_hours'];
        $bought = is_string($raw['bought_before'] ?? null) ? BroadcastBoughtBefore::tryFrom($raw['bought_before']) : null;

        /** @var list<string> $channels */
        $channels = $list($raw['channels'] ?? self::DEFAULTS['channels'], self::channelValues());
        /** @var list<string> $interests */
        $interests = $list($raw['interests'] ?? [], array_map(static fn (FollowUpTemperature $t): string => $t->value, FollowUpTemperature::cases()));

        return [
            'channels' => $channels,
            'inbound_within_hours' => in_array($hours, self::HOURS, true) ? $hours : self::CAP_HOURS,
            'interests' => $interests,
            'bought_before' => ($bought ?? BroadcastBoughtBefore::Any)->value,
            'skip_recent_hours' => in_array($skip, self::SKIP_RECENT_HOURS, true) ? $skip : self::DEFAULTS['skip_recent_hours'],
        ];
    }

    /**
     * The audience now. `$broadcastId` is left out of "recently broadcast" (its own rows).
     *
     * @param  AudienceValues  $audience
     */
    public function resolve(array $audience, ?int $broadcastId = null, ?Carbon $now = null): BroadcastReach
    {
        $now ??= now();
        $candidates = $this->candidates($audience, $now)->with('customer')->orderByDesc('last_inbound_at')->orderByDesc('id')->get()->all();
        $candidates = $this->byInterest($candidates, $audience['interests']);
        $ids = array_map(static fn (Conversation $c): int => $c->id, $candidates);
        $recent = $this->recentlyBroadcast($ids, $audience['skip_recent_hours'], $broadcastId, $now);

        $eligible = [];
        $excluded = [];
        foreach ($candidates as $conversation) {
            $reason = match (true) {
                $conversation->isNotCustomer() => BroadcastSkipReason::NotCustomer,
                self::optedOut($conversation) => BroadcastSkipReason::OptedOut,
                ! $this->gate->stillAllowed($conversation) => BroadcastSkipReason::AutomationOff,
                isset($recent[$conversation->id]) => BroadcastSkipReason::RecentlyBroadcast,
                default => null,
            };
            if ($reason === null) {
                $eligible[] = $conversation;
            } else {
                $excluded[$conversation->id] = $reason;
            }
        }

        return new BroadcastReach($eligible, $excluded);
    }

    /**
     * May a broadcast message still go to this chat now (re-checked per recipient at send time)? Null = yes;
     * otherwise why not. The window must be `open` and the customer's last message under 23 hours old.
     */
    public function sendBlocker(Conversation $conversation, ?Carbon $now = null): ?BroadcastSkipReason
    {
        $now ??= now();

        return match (true) {
            $conversation->isNotCustomer() => BroadcastSkipReason::NotCustomer,
            self::optedOut($conversation) => BroadcastSkipReason::OptedOut,
            ! self::insideCap($conversation, $now) || $this->window->for($conversation, $now)->state !== ReplyState::Open => BroadcastSkipReason::WindowClosed,
            ! $this->gate->stillAllowed($conversation) => BroadcastSkipReason::AutomationOff,
            default => null,
        };
    }

    /** The customer replied STOP to a broadcast (F9 opt-out). */
    public static function optedOut(Conversation $conversation): bool
    {
        return $conversation->getAttribute('broadcasts_opted_out_at') !== null;
    }

    /** The customer wrote less than {@see self::CAP_HOURS} hours ago. */
    public static function insideCap(Conversation $conversation, ?Carbon $now = null): bool
    {
        return $conversation->last_inbound_at !== null && ($now ?? now())->lessThan($conversation->last_inbound_at->copy()->addHours(self::CAP_HOURS));
    }

    /**
     * The audience rules that SQL can answer: channel, recency, bought before.
     *
     * @param  AudienceValues  $audience
     * @return Builder<Conversation>
     */
    private function candidates(array $audience, Carbon $now): Builder
    {
        $hours = min($audience['inbound_within_hours'], self::CAP_HOURS);
        $delivered = static fn ($q) => $q->select(DB::raw(1))->from('orders')
            ->whereColumn('orders.customer_id', 'inbox_conversations.customer_id')
            ->whereIn('orders.status', [OrderStatus::Delivered->value, OrderStatus::Completed->value]);

        return Conversation::query()
            ->whereIn('channel', $audience['channels'] === [] ? ['-'] : $audience['channels'])
            ->where('last_inbound_at', '>', $now->copy()->subHours($hours))
            ->where('last_inbound_at', '<=', $now)
            ->when($audience['bought_before'] === BroadcastBoughtBefore::Yes->value, static fn (Builder $q) => $q->whereExists($delivered))
            ->when($audience['bought_before'] === BroadcastBoughtBefore::No->value, static fn (Builder $q) => $q->whereNotExists($delivered));
    }

    /**
     * Keep the chats whose latest judged follow-up visit has one of these temperatures (never judged = none).
     *
     * @param  list<Conversation>  $candidates
     * @param  list<string>  $interests
     * @return list<Conversation>
     */
    private function byInterest(array $candidates, array $interests): array
    {
        if ($interests === [] || $candidates === []) {
            return $candidates;
        }
        $latest = [];
        InboxFollowUp::query()
            ->whereIn('conversation_id', array_map(static fn (Conversation $c): int => $c->id, $candidates))
            ->whereNotNull('judged_at')
            ->orderBy('id')
            ->get(['id', 'conversation_id', 'temperature'])
            ->each(function (InboxFollowUp $f) use (&$latest): void {
                $latest[$f->conversation_id] = $f->temperature->value;
            });

        return array_values(array_filter($candidates, static fn (Conversation $c): bool => in_array($latest[$c->id] ?? FollowUpTemperature::None->value, $interests, true)));
    }

    /**
     * @param  list<int>  $ids
     * @return array<int, true>
     */
    private function recentlyBroadcast(array $ids, int $hours, ?int $broadcastId, Carbon $now): array
    {
        if ($ids === []) {
            return [];
        }

        $recent = [];
        InboxBroadcastRecipient::query()
            ->whereIn('conversation_id', $ids)
            ->whereIn('status', [BroadcastRecipientStatus::Queued->value, BroadcastRecipientStatus::Sent->value])
            ->where('written_at', '>=', $now->copy()->subHours($hours))
            ->when($broadcastId !== null, static fn ($q) => $q->where('broadcast_id', '!=', $broadcastId))
            ->pluck('conversation_id')
            ->each(static function (mixed $id) use (&$recent): void {
                $recent[(int) $id] = true;
            });

        return $recent;
    }

    /** May this reply be broadcast: shared with the team and not archived. */
    public static function usableReply(?int $replyId): ?SavedReply
    {
        return WelcomeSettings::usable($replyId);
    }
}
