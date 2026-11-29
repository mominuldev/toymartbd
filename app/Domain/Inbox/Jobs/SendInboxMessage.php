<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Actions\QueueAiReply;
use App\Domain\Inbox\Actions\RecordBroadcastDelivery;
use App\Domain\Inbox\Actions\WithdrawFollowUp;
use App\Domain\Inbox\DTOs\OutboundMessage;
use App\Domain\Inbox\DTOs\OutboundTemplate;
use App\Domain\Inbox\Enums\BroadcastSkipReason;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\FollowUpSkipReason;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Services\AutoReplyGate;
use App\Domain\Inbox\Services\BroadcastAudience;
use App\Domain\Inbox\Services\ChatAttachments;
use App\Domain\Inbox\Services\FollowUpJudge;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Inbox\Services\InboxChannels;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Inbox\Support\MessagePreview;
use App\Domain\Notification\Contracts\WhatsAppTemplateLibrary;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Throwable;

/**
 * Sends one queued reply through the channel's driver — after commit, on the `notify` queue,
 * outside any transaction (rule 4). The payload is only the message id; the recipient is
 * re-read from the conversation, so no thread id or phone sits on the queue (rule 20).
 *
 * Only `kind = text|template, direction = out, status = queued` is ever sent: a note or a
 * system line cannot reach a driver even if its id were queued. The reply state is re-checked
 * here ({@see ReplyWindow}) — a reply queued at 23:59 that runs after the window closed fails
 * as `outside_window` rather than earning a provider error; on Messenger the tag is decided
 * now (`HUMAN_AGENT` only in the human-agent period, with the switch still on). A template is
 * sent only on WhatsApp in state `template_only` and only while the library still reports it
 * approved (`template_unavailable` otherwise). A thrown transport error is retried; after the
 * last try the message is `failed`.
 *
 * An AI reply (`meta.author = ai`) is queued with a delay while the customer sees the typing
 * indicator. When its turn comes it is checked again: if staff replied, paused or switched off the
 * AI, the customer wrote again (the newer message gets its own answer) or the window is no longer
 * `open`, it is WITHDRAWN — deleted, since it never left. Once sent it becomes the thread's last
 * message and clears Needs human (a handover holding message leaves Needs human on).
 *
 * A free saved-reply answer (`meta.author = auto`, F2) is treated the same way, against
 * {@see FreeReplyGate::stillAllowed()} instead of the AI's gate.
 *
 * A welcome (`meta.author = welcome`, F3) is treated like the holding line: withdrawn when the window
 * is no longer `open` or a person replied after it; once sent it becomes the last message but leaves
 * Needs human as it is — a welcome is not an answer.
 *
 * A follow-up reminder (`meta.author = follow_up`, F8) is withdrawn when its turn comes if the customer
 * wrote after it was queued, a person replied or took the chat, automatic replies stopped
 * ({@see FreeReplyGate::stillAllowed()}), the window is no longer `open` or 23 hours have passed since
 * the customer's last message ({@see WithdrawFollowUp} puts the plan back). Once sent it becomes the
 * last message but leaves Needs human as it is.
 *
 * A broadcast message (`meta.author = broadcast`, F9) is withdrawn when its turn comes if the broadcast was
 * cancelled, the customer is now marked not a customer, the window is no longer `open` or 23 hours passed,
 * or automatic messages stopped in the chat ({@see BroadcastAudience::sendBlocker()}); a test message only
 * if the window is no longer `open`. The recipient row is settled sent / skipped / failed
 * ({@see RecordBroadcastDelivery}). Once sent it becomes the last message but leaves Needs human as it is.
 *
 * A message with `meta.attachment` (a photo, video or voice note from a saved reply, F1b) is sent as that
 * file ({@see ChatAttachments::outbound()}); when the file is gone or the channel cannot take its format it
 * fails as `attachment_unavailable` and nothing reaches the provider.
 */
final class SendInboxMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries;

    /** @var list<int> */
    public array $backoff;

    public function __construct(public readonly int $messageId)
    {
        $this->afterCommit();
        $queue = config('inbox.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
        $tries = config('inbox.tries', 3);
        $this->tries = is_int($tries) ? $tries : 3;
        $backoff = config('inbox.backoff', [30, 120]);
        $this->backoff = is_array($backoff) ? array_values(array_map(intval(...), $backoff)) : [30, 120];
    }

    public function handle(InboxChannels $channels, ReplyWindow $window, WhatsAppTemplateLibrary $library, AutoReplyGate $gate, QueueAiReply $queue, FreeReplyGate $freeGate, WithdrawFollowUp $withdrawFollowUp, RecordBroadcastDelivery $broadcasts, BroadcastAudience $audience, ChatAttachments $attachments): void
    {
        $message = ConversationMessage::query()->with('conversation')->find($this->messageId);
        if ($message === null
            || ! in_array($message->kind, [MessageKind::Text, MessageKind::Template], true)
            || $message->direction !== MessageDirection::Out
            || $message->delivery_status !== DeliveryStatus::Queued
            || $message->body === null) {
            return;
        }

        $conversation = $message->conversation;
        $state = $window->for($conversation)->state;
        $author = $message->meta['author'] ?? null;
        $ai = $author === 'ai' || $author === 'auto' || $author === 'welcome' || $author === 'follow_up' || $author === 'broadcast';

        if ($author === 'ai' && $this->withdrawn($message, $conversation, $state, $gate, $queue)) {
            $message->delete();

            return;
        }
        if ($author === 'auto' && $this->autoWithdrawn($message, $conversation, $freeGate, $queue)) {
            $message->delete();

            return;
        }
        if ($author === 'welcome' && ($state !== ReplyState::Open || $this->staffRepliedAfter($message, $conversation))) {
            $message->delete();

            return;
        }
        if ($author === 'follow_up') {
            $why = $this->followUpWithdrawn($message, $conversation, $state, $freeGate);
            if ($why !== false) {
                $withdrawFollowUp->handle($message, $why);
                $message->delete();

                return;
            }
        }
        if ($author === 'broadcast') {
            $why = $this->broadcastWithdrawn($message, $conversation, $state, $audience);
            if ($why !== null) {
                $broadcasts->withdrawn($message, $why);
                $message->delete();

                return;
            }
        }
        $template = null;
        $tag = null;

        if ($message->kind === MessageKind::Template) {
            if ($conversation->channel !== InboxChannel::WhatsApp || $state !== ReplyState::TemplateOnly) {
                $this->fail($message, 'template_not_allowed', 'A template is sent only on WhatsApp after the 24-hour window closed.');

                return;
            }
            $template = $this->template($message, $library);
            if ($template === null) {
                $this->fail($message, 'template_unavailable', 'The template is no longer approved for sending.');

                return;
            }
        } else {
            if (! $state->allowsFreeForm()) {
                $this->fail($message, 'outside_window', 'The customer-service window closed before the reply was sent.');

                return;
            }
            $tag = $conversation->channel->supportsHumanAgentTag() ? $state->messengerTag() : null;
        }

        $attachment = null;
        if ($message->kind === MessageKind::Text && isset($message->meta['attachment'])) {
            $attachment = $attachments->outbound($message->meta['attachment'], $conversation->channel);
            if ($attachment === null) {
                $this->fail($message, 'attachment_unavailable', 'The photo, video or voice note is gone, or this channel cannot send its format.');

                return;
            }
        }

        $message->attempts++;
        if ($message->kind === MessageKind::Text) {
            $meta = $message->meta ?? [];
            unset($meta['tag']);
            if ($tag !== null) {
                $meta['tag'] = $tag;
            }
            $message->meta = $meta === [] ? null : $meta;
        }
        $message->save();

        $result = $channels->sender($conversation->channel)->send(new OutboundMessage(
            $conversation->channel,
            $message->id,
            $conversation->external_thread_id,
            $message->body,
            $template,
            $tag,
            // Proactive in-window sends go as UPDATE (F0 policy): follow-ups, and any message the
            // writer marked `meta.messaging_type = UPDATE` (broadcasts). Replies stay RESPONSE.
            (($message->meta['messaging_type'] ?? null) === 'UPDATE' || ($message->meta['author'] ?? null) === 'follow_up') ? 'UPDATE' : null,
            $attachment,
        ));

        if ($result->accepted) {
            $message->delivery_status = DeliveryStatus::Sent;
            $message->provider_message_id = $result->providerMessageId;
            $message->sent_at = now();
            $message->save();
            if ($ai) {
                $this->recordAiSent($message, $conversation);
            }
            if ($author === 'broadcast') {
                $broadcasts->sent($message);
            }

            return;
        }

        $this->fail($message, (string) $result->code, $result->reason);
    }

    /** The stored template send, re-validated against the library: still approved, same parameter count. */
    private function template(ConversationMessage $message, WhatsAppTemplateLibrary $library): ?OutboundTemplate
    {
        $meta = $message->meta ?? [];
        $name = $meta['template'] ?? null;
        $language = $meta['language'] ?? null;
        $parameters = $meta['parameters'] ?? null;
        if (! is_string($name) || ! is_string($language) || ! is_array($parameters)) {
            return null;
        }
        $parameters = array_values(array_map(static fn (mixed $p): string => is_scalar($p) ? (string) $p : '', $parameters));

        $approved = $library->find($name, $language);
        if ($approved === null || count($approved->parameters) !== count($parameters)) {
            return null;
        }

        return new OutboundTemplate($approved->providerTemplate, $approved->language, $parameters);
    }

    /** Should this queued AI reply no longer go? */
    private function withdrawn(ConversationMessage $message, Conversation $conversation, ReplyState $state, AutoReplyGate $gate, QueueAiReply $queue): bool
    {
        if ($state !== ReplyState::Open) {
            return true;
        }
        $for = $message->meta['ai_for'] ?? null;
        $for = is_int($for) ? $for : 0;

        if (($message->meta['holding'] ?? false) === true) {
            // The holding line ("a team member will reply") is pointless once a person has replied.
            return $this->staffRepliedAfter($message, $conversation);
        }

        return ! $gate->mayAnswer($conversation) || $queue->superseded($conversation, $for);
    }

    /** Should this queued free answer no longer go? Staff stepped in, or the customer wrote again. */
    private function autoWithdrawn(ConversationMessage $message, Conversation $conversation, FreeReplyGate $gate, QueueAiReply $queue): bool
    {
        $for = $message->meta['auto_for'] ?? null;

        return ! $gate->stillAllowed($conversation) || $queue->superseded($conversation, is_int($for) ? $for : 0);
    }

    /**
     * Should this queued follow-up no longer go? False = it may go; null = the customer wrote first;
     * otherwise the skip reason.
     */
    private function followUpWithdrawn(ConversationMessage $message, Conversation $conversation, ReplyState $state, FreeReplyGate $gate): FollowUpSkipReason|false|null
    {
        $customerWrote = ConversationMessage::query()->where('conversation_id', $conversation->id)->where('id', '>', $message->id)->where('direction', MessageDirection::In->value)->exists();

        return match (true) {
            $customerWrote => null,
            $conversation->assigned_to !== null || $this->staffRepliedAfter($message, $conversation) => FollowUpSkipReason::TeammateHasChat,
            $state !== ReplyState::Open || $conversation->last_inbound_at === null
                || ! now()->lessThan($conversation->last_inbound_at->copy()->addHours(FollowUpJudge::CAP_HOURS)) => FollowUpSkipReason::WindowClosing,
            ! $gate->stillAllowed($conversation) => FollowUpSkipReason::AutomationOff,
            default => false,
        };
    }

    /** Should this queued broadcast message no longer go (F9)? Null = it may go; otherwise why not. */
    private function broadcastWithdrawn(ConversationMessage $message, Conversation $conversation, ReplyState $state, BroadcastAudience $audience): ?BroadcastSkipReason
    {
        if (($message->meta['test'] ?? false) === true) {
            return $state === ReplyState::Open ? null : BroadcastSkipReason::WindowClosed;
        }
        $id = $message->meta['broadcast_id'] ?? null;
        $broadcast = is_int($id) ? InboxBroadcast::query()->find($id, ['id', 'status']) : null;
        if ($broadcast === null || $broadcast->status === BroadcastStatus::Cancelled) {
            return BroadcastSkipReason::Cancelled;
        }

        return $audience->sendBlocker($conversation);
    }

    /** A person replied after this automatic message was queued. */
    private function staffRepliedAfter(ConversationMessage $message, Conversation $conversation): bool
    {
        return ConversationMessage::query()->where('conversation_id', $conversation->id)->where('id', '>', $message->id)->whereNotNull('sender_user_id')->whereIn('kind', MessageKind::sentValues())->exists();
    }

    private function recordAiSent(ConversationMessage $message, Conversation $conversation): void
    {
        $conversation->last_message_at = now();
        $conversation->last_message_preview = MessagePreview::of($message->body);
        $conversation->last_message_direction = MessageDirection::Out->value;
        // Neither the holding line, a welcome (F3), a follow-up (F8) nor a broadcast (F9) answers the customer: Needs human stays.
        if (($message->meta['holding'] ?? false) !== true && ! in_array($message->meta['author'] ?? null, ['welcome', 'follow_up', 'broadcast'], true)) {
            $conversation->needs_human = false;
        }
        $conversation->save();
    }

    public function failed(?Throwable $e): void
    {
        $message = ConversationMessage::query()->find($this->messageId);
        if ($message !== null && $message->delivery_status === DeliveryStatus::Queued) {
            $this->fail($message, 'transport', 'The channel could not be reached.');
        }
    }

    private function fail(ConversationMessage $message, string $code, ?string $reason): void
    {
        $message->delivery_status = DeliveryStatus::Failed;
        $message->failure_code = mb_substr($code, 0, 64);
        $message->failure_reason = $reason === null ? null : mb_substr($reason, 0, 300);
        $message->failed_at = now();
        $message->save();
        if (($message->meta['author'] ?? null) === 'broadcast') {
            app(RecordBroadcastDelivery::class)->failed($message);
        }
    }
}
