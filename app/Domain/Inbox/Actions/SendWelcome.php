<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\ChatAttachments;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Domain\Inbox\Services\TypingIndicator;
use App\Domain\Inbox\Services\WelcomeSettings;
use App\Domain\Inbox\Support\ChatMedia;
use App\Domain\Inbox\Support\ProductCard;
use App\Domain\Inbox\Support\TypingDelay;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * The welcome message (docs/_design/10-inbox-free-replies.md, F3): a shared saved reply that goes by
 * itself, free (no AI), when a customer writes on WhatsApp or Messenger for the first time — or comes
 * back after a quiet gap. It goes at once (after a short typing pause), so it lands before the
 * debounced answer ({@see AnswerWithSavedReply}, the AI). It is NOT an answer: Needs human stays as
 * it is, it does not count towards the hourly automatic-reply limit, and the free answer's burst
 * looks past it.
 *
 * It is sent only when ALL of these hold:
 *  - the welcome is on, a new-customer reply is chosen and the channel is switched on (WhatsApp,
 *    Messenger; never live chat, which has its own greeting);
 *  - {@see FreeReplyGate::stillAllowed()}: reply state `open`, automatic replies not off, not handed
 *    over, not paused after a staff reply;
 *  - no staff member is assigned to the chat, and it is not marked "Not a customer" (F5);
 *  - nothing came after the message: no newer customer message and nothing by staff (a reply, a
 *    note, a hand-back line) — a hand-back re-raising an old message is not a first contact;
 *  - "new": it is the conversation's first customer message ever; or "returning": the last message
 *    either way before it is older than `quiet_hours`, and the linked customer has no order still
 *    on its way (pending … shipped — they are mid-order, not new);
 *  - the reply (`returning_reply_id`, else `new_reply_id`) is shared, not archived and renders ready:
 *    every blank filled, every product still on the store;
 *  - no welcome was written for this message yet (idempotent on `meta.welcome_for`, under the
 *    conversation's row lock);
 *  - no automatic answer (free saved reply or AI) was written after this message yet — a welcome
 *    never arrives after the answer. Its listener is registered first, so normally it is written first.
 *
 * Messages are written `queued` with `meta.author = welcome`, then sent after commit (rule 4).
 */
final readonly class SendWelcome
{
    /** The order statuses before delivery: the customer is mid-order, so no "welcome back". */
    public const array ON_ITS_WAY = [
        OrderStatus::Pending,
        OrderStatus::OnHold,
        OrderStatus::Confirmed,
        OrderStatus::Processing,
        OrderStatus::ReadyToShip,
        OrderStatus::Shipped,
    ];

    public function __construct(
        private WelcomeSettings $settings,
        private SavedReplyRenderer $renderer,
        private FreeReplyGate $gate,
        private TypingIndicator $typing,
    ) {}

    /** True when a welcome was queued (or already had been for this message). */
    public function handle(Conversation $conversation, ConversationMessage $inbound): bool
    {
        if ($inbound->direction !== MessageDirection::In
            || $inbound->conversation_id !== $conversation->id
            || ! $this->settings->enabledFor($conversation->channel)
            || ! $this->mayWelcome($conversation, $inbound)) {
            return false;
        }

        $returning = $this->previousInbound($conversation, $inbound);
        if ($returning && ! $this->comesBack($conversation, $inbound)) {
            return false;
        }

        $values = $this->settings->all();
        $reply = WelcomeSettings::usable($returning ? ($values['returning_reply_id'] ?? $values['new_reply_id']) : $values['new_reply_id']);
        if ($reply === null) {
            return false;
        }
        $rendered = $this->renderer->render($reply, $conversation);
        if (! $rendered->ready()) {
            return false;
        }

        $created = DB::transaction(function () use ($conversation, $inbound, $reply, $rendered, $returning): ?array {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($this->alreadyWelcomed($locked, $inbound->id)) {
                return [];
            }
            if (! $this->mayWelcome($locked, $inbound)) {
                return null;
            }
            if ($this->answeredAlready($locked, $inbound->id)) {
                return null; // A welcome after the answer would read backwards: skip it.
            }

            $locale = $locked->customer?->preferred_language === 'en' ? 'en' : 'bn';
            $meta = [
                'author' => 'welcome',
                'welcome_for' => $inbound->id,
                'saved_reply_id' => $reply->id,
                'shortcut' => $reply->shortcut,
                'returning' => $returning,
            ];
            $out = [];
            if (trim($rendered->text) !== '') {
                $out[] = $this->write($locked, $rendered->text, $meta);
            }
            foreach ($rendered->attachments as $a) {
                $out[] = $this->write($locked, ChatMedia::fallbackBody($a['type'], (string) $a['url'], $locale), $meta + ['attachment' => ChatAttachments::meta($a)]);
            }
            foreach ($rendered->products as $p) {
                $product = Product::query()->find($p['product_id']);
                if ($product instanceof Product) {
                    $out[] = $this->write($locked, ProductCard::text($product, $locale), $meta + ['card' => ['type' => 'product', 'product_id' => $product->id]]);
                }
            }

            return $out;
        });

        if ($created === null) {
            return false;
        }
        if ($created === []) {
            return true; // A retried job: this message was welcomed already.
        }

        $this->typing->show($conversation, $inbound->provider_message_id);
        $delay = 0;
        foreach ($created as $message) {
            $delay += TypingDelay::within(TypingDelay::seconds((string) $message->body), $inbound->created_at ?? now(), $delay);
            SendInboxMessage::dispatch($message->id)->delay(now()->addSeconds($delay));
        }
        SavedReply::query()->whereKey($reply->id)->increment('use_count', 1, ['last_used_at' => now()]);

        return true;
    }

    /** The chat's automation state allows it, nobody owns it, it is a customer's, and nothing came after the message. */
    private function mayWelcome(Conversation $conversation, ConversationMessage $inbound): bool
    {
        if ($conversation->assigned_to !== null || $conversation->isNotCustomer() || ! $this->gate->stillAllowed($conversation)) {
            return false;
        }

        return ! ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', $inbound->id)
            ->where(static fn ($q) => $q
                ->whereNotNull('sender_user_id')
                ->orWhere(static fn ($q) => $q->where('direction', MessageDirection::In->value)->whereIn('kind', MessageKind::sentValues())))
            ->exists();
    }

    /** Has the customer written before this message? (False → a first contact.) */
    private function previousInbound(Conversation $conversation, ConversationMessage $inbound): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->where('id', '<', $inbound->id)
            ->exists();
    }

    /** A returning customer: quiet both ways for `quiet_hours`, and no order still on its way. */
    private function comesBack(Conversation $conversation, ConversationMessage $inbound): bool
    {
        $last = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->whereIn('kind', MessageKind::sentValues())
            ->where('id', '<', $inbound->id)
            ->orderByDesc('id')
            ->first(['id', 'created_at']);
        $at = $inbound->created_at ?? now();
        if ($last?->created_at === null || $last->created_at->greaterThan($at->copy()->subHours($this->settings->all()['quiet_hours']))) {
            return false;
        }

        return $conversation->customer_id === null || ! Order::query()
            ->where('customer_id', $conversation->customer_id)
            ->whereIn('status', array_map(static fn (OrderStatus $s): string => $s->value, self::ON_ITS_WAY))
            ->exists();
    }

    /** A free saved-reply answer or an AI reply already written after this customer message. */
    private function answeredAlready(Conversation $conversation, int $inboundId): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('id', '>', $inboundId)
            ->where('direction', 'out')
            ->whereIn('meta->author', ['auto', 'ai'])
            ->exists();
    }

    private function alreadyWelcomed(Conversation $conversation, int $inboundId): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('meta->author', 'welcome')
            ->where('meta->welcome_for', $inboundId)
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
