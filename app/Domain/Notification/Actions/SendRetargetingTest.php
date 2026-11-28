<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Contracts\SmsGateway;
use App\Domain\Notification\Contracts\WhatsAppGateway;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Retargeting\RetargetingMessage;
use App\Domain\Notification\Support\CustomTemplateVariables;
use App\Support\PhoneNumber;
use Illuminate\Validation\ValidationException;

/**
 * "Send a test to my WhatsApp" (B · 53): the campaign's message, with sample values, to ONE
 * staff number typed in the builder — never to a customer. Like {@see SendTestSms} it calls the
 * container's gateway directly, outside any transaction (rule 4); the SMS lands in
 * notification_logs (masked, with its cost) as `retargeting.test`, which is not a marketing
 * message and so never counts towards a customer's frequency cap.
 */
final readonly class SendRetargetingTest
{
    public const string TEMPLATE = 'retargeting.test';

    public function __construct(
        private RetargetingMessage $message,
        private SmsGateway $sms,
        private WhatsAppGateway $whatsApp,
    ) {}

    /** @return array{accepted: bool, channel: string, recipient: string, error: string|null} */
    public function handle(RetargetingCampaign $campaign, PhoneNumber $phone, string $locale): array
    {
        $locale = $locale === 'en' ? 'en' : 'bn';
        $blocker = $this->message->blocker($campaign);
        if ($blocker !== null) {
            throw ValidationException::withMessages(['channel' => __('retargeting.errors.blocker.'.$blocker)]);
        }
        $template = $this->message->template($campaign);
        if ($template === null) {
            throw ValidationException::withMessages(['template_key' => __('retargeting.errors.blocker.template_missing')]);
        }

        $values = [
            ...CustomTemplateVariables::sampleValues($locale),
            'coupon_code' => (string) ($campaign->coupon_code ?? ''),
            'campaign_url' => RetargetingMessage::link($campaign, $locale),
        ];

        if ($campaign->channel === NotificationChannel::WhatsApp) {
            $parameters = array_map(static fn (string $n): string => $values[$n] ?? '', $template->whatsAppParameters($locale));
            $result = $this->whatsApp->sendTemplate($phone->e164(), (string) $template->provider_template, $locale, $parameters, self::TEMPLATE);
        } else {
            $result = $this->sms->send($phone->e164(), $template->render($locale, $values), self::TEMPLATE);
        }

        return [
            'accepted' => $result->accepted,
            'channel' => $campaign->channel->value,
            'recipient' => $phone->masked(),
            'error' => $result->error,
        ];
    }
}
