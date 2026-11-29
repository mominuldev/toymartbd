<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Ai\Enums\AiProvider;
use App\Domain\Ai\Exceptions\AiException;
use App\Domain\Ai\Services\AiSettings;
use App\Domain\Inbox\Actions\AnswerWithSavedReply;
use App\Domain\Inbox\Actions\HandOverConversation;
use App\Domain\Inbox\Actions\QueueAiReply;
use App\Domain\Inbox\Enums\HandoverReason;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Services\AutoReplyGate;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Domain\Inbox\Services\TypingIndicator;
use App\Domain\Inbox\Support\TypingDelay;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;

/**
 * The AI auto-reply for one customer message (docs/_design/09-inbox-ai-auto-reply.md). Queued
 * `debounce_seconds` after the message, so a burst ("hi" · "price?" · "delivery to Sylhet?") gets
 * ONE answer: a job whose message is no longer the newest simply stops.
 *
 * First the free answer (F2, {@see AnswerWithSavedReply}): a saved reply that answers the burst by
 * itself — no AI call, no tokens, and it works with the AI switched off. Only when none does:
 *
 * Then, outside any transaction (rule 4):
 *  1. the gate ({@see AutoReplyGate}): on for the channel, the thread's AI on, not paused or handed
 *     over, reply state `open`, a provider connected; otherwise nothing happens and the thread
 *     stays in Needs human;
 *  2. "seen · typing…" to the customer;
 *  3. a photo, voice note or other attachment → handover (stage 1 reads text only);
 *  4. the loop guard: past 20 AI replies an hour → handover;
 *  5. the reply ({@see AutoReplyWriter}); then typing again, and the reply is queued to go after a
 *     typing time that grows with its length — never instantly ({@see QueueAiReply});
 *  6. on handover, one short holding line in the customer's language ("a team member will reply";
 *     outside office hours it says when), also after a typing pause.
 *
 * One try: a retry could answer a message twice; QueueAiReply is idempotent besides.
 */
final class AutoReplyToConversation implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 120;

    private AutoReplySettings $settings;

    public function __construct(public readonly int $conversationId, public readonly int $messageId)
    {
        $queue = config('inbox.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
    }

    public function handle(AutoReplySettings $settings, AutoReplyGate $gate, AutoReplyWriter $writer, QueueAiReply $queue, HandOverConversation $handOver, TypingIndicator $typing, AiSettings $aiSettings, AnswerWithSavedReply $free): void
    {
        $this->settings = $settings;
        $conversation = Conversation::query()->find($this->conversationId);
        $inbound = ConversationMessage::query()->find($this->messageId);
        if ($conversation === null || $inbound === null || $inbound->direction !== MessageDirection::In) {
            return;
        }
        if ($queue->superseded($conversation, $inbound->id)) {
            return;
        }
        if ($free->handle($conversation, $inbound)) {
            return; // A saved reply answered, for free.
        }
        if (! $gate->mayAnswer($conversation) || ! self::providerConnected($aiSettings)) {
            return;
        }

        $typing->show($conversation, $inbound->provider_message_id);

        if ($inbound->body === null || trim($inbound->body) === '') {
            $this->handOver($conversation, $inbound, HandoverReason::Attachment, $conversation->locale(), $handOver, $queue, $typing);

            return;
        }
        if ($gate->overHourlyLimit($conversation)) {
            $this->handOver($conversation, $inbound, HandoverReason::LoopGuard, null, $handOver, $queue, $typing);

            return;
        }

        try {
            $decision = $writer->write($conversation);
        } catch (AiException $e) {
            if (in_array($e->reason, [AiException::NOT_CONFIGURED, AiException::CAP_REACHED], true)) {
                return; // Not an answer we failed to give: the AI is simply unavailable. Staff see Needs human.
            }
            $this->handOver($conversation, $inbound, HandoverReason::ProviderError, $conversation->locale(), $handOver, $queue, $typing);

            return;
        }

        // The customer may have written again while the model was thinking: the newer job answers.
        $conversation->refresh();
        if ($queue->superseded($conversation, $inbound->id) || ! $gate->mayAnswer($conversation)) {
            return;
        }

        if ($decision->handover !== null) {
            $this->handOver($conversation, $inbound, $decision->handover, $decision->language, $handOver, $queue, $typing);

            return;
        }

        $reply = (string) $decision->reply;
        $typing->show($conversation, $inbound->provider_message_id);
        $queue->handle($conversation, $inbound->id, $reply, [
            'model' => $decision->model,
            'confidence' => $decision->confidence,
            'language' => $decision->language,
        ], TypingDelay::within(self::typingSeconds($reply), $inbound->created_at ?? now()));
    }

    /** Hand over, then (except for the loop guard) one holding line after a short typing pause. */
    private function handOver(Conversation $conversation, ConversationMessage $inbound, HandoverReason $reason, ?string $language, HandOverConversation $handOver, QueueAiReply $queue, TypingIndicator $typing): void
    {
        if (! $handOver->handle($conversation, $reason) || $language === null) {
            return;
        }

        $locale = $language === 'en' ? 'en' : 'bn';
        $opens = $this->settings->nextOpening();
        $text = $opens === null
            ? __('ai_inbox.holding', [], $locale)
            : __('ai_inbox.holding_after_hours', ['time' => self::when($opens, $locale)], $locale);
        $text = is_string($text) ? $text : '';
        $typing->show($conversation, $inbound->provider_message_id);
        $queue->handle($conversation, $inbound->id, $text, ['language' => $language, 'reason' => $reason->value], TypingDelay::within(self::typingSeconds($text), $inbound->created_at ?? now()), holding: true);
    }

    /** "10:00 am" today, or "tomorrow 10:00 am" — Western digits in both languages (rule 36). */
    private static function when(CarbonImmutable $at, string $locale): string
    {
        $today = CarbonImmutable::now(DhakaDate::zone())->isSameDay($at);
        $time = $at->format('g:i a');
        $out = $today ? __('ai_inbox.today_at', ['time' => $time], $locale) : __('ai_inbox.tomorrow_at', ['time' => $time], $locale);

        return is_string($out) ? $out : $time;
    }

    /** A human-looking typing time: grows with the reply, within the configured bounds, a little jitter. */
    public static function typingSeconds(string $text): int
    {
        return TypingDelay::seconds($text);
    }

    public static function debounceSeconds(): int
    {
        return max(0, self::int('inbox.auto_reply.debounce_seconds', 8));
    }

    private static function providerConnected(AiSettings $settings): bool
    {
        foreach (AiProvider::cases() as $provider) {
            if ($settings->connected($provider)) {
                return true;
            }
        }

        return false;
    }

    private static function int(string $key, int $default): int
    {
        $value = config($key, $default);

        return is_int($value) ? $value : $default;
    }
}
