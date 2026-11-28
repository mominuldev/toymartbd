<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Services\FollowUpJudge;
use App\Domain\Inbox\Services\FollowUpSettings;
use Illuminate\Support\Carbon;

/**
 * Keeps one conversation's follow-up row in step with the customer (F8), once a minute from
 * {@see RunFollowUps}. Writes only the follow-up row — one row, no transaction needed; nothing is
 * sent here ({@see SendFollowUp} does that).
 *
 *  - A new visit (a customer message after 24 h without one) opens a `watching` row; an unfinished
 *    row of the previous visit is `cancelled`.
 *  - The customer writing again in the same visit: before any reminder went, the plan is judged again
 *    later (back to `watching`); after a reminder, the plan ends (`replied`). A skip for a lasting
 *    reason (a teammate, an order, "no", not a customer) stays.
 *  - 3 hours after their last message a `watching` row is judged: `none` → `cancelled`; hot or warm →
 *    `planned` for +3 h (hot) or +20 h (warm), or `skipped` with the reason.
 */
final readonly class TrackFollowUp
{
    /** Skips that end the visit's plan even if the customer writes again. */
    private const array LASTING = [
        FollowUpSkipReason::TeammateHasChat,
        FollowUpSkipReason::Ordered,
        FollowUpSkipReason::SaidNo,
        FollowUpSkipReason::NotCustomer,
    ];

    public function __construct(private FollowUpJudge $judge, private FollowUpSettings $settings) {}

    public function handle(Conversation $conversation): ?InboxFollowUp
    {
        $last = $conversation->last_inbound_at;
        if ($last === null) {
            return null;
        }
        $row = InboxFollowUp::query()->where('conversation_id', $conversation->id)->orderByDesc('visit_started_at')->first();

        if ($row === null || ! $row->inbound_at->equalTo($last)) {
            $start = $this->judge->visitStart($conversation);
            if ($start === null) {
                return null;
            }
            if ($row !== null && $row->visit_started_at->equalTo($start)) {
                $this->wroteAgain($row, $conversation, $last);
            } else {
                if ($row !== null && in_array($row->status, [FollowUpStatus::Watching, FollowUpStatus::Planned], true)) {
                    $row->forceFill(['status' => FollowUpStatus::Cancelled, 'next_due_at' => null])->save();
                }
                if ($last->lessThanOrEqualTo(now()->subHours(FollowUpJudge::CAP_HOURS))) {
                    return null; // Too late to remind anyone.
                }
                $row = InboxFollowUp::query()->firstOrCreate(
                    ['conversation_id' => $conversation->id, 'visit_started_at' => $start],
                    ['inbound_at' => $last, 'status' => FollowUpStatus::Watching],
                );
            }
        }

        if ($row->status === FollowUpStatus::Watching && $row->inbound_at->lessThanOrEqualTo(now()->subHours(FollowUpJudge::JUDGE_AFTER_HOURS))) {
            $this->judgeNow($row, $conversation);
        }

        return $row;
    }

    private function wroteAgain(InboxFollowUp $row, Conversation $conversation, Carbon $last): void
    {
        $row->inbound_at = $last->copy();
        $lasting = $row->status === FollowUpStatus::Skipped && in_array($row->skip_reason, self::LASTING, true);

        if ($row->step > 0 && in_array($row->status, [FollowUpStatus::Planned, FollowUpStatus::Sent, FollowUpStatus::Skipped], true)) {
            // They answered a reminder: the plan is over.
            $row->status = FollowUpStatus::Replied;
            $row->replied_at = $this->firstReplyAfter($conversation, $row->last_sent_at) ?? $last->copy();
            $row->next_due_at = null;
        } elseif ($row->step === 0 && ! $lasting && $row->status !== FollowUpStatus::Replied) {
            // Nothing went yet: watch again and judge 3 hours after this message.
            $row->status = FollowUpStatus::Watching;
            $row->temperature = FollowUpTemperature::None;
            $row->judged_at = null;
            $row->next_due_at = null;
            $row->skip_reason = null;
        }
        $row->save();
    }

    private function judgeNow(InboxFollowUp $row, Conversation $conversation): void
    {
        $temperature = $this->judge->temperature($conversation, $row->visit_started_at);
        $row->judged_at = now();
        $row->temperature = $temperature;

        if ($temperature === FollowUpTemperature::None) {
            $row->status = FollowUpStatus::Cancelled;
            $row->save();

            return;
        }

        $due = $row->inbound_at->copy()->addHours($temperature === FollowUpTemperature::Hot ? FollowUpJudge::FIRST_HOT_HOURS : FollowUpJudge::LATE_HOURS);
        $reason = $this->settings->stepsFor($temperature) > 0 ? $this->judge->skipReason($row, $conversation, 1, $due) : FollowUpSkipReason::ReplyNotReady;
        if ($reason === FollowUpSkipReason::Ordered) {
            $row->ordered_at = $this->judge->orderedAt($conversation, $row->visit_started_at);
        }
        $row->status = $reason === null ? FollowUpStatus::Planned : FollowUpStatus::Skipped;
        $row->skip_reason = $reason;
        $row->next_due_at = $reason === null ? $due : null;
        $row->save();
    }

    private function firstReplyAfter(Conversation $conversation, ?Carbon $after): ?Carbon
    {
        if ($after === null) {
            return null;
        }

        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->where('created_at', '>=', $after)
            ->orderBy('id')
            ->first(['id', 'created_at'])?->created_at;
    }
}
