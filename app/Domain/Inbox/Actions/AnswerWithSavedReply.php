<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\DTOs\RenderedSavedReply;
use App\Domain\Inbox\DTOs\TriggerMatch;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\FreeReplyGate;
use App\Domain\Inbox\Services\SavedReplyMatcher;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Domain\Inbox\Services\TypingIndicator;
use App\Domain\Inbox\Support\ProductCard;
use App\Domain\Inbox\Support\TypingDelay;
use Illuminate\Support\Facades\DB;

/**
 * The free answer (docs/_design/10-inbox-free-replies.md, F2): before the AI is asked, the customer's
 * burst — every message since our last reply — is matched against the saved replies that answer by
 * themselves. No AI, no tokens. Returns true when it answered (or had already answered), and then the
 * AI stays quiet; false hands the burst on to the AI or a person.
 *
 * It answers only when ALL of these hold:
 *  - every message of the burst matched a reply or is filler ("hi", "?") — never half an answer;
 *    an attachment in the burst means no;
 *  - {@see FreeReplyGate}: window `open`, automatic replies not off/handed over/paused in this chat,
 *    under the hourly limit;
 *  - each matched reply is ready: every blank filled, every product still on the store (rule 1:
 *    the server fills them; a reply with a hole is never sent);
 *  - the same reply did not go automatically in this chat in the last {@see self::REPEAT_MINUTES}
 *    minutes (a loop guard; past it the AI or a person answers).
 *
 * The messages are written `queued` with `meta.author = auto` under the conversation's row lock —
 * idempotent on the customer message they answer (`meta.auto_for`) — then sent after a typing pause,
 * like the AI's (no label on the channel). At most {@see self::MAX_REPLIES} replies per burst.
 */
final readonly class AnswerWithSavedReply
{
    public const int REPEAT_MINUTES = 10;

    public const int MAX_REPLIES = 2;

    /** A burst longer than this is a conversation, not a question: no free answer. */
    public const int MAX_BURST = 6;

    public function __construct(
        private SavedReplyMatcher $matcher,
        private SavedReplyRenderer $renderer,
        private FreeReplyGate $gate,
        private QueueAiReply $queue,
        private TypingIndicator $typing,
    ) {}

    public function handle(Conversation $conversation, ConversationMessage $inbound): bool
    {
        if ($inbound->direction !== MessageDirection::In || ! $this->gate->mayAnswer($conversation)) {
            return false;
        }

        $burst = $this->burst($conversation, $inbound);
        if ($burst === null) {
            return false;
        }
        $matches = $this->matcher->matchBurst($burst);
        if ($matches === null) {
            return false;
        }
        $matches = array_slice($matches, 0, self::MAX_REPLIES);

        /** @var list<array{match: TriggerMatch, rendered: RenderedSavedReply}> $answers */
        $answers = [];
        foreach ($matches as $match) {
            if ($this->sentRecently($conversation, $match->reply)) {
                return false;
            }
            $rendered = $this->renderer->render($match->reply, $conversation);
            if (! $rendered->ready()) {
                return false;
            }
            $answers[] = ['match' => $match, 'rendered' => $rendered];
        }

        $created = DB::transaction(function () use ($conversation, $inbound, $answers): ?array {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($this->alreadyAnswered($locked, $inbound->id)) {
                return [];
            }
            if (! $this->gate->mayAnswer($locked) || $this->queue->superseded($locked, $inbound->id)) {
                return null;
            }

            $locale = $locked->customer?->preferred_language === 'en' ? 'en' : 'bn';
            $out = [];
            foreach ($answers as ['match' => $match, 'rendered' => $rendered]) {
                $meta = [
                    'author' => 'auto',
                    'auto_for' => $inbound->id,
                    'saved_reply_id' => $match->reply->id,
                    'shortcut' => $match->reply->shortcut,
                    'match' => $match->kind->value,
                    'trigger' => $match->trigger,
                ];
                if (trim($rendered->text) !== '') {
                    $out[] = $this->write($locked, $rendered->text, $meta);
                }
                foreach ($rendered->products as $p) {
                    $product = Product::query()->find($p['product_id']);
                    if ($product instanceof Product) {
                        $out[] = $this->write($locked, ProductCard::text($product, $locale), $meta + ['card' => ['type' => 'product', 'product_id' => $product->id]]);
                    }
                }
            }

            return $out;
        });

        if ($created === null) {
            return false;
        }
        if ($created === []) {
            return true; // A retried job: this burst was answered already.
        }

        $this->typing->show($conversation, $inbound->provider_message_id);
        $delay = 0;
        foreach ($created as $message) {
            $delay += TypingDelay::seconds((string) $message->body);
            SendInboxMessage::dispatch($message->id)->delay(now()->addSeconds($delay));
        }
        foreach ($answers as ['match' => $match]) {
            SavedReply::query()->whereKey($match->reply->id)->increment('use_count', 1, ['last_used_at' => now()]);
        }

        return true;
    }

    /**
     * The customer's messages since our last sent reply, oldest first — or null when one of them is
     * not text (a photo, a voice note) or the burst is too long to be one question.
     *
     * @return list<string>|null
     */
    private function burst(Conversation $conversation, ConversationMessage $inbound): ?array
    {
        $since = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::Out->value)
            ->whereIn('kind', MessageKind::sentValues())
            ->where('id', '<', $inbound->id)
            ->max('id');

        $messages = ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('direction', MessageDirection::In->value)
            ->where('id', '>', is_numeric($since) ? (int) $since : 0)
            ->where('id', '<=', $inbound->id)
            ->orderBy('id')
            ->limit(self::MAX_BURST + 1)
            ->get(['id', 'kind', 'body']);

        if ($messages->isEmpty() || $messages->count() > self::MAX_BURST) {
            return null;
        }
        $texts = [];
        foreach ($messages as $m) {
            if ($m->kind !== MessageKind::Text || $m->body === null || trim($m->body) === '') {
                return null;
            }
            $texts[] = $m->body;
        }

        return $texts;
    }

    private function sentRecently(Conversation $conversation, SavedReply $reply): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('meta->author', 'auto')
            ->where('meta->saved_reply_id', $reply->id)
            ->where('created_at', '>=', now()->subMinutes(self::REPEAT_MINUTES))
            ->exists();
    }

    private function alreadyAnswered(Conversation $conversation, int $inboundId): bool
    {
        return ConversationMessage::query()
            ->where('conversation_id', $conversation->id)
            ->where('meta->author', 'auto')
            ->where('meta->auto_for', $inboundId)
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
