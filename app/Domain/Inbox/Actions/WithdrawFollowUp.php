<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Enums\FollowUpTemperature;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxFollowUp;
use Illuminate\Support\Facades\DB;

/**
 * A queued reminder that must not go any more (F8), called by
 * {@see \App\Domain\Inbox\Jobs\SendInboxMessage} when its turn comes. Deletes it and the rest of
 * that reminder still queued (it never left), and puts the plan back:
 *
 *  - the customer wrote first (`$reason` null): before any reminder went, the visit is watched again;
 *    after one, the plan ends `replied`;
 *  - otherwise `skipped` with the reason (a teammate stepped in, automation stopped, the window closed).
 */
final readonly class WithdrawFollowUp
{
    public function handle(ConversationMessage $message, ?FollowUpSkipReason $reason): void
    {
        $meta = $message->meta ?? [];
        $id = is_int($meta['follow_up_id'] ?? null) ? $meta['follow_up_id'] : 0;
        $step = is_int($meta['step'] ?? null) ? $meta['step'] : 0;

        DB::transaction(function () use ($message, $id, $step, $reason): void {
            ConversationMessage::query()
                ->where('conversation_id', $message->conversation_id)
                ->where('delivery_status', DeliveryStatus::Queued->value)
                ->where('meta->author', 'follow_up')
                ->where('meta->follow_up_id', $id)
                ->where('meta->step', $step)
                ->delete();

            $row = InboxFollowUp::query()->lockForUpdate()->find($id);
            if (! $row instanceof InboxFollowUp || $row->step !== $step) {
                return; // Already put back by a sibling message.
            }
            $row->step = $step - 1;
            $row->last_sent_message_id = null;
            $row->next_due_at = null;
            if ($row->step === 0) {
                $row->first_sent_at = null;
                $row->last_sent_at = null;
            }

            if ($reason === null && $row->step === 0) {
                $row->status = FollowUpStatus::Watching;
                $row->temperature = FollowUpTemperature::None;
                $row->judged_at = null;
            } elseif ($reason === null) {
                $row->status = FollowUpStatus::Replied;
                $row->replied_at = now();
            } else {
                $row->status = FollowUpStatus::Skipped;
                $row->skip_reason = $reason;
            }
            $row->save();
        });
    }
}
