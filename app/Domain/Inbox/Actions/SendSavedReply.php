<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Inbox\Exceptions\QuickReplyNotAllowed;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\SavedReply;
use App\Domain\Inbox\Services\SavedReplyRenderer;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Sends a saved reply picked with `/` in the composer (Figma B · 49). The composer holds the
 * reply's text, filled in by the server and perhaps edited by staff; that text goes as one
 * ordinary reply through {@see SendReply} (window rule, AI pause, queue), then each product card
 * through {@see SendQuickReply} — the same messages a staff member could send by hand.
 *
 * Refused before anything is sent: a text still holding an unfilled blank (`{order_number}` in a
 * chat with no linked order) — staff finish it or remove it — or a product no longer on the online
 * store, so a customer never gets half a reply. No outer transaction: each send commits and queues
 * its own job after commit (rule 4).
 */
final readonly class SendSavedReply
{
    public function __construct(private SavedReplyRenderer $renderer, private SendReply $reply, private SendQuickReply $quick) {}

    /** @return list<ConversationMessage> */
    public function handle(Conversation $conversation, SavedReply $savedReply, User $by, ?string $text): array
    {
        if ($savedReply->archived_at !== null) {
            throw QuickReplyNotAllowed::make(__('inbox.saved_replies.archived'));
        }
        $rendered = $this->renderer->render($savedReply->loadMissing('messages'), $conversation);
        $text = trim($text ?? $rendered->text);

        $unfilled = ReplyBlank::unfilledIn($text);
        if ($unfilled !== []) {
            throw ValidationException::withMessages(['text' => __('inbox.saved_replies.unfilled', ['blanks' => '{'.implode('}, {', $unfilled).'}'])]);
        }
        foreach ($rendered->products as $product) {
            if (! $product['available']) {
                throw QuickReplyNotAllowed::make(__('inbox.errors.product_not_shareable'));
            }
        }
        if ($text === '' && $rendered->products === []) {
            throw ValidationException::withMessages(['text' => __('inbox.saved_replies.empty')]);
        }

        $sent = [];
        if ($text !== '') {
            $sent[] = $this->reply->handle($conversation, $by, $text);
        }
        foreach ($rendered->products as $product) {
            $sent[] = $this->quick->handle($conversation, $by, 'product_card', $product['product_id']);
        }

        SavedReply::query()->whereKey($savedReply->id)->increment('use_count', 1, ['last_used_at' => now()]);

        return $sent;
    }
}
