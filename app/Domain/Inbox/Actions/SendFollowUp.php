<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\FollowUpStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxFollowUp;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\ChatAttachments;
use App\Domain\Inbox\Services\FollowUpJudge;
use App\Domain\Inbox\Services\FollowUpSettings;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Domain\Inbox\Services\TypingIndicator;
use App\Domain\Inbox\Support\ChatMedia;
use App\Domain\Inbox\Support\ProductCard;
use App\Domain\Inbox\Support\TypingDelay;
use Illuminate\Support\Facades\DB;

/**
 * Sends a due reminder (F8): the chosen shared saved reply, filled in by the server (rule 1), free — no
 * AI. Returns true when it was queued (or had been already).
 *
 *  - Every skip reason is checked again now ({@see FollowUpJudge::skipReason()}); a reason ends the
 *    plan as `skipped` with that reason. Never after 23 hours from the customer's last message.
 *  - Over the hourly automatic-reply limit ({@see FreeReplyGate::overHourlyLimit()}, which counts
 *    follow-ups) it waits {@see self::RETRY_MINUTES} minutes and tries again.
 *  - Written `queued` with `meta.author = follow_up` (`follow_up_id`, `step`, `temperature`,
 *    `saved_reply_id`, `shortcut`; a product card also carries `card`) under the conversation's row
 *    lock, idempotent per (follow-up, step), then sent after commit behind the typing delay (rule 4).
 *    {@see SendInboxMessage} withdraws it if the customer or staff wrote, or automation stopped, first.
 */
final readonly class SendFollowUp
{
    public const int RETRY_MINUTES = 10;

    public function __construct(
        private FollowUpJudge $judge,
        private FollowUpSettings $settings,
        private SavedReplyRenderer $renderer,
        private TypingIndicator $typing,
    ) {}

    public function handle(InboxFollowUp $followUp): bool
    {
        $conversation = $followUp->conversation;
        $step = $followUp->step + 1;
        if ($followUp->status !== FollowUpStatus::Planned || $followUp->next_due_at === null || $followUp->next_due_at->isFuture()) {
            return false;
        }
        if ($conversation->last_inbound_at === null || ! $conversation->last_inbound_at->equalTo($followUp->inbound_at)) {
            return false; // The customer wrote again: TrackFollowUp re-plans first.
        }
        if ($step > InboxFollowUp::MAX_STEPS) {
            $followUp->forceFill(['status' => FollowUpStatus::Sent, 'next_due_at' => null])->save();

            return false;
        }

        $reason = $this->judge->skipReason($followUp, $conversation, $step, now());
        if ($reason !== null) {
            $this->skip($followUp, $conversation, $reason);

            return false;
        }
        if (FreeReplyGate::overHourlyLimit($conversation)) {
            $followUp->forceFill(['next_due_at' => now()->addMinutes(self::RETRY_MINUTES)])->save();

            return false;
        }

        $reply = FollowUpSettings::usable($this->settings->replyIdFor($followUp->temperature, $step));
        $rendered = $reply === null ? null : $this->renderer->render($reply, $conversation);
        if ($reply === null || $rendered === null || ! $rendered->ready()) {
            $this->skip($followUp, $conversation, FollowUpSkipReason::ReplyNotReady);

            return false;
        }
        $steps = $this->settings->stepsFor($followUp->temperature);

        $created = DB::transaction(function () use ($followUp, $conversation, $step, $steps, $reply, $rendered): ?array {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            /** @var InboxFollowUp $row */
            $row = InboxFollowUp::query()->lockForUpdate()->findOrFail($followUp->id);
            if ($this->alreadyWritten($row, $step)) {
                return [];
            }
            if ($row->status !== FollowUpStatus::Planned || $row->step !== $step - 1
                || $locked->last_inbound_at === null || ! $locked->last_inbound_at->equalTo($row->inbound_at)
                || $this->judge->teammateHasChat($locked, $row->visit_started_at)) {
                return null;
            }

            $meta = [
                'author' => 'follow_up',
                'follow_up_id' => $row->id,
                'step' => $step,
                'temperature' => $row->temperature->value,
                'saved_reply_id' => $reply->id,
                'shortcut' => $reply->shortcut,
            ];
            $out = [];
            if (trim($rendered->text) !== '') {
                $out[] = $this->write($locked, $rendered->text, $meta);
            }
            foreach ($rendered->attachments as $a) {
                $out[] = $this->write($locked, ChatMedia::fallbackBody($a['type'], (string) $a['url'], $locked->locale()), $meta + ['attachment' => ChatAttachments::meta($a)]);
            }
            foreach ($rendered->products as $p) {
                $product = Product::query()->find($p['product_id']);
                if ($product instanceof Product) {
                    $out[] = $this->write($locked, ProductCard::text($product, $locked->locale()), $meta + ['card' => ['type' => 'product', 'product_id' => $product->id]]);
                }
            }
            if ($out === []) {
                return null;
            }

            $more = $step < min($steps, InboxFollowUp::MAX_STEPS);
            $row->forceFill([
                'step' => $step,
                'last_sent_message_id' => $out[0]->id,
                'first_sent_at' => $row->first_sent_at ?? now(),
                'last_sent_at' => now(),
                'status' => $more ? FollowUpStatus::Planned : FollowUpStatus::Sent,
                'next_due_at' => $more ? $row->inbound_at->copy()->addHours(FollowUpJudge::LATE_HOURS) : null,
            ])->save();

            return $out;
        });

        if ($created === null) {
            return false;
        }
        if ($created === []) {
            return true; // A retried run: this step was written already.
        }

        $this->typing->show($conversation, null);
        $delay = 0;
        foreach ($created as $message) {
            $delay += TypingDelay::seconds((string) $message->body);
            SendInboxMessage::dispatch($message->id)->delay(now()->addSeconds($delay));
        }
        SavedReply::query()->whereKey($reply->id)->increment('use_count', 1, ['last_used_at' => now()]);

        return true;
    }

    private function skip(InboxFollowUp $followUp, Conversation $conversation, FollowUpSkipReason $reason): void
    {
        $followUp->forceFill([
            'status' => FollowUpStatus::Skipped,
            'skip_reason' => $reason,
            'next_due_at' => null,
            'ordered_at' => $reason === FollowUpSkipReason::Ordered ? $this->judge->orderedAt($conversation, $followUp->visit_started_at) : $followUp->ordered_at,
        ])->save();
    }

    private function alreadyWritten(InboxFollowUp $row, int $step): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $row->conversation_id)
            ->where('meta->author', 'follow_up')
            ->where('meta->follow_up_id', $row->id)
            ->where('meta->step', $step)
            ->exists();
    }

    /** @param  array<string, mixed>  $meta */
    private function write(Conversation $conversation, string $body, array $meta): ConversationMessage
    {
        return ConversationMessage::query()->create([
            'conversation_id' => $conversation->id,
            'channel' => $conversation->channel,
            'direction' => MessageDirection::Out,
            'kind' => MessageKind::Text,
            'body' => $body,
            'meta' => $meta,
            'delivery_status' => DeliveryStatus::Queued,
        ]);
    }
}
