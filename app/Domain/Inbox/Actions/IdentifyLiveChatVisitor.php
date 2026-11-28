<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Inbox\Models\Conversation;
use App\Domain\Inbox\Models\LiveChatSession;
use Illuminate\Support\Facades\DB;

/**
 * The visitor says who they are (owner decision 2026-11-28: optional — `ask_identity` is `off` or
 * `optional`). The phone is a valid Bangladeshi mobile, already E.164 (rule 30; the FormRequest
 * checks it). A value left out keeps what was given before.
 *
 * The phone is matched to a customer, but NOTHING verifies the visitor owns it, so the match is
 * shown to staff as "Matches a customer · not verified" and is never proof for an order lookup:
 * tracking in chat still needs the order number plus phone digits (rule 22). When the conversation
 * already exists its contact is updated too, so the Inbox shows the name and masked phone.
 */
final readonly class IdentifyLiveChatVisitor
{
    public function handle(LiveChatSession $session, ?string $name, ?string $phoneE164): LiveChatSession
    {
        return DB::transaction(function () use ($session, $name, $phoneE164): LiveChatSession {
            /** @var LiveChatSession $locked */
            $locked = LiveChatSession::query()->lockForUpdate()->findOrFail($session->id);

            if ($name !== null && trim($name) !== '') {
                $locked->visitor_name = mb_substr(trim($name), 0, 80);
            }
            if ($phoneE164 !== null) {
                $locked->visitor_phone = $phoneE164;
                $locked->customer_id = Customer::findByPhone($phoneE164)?->id;
            }
            $locked->save();

            if ($locked->conversation_id !== null) {
                $conversation = Conversation::query()->lockForUpdate()->find($locked->conversation_id);
                if ($conversation instanceof Conversation) {
                    $conversation->contact_name = $locked->visitor_name ?? $conversation->contact_name;
                    if ($phoneE164 !== null) {
                        $conversation->contact_phone = $phoneE164;
                        $conversation->customer_id = $locked->customer_id;
                    }
                    $conversation->save();
                }
            }

            return $locked;
        });
    }
}
