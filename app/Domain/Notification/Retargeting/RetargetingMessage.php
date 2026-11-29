<?php

declare(strict_types=1);

namespace App\Domain\Notification\Retargeting;

use App\Domain\Customer\Models\Customer;
use App\Domain\Notification\Enums\NotificationCategory;
use App\Domain\Notification\Enums\NotificationChannel;
use App\Domain\Notification\Enums\TemplateKind;
use App\Domain\Notification\Enums\WhatsAppApprovalStatus;
use App\Domain\Notification\Models\NotificationTemplate;
use App\Domain\Notification\Models\RetargetingCampaign;
use App\Domain\Notification\Services\MessagingSettings;
use App\Domain\Notification\Services\SmsLinkShortener;
use App\Domain\Notification\Support\CustomTemplateVariables;
use App\Support\Money;
use App\Support\StorefrontUrl;

/**
 * What a campaign sends and whether it can (B · 53 step 2):
 *
 *  - the template is a staff-made MARKETING template (kind `marketing`, category `marketing`),
 *    active and not archived, on the campaign's channel. Never a system template, never OTP
 *    (rule 32b);
 *  - SMS is always available; WhatsApp only when it is switched on (Integrations › Messaging)
 *    AND that template is approved by Meta; email is not available — the email send path
 *    handles order messages only, so no campaign can use it yet;
 *  - the variables are the customer's first name, the store's name, hotline and website, the
 *    coupon's CODE (named, never priced — the server prices it at checkout, rule 1) and the
 *    campaign link: the storefront home in the customer's language (rule 35) with UTM tags.
 */
final readonly class RetargetingMessage
{
    public function __construct(private MessagingSettings $settings) {}

    public function template(RetargetingCampaign $campaign): ?NotificationTemplate
    {
        if ($campaign->template_key === null || $campaign->template_key === '') {
            return null;
        }

        return self::marketingTemplates($campaign->channel)->where('key', $campaign->template_key)->first();
    }

    /**
     * Why this campaign cannot send right now, or null when it can.
     *
     * @return 'template_missing'|'template_inactive'|'not_approved'|'whatsapp_off'|'channel_unavailable'|null
     */
    public function blocker(RetargetingCampaign $campaign): ?string
    {
        if ($campaign->channel === NotificationChannel::Email) {
            return 'channel_unavailable';
        }
        $template = $this->template($campaign);
        if ($template === null) {
            return 'template_missing';
        }
        if (! $template->is_active) {
            return 'template_inactive';
        }
        if ($campaign->channel === NotificationChannel::WhatsApp) {
            if (! $this->settings->whatsappEnabled()) {
                return 'whatsapp_off';
            }
            if ($template->whatsAppStatus() !== WhatsAppApprovalStatus::Approved || (string) $template->provider_template === '') {
                return 'not_approved';
            }
        }

        return null;
    }

    /** @return array<string, string> */
    public function variables(RetargetingCampaign $campaign, Customer $customer, string $locale): array
    {
        return [
            'name' => self::firstName($customer->name),
            'store_name' => 'Smart Junior',
            'hotline' => (string) config('notifications.hotline', ''),
            'store_url' => (string) config('notifications.store_url', 'smartjunior.com.bd'),
            'coupon_code' => (string) ($campaign->coupon_code ?? ''),
            'campaign_url' => self::link($campaign, $locale),
            'order_number' => '',
            'track_url' => '',
        ];
    }

    /**
     * The message as a sample customer will see it, in both languages (B · 53 preview).
     *
     * @return array{bn: string|null, en: string|null, sample_name: array{bn: string, en: string}}
     */
    public function preview(RetargetingCampaign $campaign): array
    {
        $template = $this->template($campaign);
        $out = ['bn' => null, 'en' => null, 'sample_name' => ['bn' => 'রুমানা', 'en' => 'Rumana']];
        if ($template === null) {
            return $out;
        }
        foreach (['bn', 'en'] as $locale) {
            $values = [
                ...CustomTemplateVariables::sampleValues($locale),
                'name' => $out['sample_name'][$locale],
                'coupon_code' => (string) ($campaign->coupon_code ?? ''),
                'campaign_url' => self::link($campaign, $locale),
            ];
            $rendered = $template->render($locale, $values);
            // An SMS is previewed as sent: with a short link when those are on.
            $out[$locale] = $campaign->channel === NotificationChannel::Sms ? SmsLinkShortener::preview($rendered) : $rendered;
        }

        return $out;
    }

    /** `{storefront}/?utm_source=sms&utm_medium=retargeting&utm_campaign=…` — Bangla at the root, English under /en. */
    public static function link(RetargetingCampaign $campaign, string $locale): string
    {
        $base = (string) (config('services.storefront.url') ?: config('cart_recovery.storefront_url', 'https://smartjunior.com.bd'));
        $query = http_build_query([
            'utm_source' => $campaign->channel->value,
            'utm_medium' => 'retargeting',
            'utm_campaign' => $campaign->utm_campaign,
        ]);

        return StorefrontUrl::url($base, $locale === 'en' ? 'en' : 'bn', '/?'.$query);
    }

    /** Meta's WhatsApp MARKETING rate, when the owner has confirmed it; null = not confirmed. */
    public static function whatsAppMarketingRate(): ?Money
    {
        $rate = config('retargeting.whatsapp_marketing_rate');

        return (is_string($rate) && is_numeric($rate)) || is_int($rate) ? Money::of((string) $rate) : null;
    }

    /** @return \Illuminate\Database\Eloquent\Builder<NotificationTemplate> */
    public static function marketingTemplates(NotificationChannel $channel): \Illuminate\Database\Eloquent\Builder
    {
        return NotificationTemplate::query()
            ->where('channel', $channel->value)
            ->where('kind', TemplateKind::Marketing->value)
            ->where('category', NotificationCategory::Marketing->value)
            ->whereNull('archived_at');
    }

    private static function firstName(?string $name): string
    {
        $name = trim((string) $name);

        return $name === '' ? '' : (string) preg_split('/\s+/u', $name)[0];
    }
}
