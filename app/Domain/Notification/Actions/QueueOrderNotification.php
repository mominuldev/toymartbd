<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Contracts\MessengerUtilityAccount;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Jobs\SendNotification;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Services\MessagingSettings;
use App\Domain\Notification\Services\MessengerTemplates;
use App\Domain\Notification\Services\NotificationPreferences;
use App\Domain\Notification\Services\OrderMessageData;
use App\Domain\Notification\Support\TemplateCatalog;
use App\Domain\Ordering\Models\Order;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * Decides who gets which message about an order, writes one `notification_logs` row per
 * message and queues the sends after commit (rules 4, 39):
 *
 *  - **Messaging**: Messenger utility first when it is switched on, this update has an
 *    approved Page template, and the customer has a linked Messenger chat (owner decision
 *    2026-12-18); then WhatsApp utility; SMS only when WhatsApp is disabled, not offered for
 *    this template, or the customer turned WhatsApp off. A failed Messenger send falls back
 *    to WhatsApp/SMS, a failed WhatsApp send to SMS, both in the job. If the customer has
 *    opted out of every messaging channel, a `skipped` row records that the opt-out was
 *    respected — and Messenger is not used either (it has no opt-out row of its own).
 *  - **Email**: only when the customer has an address; skipped if they opted out.
 *
 * The recipient is stored masked plus hashed; the job re-reads the order for the number.
 */
final readonly class QueueOrderNotification
{
    public function __construct(
        private NotificationPreferences $preferences,
        private OrderMessageData $data,
    ) {}

    /**
     * @param  array<string, string>  $extra  variables the order alone cannot supply (P8: `review_url`)
     * @return list<NotificationLog>
     */
    public function handle(int $orderId, string $key, array $extra = []): array
    {
        $definition = TemplateCatalog::find($key);
        $order = Order::query()->with(['customer', 'items'])->find($orderId);

        if ($definition === null || $order === null) {
            return [];
        }

        $category = $definition['category'];
        $customer = $order->customer;
        $locale = in_array($customer->preferred_language, ['en', 'bn'], true) ? $customer->preferred_language : 'bn';
        $variables = array_merge($this->data->variables($order, $locale), $extra);
        $phone = PhoneNumber::tryParse($order->shipping_phone);
        // Read before the transaction: the Page chat is the Inbox's, through its contract.
        $psid = $category === NotificationCategory::OrderUpdates && self::messengerOffered($key, $locale)
            ? app(MessengerUtilityAccount::class)->recipient($customer->id)
            : null;

        $logs = DB::transaction(function () use ($key, $category, $order, $customer, $locale, $variables, $phone, $psid): array {
            $logs = [];
            $base = [
                'template' => $key,
                'category' => $category,
                'locale' => $locale,
                'notifiable_type' => NotificationLog::NOTIFIABLE_ORDER,
                'notifiable_id' => $order->id,
                // The rider's phone is re-read at send time like the recipient's; the row keeps
                // it masked only (rule 20).
                'payload' => self::storable($variables),
                'queued_at' => now(),
            ];

            $messaging = array_values(array_filter(
                self::messagingChannels(),
                static fn (NotificationChannel $c): bool => self::offered($key, $c),
            ));

            if ($messaging !== [] && $phone !== null) {
                $chosen = null;
                foreach ($messaging as $channel) {
                    if ($this->preferences->allows($customer->id, $channel, $category)) {
                        $chosen = $channel;
                        break;
                    }
                }

                if ($psid !== null && $chosen !== null) {
                    // The PSID is re-read at send time like the phone; the row keeps it masked.
                    $logs[] = NotificationLog::query()->create($base + [
                        'channel' => NotificationChannel::Messenger,
                        'recipient' => self::maskPsid($psid),
                        'recipient_hash' => NotificationLog::hashRecipient($psid),
                        'status' => NotificationStatus::Queued,
                    ]);
                } else {
                    $logs[] = NotificationLog::query()->create($base + [
                        'channel' => $chosen ?? $messaging[0],
                        'recipient' => $phone->masked(),
                        'recipient_hash' => NotificationLog::hashRecipient($phone->e164()),
                        'status' => $chosen === null ? NotificationStatus::Skipped : NotificationStatus::Queued,
                        'error' => $chosen === null ? 'opted_out' : null,
                    ]);
                }
            }

            $email = $customer->email;
            if (is_string($email) && $email !== '' && self::offered($key, NotificationChannel::Email)) {
                $allowed = $this->preferences->allows($customer->id, NotificationChannel::Email, $category);
                $logs[] = NotificationLog::query()->create($base + [
                    'channel' => NotificationChannel::Email,
                    'recipient' => self::maskEmail($email),
                    'recipient_hash' => NotificationLog::hashRecipient($email),
                    'status' => $allowed ? NotificationStatus::Queued : NotificationStatus::Skipped,
                    'error' => $allowed ? null : 'opted_out',
                ]);
            }

            return $logs;
        });

        foreach ($logs as $log) {
            if ($log->status === NotificationStatus::Queued) {
                SendNotification::dispatch($log->id);
            }
        }

        return $logs;
    }

    /**
     * WhatsApp first (rule 39), SMS as fallback — but only while WhatsApp is switched on at
     * Admin → Integrations → Messaging (default off until a WhatsApp account exists: with the
     * log driver a WhatsApp send "succeeds" and the SMS fallback never fires).
     *
     * @return list<NotificationChannel>
     */
    public static function messagingChannels(): array
    {
        return app(MessagingSettings::class)->whatsappEnabled()
            ? [NotificationChannel::WhatsApp, NotificationChannel::Sms]
            : [NotificationChannel::Sms];
    }

    /**
     * Messenger goes first only when the owner switched it on, the Page can send, and this update
     * has an APPROVED Page template made from the current WhatsApp copy in this language.
     */
    public static function messengerOffered(string $key, string $locale): bool
    {
        return app(MessagingSettings::class)->messengerEnabled()
            && app(MessengerUtilityAccount::class)->canSend()
            && app(MessengerTemplates::class)->sendable($key, $locale) !== null;
    }

    /** "PSID ••••4321": enough for support to tell two chats apart, never the id (rule 20 spirit). */
    public static function maskPsid(string $psid): string
    {
        return 'PSID ••••'.mb_substr($psid, -4);
    }

    public static function offered(string $key, NotificationChannel $channel): bool
    {
        if ($channel === NotificationChannel::Email && config('notifications.email.enabled') !== true) {
            return false;
        }

        return TemplateCatalog::supports($key, $channel)
            && NotificationTemplate::query()->where('key', $key)->where('channel', $channel->value)->where('is_active', true)->exists();
    }

    /**
     * The variables as stored on `notification_logs.payload`: a phone variable masked
     * (`017****5678`). The send job re-reads the real number ({@see SendNotification}).
     *
     * @param  array<string, string>  $variables
     * @return array<string, string>
     */
    public static function storable(array $variables): array
    {
        if (($variables['rider_phone'] ?? '') !== '') {
            $variables['rider_phone'] = PhoneNumber::tryParse($variables['rider_phone'])?->masked() ?? '***';
        }

        return $variables;
    }

    /** "n•••@example.com" (rule 20 spirit: logs and admin screens never show a full address). */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).'•••@'.$domain;
    }
}
