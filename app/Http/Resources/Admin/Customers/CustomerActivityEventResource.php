<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Customers;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One line of a customer's activity timeline (Figma B · 55 Activity 704:60410), built by
 * {@see \App\Domain\Reporting\Queries\Customers\CustomerActivityFeed}. A summary only: a
 * conversation carries its latest message preview, never the thread; a note at most 160
 * characters. Fields that do not apply to the event's `type` are null. `amount` is the
 * server's decimal string (rule 1): the order's grand total, or the paid refund's amount.
 *
 * @property array<string, mixed> $resource
 */
#[SchemaName('CustomerActivityEvent')]
final class CustomerActivityEventResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $e = $this->resource;

        return [
            /** @var string Stable per event: `{type}:{row id}`. */
            'key' => $e['key'],
            /** @var 'order_placed'|'order_delivered'|'order_cancelled'|'return'|'refund'|'note'|'conversation' */
            'type' => $e['type'],
            /** @var 'orders'|'messages'|'returns'|'notes' The `filter[type]` it answers to. */
            'group' => $e['group'],
            /** @var string */
            'occurred_at' => $e['occurred_at'],
            /** @var array{id: int, number: string}|null */
            'order' => $e['order'],
            /** @var string|null */
            'amount' => $e['amount'],
            /** @var int|null Order lines, on `order_placed`. */
            'items_count' => $e['items_count'],
            /** @var string|null The order's source (web, phone, facebook, whatsapp, admin, pos), on `order_placed`. */
            'source' => $e['source'],
            /** @var string|null The order's payment method, or the refund's. */
            'payment_method' => $e['payment_method'],
            /** @var string|null The return's status, or the conversation's (open|resolved). */
            'status' => $e['status'],
            /** @var string|null The return reason, or the cancellation reason. */
            'reason' => $e['reason'],
            /** @var string|null The RMA number (a return, or the return a refund paid). */
            'reference' => $e['reference'],
            /** @var string|null A note's text, or a conversation's latest message preview. */
            'body' => $e['body'],
            /** @var bool|null */
            'pinned' => $e['pinned'],
            /** @var int|null */
            'conversation_id' => $e['conversation_id'],
            /** @var 'whatsapp'|'messenger'|'live_chat'|'web_form'|'instagram'|null */
            'channel' => $e['channel'],
            /** @var 'in'|'out'|null Who sent the conversation's latest message. */
            'direction' => $e['direction'],
            /** @var string|null The staff member who wrote the note or paid the refund. */
            'actor' => $e['actor'],
        ];
    }
}
