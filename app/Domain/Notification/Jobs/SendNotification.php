<?php

declare(strict_types=1);

namespace App\Domain\Notification\Jobs;

use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Actions\QueueMessengerFallback;
use App\Domain\Notification\Actions\QueueSmsFallback;
use App\Domain\Notification\Contracts\MessengerUtilityAccount;
use App\Domain\Notification\Contracts\WhatsAppGateway;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Enums\ShortLinkPurpose;
use App\Domain\Notification\Exceptions\NotificationSendFailed;
use App\Domain\Notification\Mail\OrderNotificationMail;
use App\Domain\Notification\Models\NotificationLog;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Domain\Notification\Services\MessengerTemplates;
use App\Domain\Notification\Services\SmsDrivers;
use App\Domain\Notification\Services\SmsLinkShortener;
use App\Domain\Notification\Services\WhatsAppDrivers;
use App\Domain\Notification\Support\SmsSegments;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Queries\OrderRiderContact;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Sends one logged message (P4-NOT-01/02). On the `notify` queue, after commit (rule 4).
 *
 * The payload is only the log id: the phone number and email are re-read from the order
 * at send time, and the delivery rider's phone from the shipment, so none ever sits on the
 * queue or in the log in full (rule 20).
 *
 *  - SMS rejected or a thrown error → retried; after the last of 3 tries the row is
 *    `dead_lettered` and shows in the admin log with a Retry action.
 *  - WhatsApp rejected → `failed`, and the same message is queued over SMS once.
 *  - Messenger rejected (or no linked chat / approved template any more) → `failed`, and the
 *    same update is queued on the phone once — WhatsApp or SMS ({@see QueueMessengerFallback}).
 *    Messenger sends the WhatsApp row's copy, so it is gated by that row being active.
 *  - Inactive or missing template → `failed`, not retried (retrying cannot fix it).
 */
final class SendNotification implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries;

    /** @var list<int> */
    public array $backoff;

    public function __construct(public readonly int $logId)
    {
        $this->afterCommit();
        $queue = config('notifications.queue', 'notify');
        $this->onQueue(is_string($queue) ? $queue : 'notify');
        $tries = config('notifications.tries', 3);
        $this->tries = is_int($tries) ? $tries : 3;
        $backoff = config('notifications.backoff', [30, 120]);
        $this->backoff = is_array($backoff) ? array_values(array_map(intval(...), $backoff)) : [30, 120];
    }

    public function handle(SmsDrivers $sms, WhatsAppGateway $whatsApp, QueueSmsFallback $fallback, OrderRiderContact $riders): void
    {
        $log = NotificationLog::query()->find($this->logId);
        if ($log === null || $log->status !== NotificationStatus::Queued) {
            return;
        }

        $log->attempts++;
        $log->save();

        // Messenger has no template rows: it sends the WhatsApp copy (MessengerTemplates).
        $template = NotificationTemplate::for($log->template, $log->channel === NotificationChannel::Messenger ? NotificationChannel::WhatsApp : $log->channel);
        if ($template === null || ! $template->is_active) {
            $this->finish($log, NotificationStatus::Failed, error: 'template_inactive');

            return;
        }

        // A message about the customer rather than an order (P8 birthday automation): the
        // recipient is the customer's own phone, re-read now like an order's. SMS / WhatsApp only.
        if ($log->notifiable_type === NotificationLog::NOTIFIABLE_CUSTOMER) {
            $customer = Customer::query()->find($log->notifiable_id);
            if ($customer === null || in_array($log->channel, [NotificationChannel::Email, NotificationChannel::Messenger], true)) {
                $this->finish($log, NotificationStatus::Failed, error: $customer === null ? 'notifiable_missing' : 'channel_unsupported');

                return;
            }
            $phone = PhoneNumber::tryParse($customer->phone);
            $log->channel === NotificationChannel::Sms
                ? $this->sendSms($log, $template, $phone, $log->variables(), $sms)
                : $this->sendWhatsApp($log, $template, $phone, $log->variables(), $whatsApp, $fallback);

            return;
        }

        $order = $log->notifiable_type === NotificationLog::NOTIFIABLE_ORDER
            ? Order::query()->with(['customer', 'items'])->find($log->notifiable_id)
            : null;
        if ($order === null) {
            $this->finish($log, NotificationStatus::Failed, error: 'notifiable_missing');

            return;
        }

        $variables = $log->variables();
        // The payload keeps the rider's phone masked (rule 20); re-read the real number now,
        // as the recipient's is. Empty if the rider was cleared since it was queued.
        if (array_key_exists('rider_phone', $variables)) {
            $variables['rider_phone'] = $riders->phoneFor($order->id)?->national() ?? '';
        }

        $phone = PhoneNumber::tryParse($order->shipping_phone);
        match ($log->channel) {
            NotificationChannel::Sms => $this->sendSms($log, $template, $phone, $variables, $sms),
            NotificationChannel::WhatsApp => $this->sendWhatsApp($log, $template, $phone, $variables, $whatsApp, $fallback),
            NotificationChannel::Email => $this->sendEmail($log, $template, $order, $variables),
            NotificationChannel::Messenger => $this->sendMessenger($log, $order, $variables),
        };
    }

    /** After the last try: dead-letter visibly; a dead WhatsApp send still falls back to SMS. */
    public function failed(?Throwable $exception): void
    {
        $log = NotificationLog::query()->find($this->logId);
        if ($log === null || ! in_array($log->status, [NotificationStatus::Queued], true)) {
            return;
        }

        $this->finish($log, NotificationStatus::DeadLettered, error: mb_substr($exception?->getMessage() ?? 'failed', 0, 500));

        if ($log->channel === NotificationChannel::WhatsApp) {
            app(QueueSmsFallback::class)->handle($log);
        }
        if ($log->channel === NotificationChannel::Messenger) {
            app(QueueMessengerFallback::class)->handle($log);
        }
    }

    /**
     * A Messenger utility message to the customer's linked Page chat. The PSID and the approved
     * template are re-read now: a chat unlinked or a template paused since queueing falls back.
     *
     * @param  array<string, string>  $variables
     */
    private function sendMessenger(NotificationLog $log, Order $order, array $variables): void
    {
        $account = app(MessengerUtilityAccount::class);
        $log->provider = 'messenger';

        $template = app(MessengerTemplates::class)->sendable($log->template, $log->locale);
        $psid = $account->recipient($order->customer_id);
        $error = match (true) {
            $template === null => 'messenger_template_not_approved',
            $psid === null => 'messenger_chat_not_linked',
            default => null,
        };
        if ($template === null || $psid === null) {
            $this->finish($log, NotificationStatus::Failed, error: $error);
            app(QueueMessengerFallback::class)->handle($log);

            return;
        }

        $parameters = [];
        foreach ($template['parameters'] as $name) {
            $parameters[$name] = $variables[$name] ?? '';
        }

        $result = $account->sendTemplate($psid, $template['name'], $template['language'], $parameters, $log->template);
        if (! $result->accepted) {
            $this->finish($log, NotificationStatus::Failed, error: mb_substr($result->error ?? 'rejected', 0, 500));
            app(QueueMessengerFallback::class)->handle($log);

            return;
        }

        $rate = config('notifications.messenger.cost_per_message', '0.00');
        $this->finish($log, NotificationStatus::Sent, cost: Money::of(is_string($rate) || is_int($rate) ? (string) $rate : '0.00'), providerMessageId: $result->providerMessageId);
    }

    /** @param  array<string, string>  $variables */
    private function sendSms(NotificationLog $log, NotificationTemplate $template, ?PhoneNumber $phone, array $variables, SmsDrivers $sms): void
    {
        if ($phone === null) {
            $this->finish($log, NotificationStatus::Failed, error: 'invalid_recipient');

            return;
        }

        // Storefront URLs become short links when those are on (rule 39: a Bangla SMS is billed
        // per 70 characters). A retry reuses this log's links rather than minting new codes.
        $body = app(SmsLinkShortener::class)->shorten(
            $template->render($log->locale, $variables),
            ShortLinkPurpose::forTemplate($log->template, $log->category),
            $log->id,
        );
        $result = $sms->driver()->send($phone->e164(), $body, $log->template);

        $log->fill([
            'provider' => $sms->name(),
            'segments' => $result->segments > 0 ? $result->segments : SmsSegments::count($body),
            'encoding' => SmsSegments::encoding($body),
        ]);

        if (! $result->accepted) {
            $log->error = mb_substr($result->error ?? 'rejected', 0, 500);
            $log->save();

            throw new NotificationSendFailed("SMS rejected for notification {$log->id}: ".($result->error ?? 'rejected'));
        }

        $this->finish($log, NotificationStatus::Sent, cost: $result->cost, providerMessageId: $result->providerMessageId);
    }

    /** @param  array<string, string>  $variables */
    private function sendWhatsApp(NotificationLog $log, NotificationTemplate $template, ?PhoneNumber $phone, array $variables, WhatsAppGateway $whatsApp, QueueSmsFallback $fallback): void
    {
        if ($phone === null) {
            $this->finish($log, NotificationStatus::Failed, error: 'invalid_recipient');

            return;
        }

        $parameters = array_map(
            static fn (string $name): string => $variables[$name] ?? '',
            $template->whatsAppParameters($log->locale),
        );
        $language = $log->locale === 'en' ? 'en' : 'bn'; // Meta's code for Bengali (owner decision 2026-11-16)

        $result = $whatsApp->sendTemplate($phone->e164(), (string) $template->provider_template, $language, $parameters, $log->template);
        $log->provider = app(WhatsAppDrivers::class)->name();

        if (! $result->accepted) {
            $this->finish($log, NotificationStatus::Failed, error: mb_substr($result->error ?? 'rejected', 0, 500));
            $fallback->handle($log);

            return;
        }

        // A marketing message is billed at Meta's marketing rate, not the utility rate the driver
        // reports — once the owner has confirmed that rate (config/retargeting.php).
        $cost = $log->category === NotificationCategory::Marketing ? (RetargetingMessage::whatsAppMarketingRate() ?? $result->cost) : $result->cost;
        $this->finish($log, NotificationStatus::Sent, cost: $cost, providerMessageId: $result->providerMessageId);
    }

    /** @param  array<string, string>  $variables */
    private function sendEmail(NotificationLog $log, NotificationTemplate $template, Order $order, array $variables): void
    {
        $email = $order->customer->email;
        if (! is_string($email) || $email === '') {
            $this->finish($log, NotificationStatus::Failed, error: 'invalid_recipient');

            return;
        }

        Mail::to($email)->send(OrderNotificationMail::for($template, $order, $log->locale, $variables));

        $log->provider = (string) config('mail.default', 'smtp');
        $rate = config('notifications.email.cost_per_message', '0.00');
        $this->finish($log, NotificationStatus::Sent, cost: Money::of(is_string($rate) || is_int($rate) ? $rate : '0.00'));
    }

    private function finish(NotificationLog $log, NotificationStatus $status, ?string $error = null, ?Money $cost = null, ?string $providerMessageId = null): void
    {
        $log->status = $status;
        $log->error = $error;
        if ($cost !== null) {
            $log->cost = $cost;
        }
        if ($providerMessageId !== null) {
            $log->provider_message_id = $providerMessageId;
        }
        if ($status === NotificationStatus::Sent) {
            $log->sent_at = now();
        } else {
            $log->failed_at = now();
        }
        $log->save();
    }
}
