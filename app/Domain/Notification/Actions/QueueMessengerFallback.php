<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Jobs\SendNotification;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Services\NotificationPreferences;
use App\Domain\Ordering\Models\Order;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * A Messenger utility send failed (Meta refused it, the chat was unlinked, the template stopped
 * being approved): queue the same order update on the phone, once — WhatsApp when it is on and
 * offered for this template, else SMS, by the customer's preferences, exactly as
 * {@see QueueOrderNotification} would have chosen without Messenger. A failed WhatsApp fallback
 * then falls back to SMS through {@see QueueSmsFallback} as usual.
 */
final readonly class QueueMessengerFallback
{
    public function __construct(private NotificationPreferences $preferences) {}

    public function handle(NotificationLog $failed): ?NotificationLog
    {
        if ($failed->channel !== NotificationChannel::Messenger || $failed->notifiable_type !== NotificationLog::NOTIFIABLE_ORDER) {
            return null;
        }

        $order = Order::query()->find($failed->notifiable_id);
        $phone = $order === null ? null : PhoneNumber::tryParse($order->shipping_phone);
        if ($order === null || $phone === null) {
            return null;
        }

        $channels = array_values(array_filter(
            QueueOrderNotification::messagingChannels(),
            static fn (NotificationChannel $c): bool => QueueOrderNotification::offered($failed->template, $c),
        ));
        if ($channels === []) {
            return null;
        }

        $chosen = null;
        foreach ($channels as $channel) {
            if ($this->preferences->allows($order->customer_id, $channel, $failed->category)) {
                $chosen = $channel;
                break;
            }
        }

        $fallback = DB::transaction(function () use ($failed, $channels, $chosen, $phone): ?NotificationLog {
            if (NotificationLog::query()->where('fallback_of_id', $failed->id)->lockForUpdate()->exists()) {
                return null;
            }

            return NotificationLog::query()->create([
                'channel' => $chosen ?? $channels[0],
                'template' => $failed->template,
                'category' => $failed->category,
                'locale' => $failed->locale,
                'recipient' => $phone->masked(),
                'recipient_hash' => NotificationLog::hashRecipient($phone->e164()),
                'notifiable_type' => $failed->notifiable_type,
                'notifiable_id' => $failed->notifiable_id,
                'payload' => $failed->payload,
                'status' => $chosen === null ? NotificationStatus::Skipped : NotificationStatus::Queued,
                'error' => $chosen === null ? 'opted_out' : null,
                'fallback_of_id' => $failed->id,
                'queued_at' => now(),
            ]);
        });

        if ($fallback?->status === NotificationStatus::Queued) {
            SendNotification::dispatch($fallback->id);
        }

        return $fallback;
    }
}
