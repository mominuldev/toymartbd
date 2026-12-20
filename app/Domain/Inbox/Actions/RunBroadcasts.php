<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\Enums\BroadcastRecipientStatus;
use App\Domain\Inbox\Enums\BroadcastStatus;
use App\Domain\Inbox\Enums\MessageDirection;
use App\Domain\Inbox\Exceptions\BroadcastNotAllowed;
use App\Domain\Inbox\Models\ConversationMessage;
use App\Domain\Inbox\Models\InboxBroadcast;
use App\Domain\Inbox\Models\InboxBroadcastRecipient;
use App\Domain\Ordering\Models\Order;
use App\Support\Logging\ExceptionContext;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * One pass of the broadcast runner (F9; `toymart:inbox:broadcasts`, every minute, without overlapping). No
 * transaction of its own — each step is its own Action or a single conditional UPDATE:
 *
 *  1. every scheduled broadcast whose time came is started ({@see StartBroadcast});
 *  2. a sending broadcast with nobody left waiting is marked sent ({@see FinishBroadcast}) — a safety net for
 *     a chunk that died after writing;
 *  3. the stats are stamped on the recipient rows: `replied_at` = the customer's first message within
 *     {@see self::REPLIED_HOURS} hours after it was sent; `ordered_at` = the linked customer's first order
 *     within {@see self::ORDERED_DAYS} days. Only chats linked to a customer can show an order.
 */
final readonly class RunBroadcasts
{
    public const int REPLIED_HOURS = 24;

    public const int ORDERED_DAYS = 7;

    public function __construct(private StartBroadcast $start, private FinishBroadcast $finish) {}

    /** @return array{started: int, finished: int, stamped: int} */
    public function handle(): array
    {
        $started = 0;
        InboxBroadcast::query()
            ->where('status', BroadcastStatus::Scheduled->value)
            ->where('scheduled_at', '<=', now())
            ->orderBy('scheduled_at')
            ->get()
            ->each(function (InboxBroadcast $broadcast) use (&$started): void {
                try {
                    $this->start->handle($broadcast, true);
                    $started++;
                } catch (BroadcastNotAllowed $e) {
                    Log::warning('inbox.broadcast.not_started', ['broadcast_id' => $broadcast->id, 'reason' => ExceptionContext::message($e)]);
                }
            });

        $finished = 0;
        InboxBroadcast::query()->where('status', BroadcastStatus::Sending->value)->pluck('id')
            ->each(function (mixed $id) use (&$finished): void {
                if ($this->finish->handle((int) $id)) {
                    $finished++;
                }
            });

        return ['started' => $started, 'finished' => $finished, 'stamped' => $this->stampReplies() + $this->stampOrders()];
    }

    private function stampReplies(): int
    {
        $stamped = 0;
        InboxBroadcastRecipient::query()
            ->where('status', BroadcastRecipientStatus::Sent->value)
            ->whereNull('replied_at')
            ->where('sent_at', '>=', now()->subHours(self::REPLIED_HOURS + 1))
            ->limit(1000)
            ->get()
            ->each(function (InboxBroadcastRecipient $row) use (&$stamped): void {
                $sentAt = $row->sent_at;
                if (! $sentAt instanceof Carbon) {
                    return;
                }
                $at = ConversationMessage::query()
                    ->where('conversation_id', $row->conversation_id)
                    ->where('direction', MessageDirection::In->value)
                    ->where('created_at', '>=', $sentAt)
                    ->where('created_at', '<=', $sentAt->copy()->addHours(self::REPLIED_HOURS))
                    ->min('created_at');
                if ($at !== null) {
                    $row->forceFill(['replied_at' => Carbon::parse(is_string($at) ? $at : (string) $at)])->save();
                    $stamped++;
                }
            });

        return $stamped;
    }

    private function stampOrders(): int
    {
        $stamped = 0;
        InboxBroadcastRecipient::query()
            ->with('conversation')
            ->where('status', BroadcastRecipientStatus::Sent->value)
            ->whereNull('ordered_at')
            ->where('sent_at', '>=', now()->subDays(self::ORDERED_DAYS + 1))
            ->whereHas('conversation', static fn ($q) => $q->whereNotNull('customer_id'))
            ->limit(1000)
            ->get()
            ->each(function (InboxBroadcastRecipient $row) use (&$stamped): void {
                $sentAt = $row->sent_at;
                if (! $sentAt instanceof Carbon) {
                    return;
                }
                $at = Order::query()
                    ->where('customer_id', $row->conversation->customer_id)
                    ->where('created_at', '>=', $sentAt)
                    ->where('created_at', '<=', $sentAt->copy()->addDays(self::ORDERED_DAYS))
                    ->min('created_at');
                if ($at !== null) {
                    $row->forceFill(['ordered_at' => Carbon::parse(is_string($at) ? $at : (string) $at)])->save();
                    $stamped++;
                }
            });

        return $stamped;
    }
}
