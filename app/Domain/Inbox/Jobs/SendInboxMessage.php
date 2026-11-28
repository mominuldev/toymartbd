<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Jobs;

use App\Domain\Inbox\Actions\QueueAiReply;
use App\Domain\Inbox\DTOs\OutboundMessage;
use App\Domain\Inbox\DTOs\OutboundTemplate;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\ReplyState;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Services\AutoReplyGate;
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

    public function handle(InboxChannels $channels, ReplyWindow $window, WhatsAppTemplateLibrary $library, AutoReplyGate $gate, QueueAiReply $queue, FreeReplyGate $freeGate): void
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
        $ai = $author === 'ai' || $author === 'auto';

        if ($author === 'ai' && $this->withdrawn($message, $conversation, $state, $gate, $queue)) {
            $message->delete();

            return;
        }
        if ($author === 'auto' && $this->autoWithdrawn($message, $conversation, $freeGate, $queue)) {
            $message->delete();

            return;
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
            $tag = $conversation->channel === InboxChannel::Messenger ? $state->messengerTag() : null;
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
        ));

        if ($result->accepted) {
            $message->delivery_status = DeliveryStatus::Sent;
            $message->provider_message_id = $result->providerMessageId;
            $message->sent_at = now();
            $message->save();
            if ($ai) {
                $this->recordAiSent($message, $conversation);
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
            return ConversationMessage::query()->where('conversation_id', $conversation->id)->where('id', '>', $message->id)->whereNotNull('sender_user_id')->whereIn('kind', MessageKind::sentValues())->exists();
        }

        return ! $gate->mayAnswer($conversation) || $queue->superseded($conversation, $for);
    }

    /** Should this queued free answer no longer go? Staff stepped in, or the customer wrote again. */
    private function autoWithdrawn(ConversationMessage $message, Conversation $conversation, FreeReplyGate $gate, QueueAiReply $queue): bool
    {
        $for = $message->meta['auto_for'] ?? null;

        return ! $gate->stillAllowed($conversation) || $queue->superseded($conversation, is_int($for) ? $for : 0);
    }

    private function recordAiSent(ConversationMessage $message, Conversation $conversation): void
    {
        $conversation->last_message_at = now();
        $conversation->last_message_preview = MessagePreview::of($message->body);
        $conversation->last_message_direction = MessageDirection::Out->value;
        if (($message->meta['holding'] ?? false) !== true) {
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
    }
}
