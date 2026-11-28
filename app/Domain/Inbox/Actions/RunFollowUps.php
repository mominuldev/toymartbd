<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Services\FollowUpJudge;
use App\Domain\Inbox\Services\FollowUpSettings;
use Illuminate\Support\Carbon;

/**
 * One pass of the follow-up runner (F8; `toymart:inbox:follow-ups`, every minute). No transaction of
 * its own — each step is its own Action:
 *
 *  1. every WhatsApp/Messenger conversation (on a switched-on channel, while follow-ups are on) whose
 *     customer wrote within the last 23 hours is tracked and judged ({@see TrackFollowUp});
 *  2. every due reminder is sent or skipped ({@see SendFollowUp}) — also while follow-ups are off, so a
 *     plan made before the switch went off ends `skipped · disabled` instead of hanging;
 *  3. an unfinished row whose customer went quiet 23 hours ago is closed (planned → `window_closing`);
 *  4. "ordered after": an order by the linked customer after a reminder is stamped on the row (stats).
 */
final readonly class RunFollowUps
{
    /** Ordered-after is looked for this many days after the first reminder (the stats window). */
    public const int ORDERED_AFTER_DAYS = 14;

    public function __construct(
        private TrackFollowUp $track,
        private SendFollowUp $send,
        private FollowUpSettings $settings,
        private FollowUpJudge $judge,
    ) {}

    /** @return array{tracked: int, sent: int, closed: int} */
    public function handle(): array
    {
        $tracked = 0;
        $channels = array_map(static fn ($c): string => $c->value, $this->settings->watchedChannels());
        if ($channels !== []) {
            Conversation::query()
                ->with('customer')
                ->whereIn('channel', $channels)
                ->where('last_inbound_at', '>', now()->subHours(FollowUpJudge::CAP_HOURS))
                ->orderBy('id')
                ->chunkById(200, function ($conversations) use (&$tracked): void {
                    foreach ($conversations as $conversation) {
                        if ($this->track->handle($conversation) !== null) {
                            $tracked++;
                        }
                    }
                });
        }

        $sent = 0;
        InboxFollowUp::query()
            ->with('conversation.customer')
            ->where('status', FollowUpStatus::Planned->value)
            ->where('next_due_at', '<=', now())
            ->orderBy('next_due_at')
            ->limit(500)
            ->get()
            ->each(function (InboxFollowUp $row) use (&$sent): void {
                if ($this->send->handle($row)) {
                    $sent++;
                }
            });

        $cutoff = now()->subHours(FollowUpJudge::CAP_HOURS);
        $closed = InboxFollowUp::query()->where('status', FollowUpStatus::Planned->value)->where('inbound_at', '<=', $cutoff)
            ->update(['status' => FollowUpStatus::Skipped->value, 'skip_reason' => FollowUpSkipReason::WindowClosing->value, 'next_due_at' => null, 'updated_at' => now()]);
        $closed += InboxFollowUp::query()->where('status', FollowUpStatus::Watching->value)->where('inbound_at', '<=', $cutoff)
            ->update(['status' => FollowUpStatus::Cancelled->value, 'updated_at' => now()]);

        $this->stampOrders();

        return ['tracked' => $tracked, 'sent' => $sent, 'closed' => $closed];
    }

    private function stampOrders(): void
    {
        InboxFollowUp::query()
            ->with('conversation')
            ->where('step', '>', 0)
            ->whereNull('ordered_at')
            ->where('first_sent_at', '>=', now()->subDays(self::ORDERED_AFTER_DAYS))
            ->whereHas('conversation', static fn ($q) => $q->whereNotNull('customer_id'))
            ->limit(500)
            ->get()
            ->each(function (InboxFollowUp $row): void {
                $at = $row->first_sent_at instanceof Carbon ? $this->judge->orderedAt($row->conversation, $row->first_sent_at) : null;
                if ($at !== null) {
                    $row->forceFill(['ordered_at' => $at])->save();
                }
            });
    }
}
