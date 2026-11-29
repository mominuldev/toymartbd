<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Listeners;

use App\Domain\Inbox\Actions\RecordBroadcastOptOut;
use App\Domain\Inbox\Events\CustomerMessageReceived;

/**
 * A customer wrote: if the message is STOP, they opted out of broadcasts (F9, {@see RecordBroadcastOptOut}).
 * Synchronous — one row read and at most one UPDATE — so the opt-out holds before any later broadcast chunk.
 */
final readonly class RecordBroadcastOptOutOnReply
{
    public function __construct(private RecordBroadcastOptOut $optOut) {}

    public function handle(CustomerMessageReceived $event): void
    {
        $this->optOut->handle($event->conversationId, $event->messageId);
    }
}
