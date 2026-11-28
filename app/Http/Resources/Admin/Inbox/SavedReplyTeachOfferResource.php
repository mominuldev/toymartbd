<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Inbox;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * After a saved reply was sent (F4): offer to add the customer's latest message to that reply as a
 * line, so it answers by itself next time. Only for a shared reply the viewer may manage.
 *
 * @property array{saved_reply_id: int, shortcut: string, text: string, auto_send: bool} $resource
 */
#[SchemaName('InboxSavedReplyTeachOffer')]
final class SavedReplyTeachOfferResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var int */
            'saved_reply_id' => $this->resource['saved_reply_id'],
            /** @var string */
            'shortcut' => $this->resource['shortcut'],
            /**
             * The customer's message, as the line would be stored.
             *
             * @var string
             */
            'text' => $this->resource['text'],
            /**
             * The reply already answers by itself; false = the line is kept but only sends once "Answer automatically" is on.
             *
             * @var bool
             */
            'auto_send' => $this->resource['auto_send'],
        ];
    }
}
