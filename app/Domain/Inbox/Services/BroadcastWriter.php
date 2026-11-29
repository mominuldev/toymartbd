<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Services;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\DTOs\RenderedSavedReply;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Support\ChatMedia;
use App\Domain\Inbox\Support\ProductCard;
use App\Domain\Inbox\Support\TypingDelay;

/**
 * Writes one broadcast's messages into a chat (F9) — called by the Actions inside their transaction, under
 * the conversation's row lock — and queues them after commit. Like every automatic message: `direction out`,
 * `kind text`, `delivery_status queued`, no sender; `meta = {author: broadcast, broadcast_id, broadcast_name,
 * saved_reply_id, shortcut, test, messaging_type: UPDATE}` and a product card also carries `card`. The text is the saved reply filled
 * in for this chat by {@see SavedReplyRenderer} (rule 1), followed by the opt-out line ({@see self::textWithOptOut()}):
 * a STOP reply opts the chat out of later broadcasts.
 *
 * No typing indicator is shown: a broadcast is not an answer, and one indicator call per recipient would
 * double the provider calls. The messages of one chat still go one after another, spaced by the shared
 * {@see TypingDelay}, so the text arrives before its product cards.
 */
final class BroadcastWriter
{
    /** @return list<ConversationMessage> */
    public function write(Conversation $conversation, InboxBroadcast $broadcast, SavedReply $reply, RenderedSavedReply $rendered, bool $test): array
    {
        $meta = [
            'author' => 'broadcast',
            'broadcast_id' => $broadcast->id,
            'broadcast_name' => $broadcast->name,
            'saved_reply_id' => $reply->id,
            'shortcut' => $reply->shortcut,
            'test' => $test,
            // Proactive in-window message: Messenger / Instagram `messaging_type: UPDATE`, never a tag
            // (docs/_research/meta-messaging-policy-2026.md, "Implications" 1). SendInboxMessage reads it.
            'messaging_type' => 'UPDATE',
        ];
        $out = [];
        $text = self::textWithOptOut($rendered->text, $conversation->locale());
        $out[] = $this->message($conversation, $text, $meta);
        foreach ($rendered->attachments as $a) {
            $out[] = $this->message($conversation, ChatMedia::fallbackBody($a['type'], (string) $a['url'], $conversation->locale()), $meta + ['attachment' => ChatAttachments::meta($a)]);
        }
        foreach ($rendered->products as $p) {
            $product = Product::query()->find($p['product_id']);
            if ($product instanceof Product) {
                $out[] = $this->message($conversation, ProductCard::text($product, $conversation->locale()), $meta + ['card' => ['type' => 'product', 'product_id' => $product->id]]);
            }
        }

        return $out;
    }

    /**
     * The reply's text with the opt-out line ("Reply STOP to stop these" / "বন্ধ করতে STOP লিখুন") after a blank
     * line, in the customer's language. A reply of only product cards gets the line on its own, first.
     */
    public static function textWithOptOut(string $text, string $locale): string
    {
        $line = __('inbox_broadcasts.opt_out', [], $locale);
        $line = is_string($line) ? $line : 'Reply STOP to stop these';

        return trim($text) === '' ? $line : rtrim($text)."\n\n".$line;
    }

    /**
     * Queue the written messages, in order, `$offset` seconds from now (the chunk's place in the rate limit).
     *
     * @param  list<ConversationMessage>  $messages
     */
    public static function dispatch(array $messages, int $offset = 0): void
    {
        $delay = $offset;
        foreach ($messages as $i => $message) {
            if ($i > 0) {
                $delay += TypingDelay::seconds((string) $message->body);
            }
            SendInboxMessage::dispatch($message->id)->delay(now()->addSeconds($delay));
        }
    }

    /** @param  array<string, mixed>  $meta */
    private function message(Conversation $conversation, string $body, array $meta): ConversationMessage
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
