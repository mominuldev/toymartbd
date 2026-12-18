<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Enums\InboxChannel;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Enums\MessageKind;
use App\Domain\Inbox\Enums\SystemEvent;
use App\Domain\Inbox\Exceptions\CustomerLinkNotAllowed;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Links a Messenger or Instagram chat to a customer, or unlinks it (docs/api/inbox.md, "Link a
 * customer"). Those channels carry no phone number, so nothing links them on its own — unlike
 * WhatsApp, whose number finds the customer. The link is what lets order updates reach the
 * customer as Messenger utility messages (QueueOrderNotification → InboxMessengerUtilityAccount),
 * and shows their orders and risk beside the chat.
 *
 * Staff link from the chat (by phone) or the admin does it after "Create order from chat".
 * Idempotent: linking the same customer again writes nothing. A timeline line records who.
 */
final readonly class LinkConversationCustomer
{
    /** Channels whose customer only staff can set. */
    public const array CHANNELS = [InboxChannel::Messenger, InboxChannel::Instagram];

    public function handle(Conversation $conversation, ?Customer $customer, User $by): Conversation
    {
        if (! in_array($conversation->channel, self::CHANNELS, true)) {
            throw new CustomerLinkNotAllowed;
        }

        return DB::transaction(function () use ($conversation, $customer, $by): Conversation {
            /** @var Conversation $locked */
            $locked = Conversation::query()->lockForUpdate()->findOrFail($conversation->id);
            if ($locked->customer_id === $customer?->id) {
                return $locked;
            }

            $locked->customer_id = $customer?->id;
            $locked->save();

            ConversationMessage::query()->create([
                'conversation_id' => $locked->id,
                'channel' => $locked->channel,
                'direction' => MessageDirection::Out,
                'kind' => MessageKind::System,
                'system_event' => $customer === null ? SystemEvent::CustomerUnlinked : SystemEvent::CustomerLinked,
                'sender_user_id' => $by->id,
                'meta' => ['by' => $by->name],
            ]);

            return $locked;
        });
    }
}
