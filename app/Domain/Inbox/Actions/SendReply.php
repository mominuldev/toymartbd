<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\AiState;
use App\Domain\Inbox\Enums\DeliveryStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Exceptions\OutsideServiceWindow;
use App\Domain\Inbox\Jobs\SendInboxMessage;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Services\AutoReplyGate;
use App\Domain\Inbox\Services\AutoReplySettings;
use App\Domain\Inbox\Services\ReplyWindow;
use App\Domain\Inbox\Support\MessagePreview;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A staff reply. Records the message as `queued` inside the transaction, then — after
 * commit — queues {@see SendInboxMessage}, which makes the provider call (rule 4: never an
 * HTTP call inside a transaction).
 *
 * A free-form reply needs the conversation's reply state to allow one ({@see ReplyWindow}):
 * `open` (live chat; Meta channels within 24 hours) or `human_agent` (Messenger, 24 h – 7 days,
 * switch on — recorded in `meta.tag`, sent with Meta's HUMAN_AGENT tag). Otherwise this refuses
 * with 409 and queues nothing. The state is checked again under the row lock and once more in
 * the job.
 *
 * A staff reply pauses the AI auto-reply in this thread for `resume_hours` (Integrations › AI ›
 * Auto-reply): with a system line when the AI was answering, silently extended when it was already
 * paused. A handed-over or switched-off thread is left as it is.
 */
final readonly class SendReply
{
    public function __construct(private ReplyWindow $window, private AutoReplyGate $gate, private AutoReplySettings $autoReply) {}

    /**
     * @param  array<string, mixed>  $meta  extra `meta` written with the message — `attachment` for a photo, video or voice
     *                                      note from a saved reply (F1b), so the send job sees it from the start
     */
    public function handle(Conversation $conversation, User $by, string $body, array $meta = []): ConversationMessage
    {
        $state = $this->window->for($conversation)->state;
        if (! $state->allowsFreeForm()) {
            throw OutsideServiceWindow::make($state);
        }

        $message = DB::transaction(function () use ($conversation, $by, $body, $meta): ConversationMessage {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            $state = $this->window->for($locked)->state;
            if (! $state->allowsFreeForm()) {
                throw OutsideServiceWindow::make($state);
            }
            $tag = $state->messengerTag();
            $meta = $tag === null ? $meta : [...$meta, 'tag' => $tag];

            $message = ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::Text,
                'body' => $body,
                'meta' => $meta === [] ? null : $meta,
                'sender_user_id' => $by->id,
                'delivery_status' => DeliveryStatus::Queued,
            ]);

            $locked->last_message_at = now();
            $locked->last_message_preview = MessagePreview::of($body);
            $locked->last_message_direction = MessageDirection::Out->value;
            $locked->needs_human = false;
            $locked->unread_count = 0;
            $this->pauseAi($locked, $by);
            $locked->save();

            return $message;
        });

        SendInboxMessage::dispatch($message->id);

        return $message;
    }

    /** Pause the AI for `resume_hours` — a person is talking to the customer now. */
    private function pauseAi(Conversation $locked, User $by): void
    {
        $state = $this->gate->state($locked);
        if ($state !== AiState::Active && $state !== AiState::Paused) {
            return;
        }

        $locked->ai_paused_until = now()->addHours($this->autoReply->resumeHours());
        if ($state === AiState::Active) {
            ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::System,
                'system_event' => SystemEvent::AiPaused,
                'sender_user_id' => $by->id,
                'meta' => ['by' => $by->name, 'until' => $locked->ai_paused_until->toIso8601String()],
            ]);
        }
    }
}
