<?php

declare(strict_types=1);

namespace App\Domain\Notification\Support;

/**
 * The safe, generic variables a staff-made (marketing / manual) template may use. A
 * custom template picks a subset when it is created; its body may name nothing else.
 * Every one of these is something the sender can always fill for any customer — no
 * money, no stock, nothing computed (rule 1). Sample values are the catalog's, so a
 * custom body is measured exactly like a system one.
 *
 * `coupon_code` and `campaign_url` are filled by a retargeting campaign (B · 53): the coupon
 * is only NAMED — the server prices it at checkout — and the link is the storefront home in
 * the customer's language with the campaign's UTM tags. Outside a campaign they are empty.
 */
final class CustomTemplateVariables
{
    public const array ALL = ['name', 'order_number', 'store_name', 'hotline', 'store_url', 'track_url', 'coupon_code', 'campaign_url'];

    /** @return array<string, string> */
    public static function sampleValues(string $locale): array
    {
        return [
            ...TemplateCatalog::sampleValues($locale),
            'store_name' => $locale === 'bn' ? 'Smart Junior' : 'Smart Junior',
            'coupon_code' => 'WELCOMEBACK10',
            // As RetargetingMessage::link builds it; an SMS is measured as sent (SmsLinkShortener).
            'campaign_url' => 'https://smartjunior.com.bd/?utm_source=sms&utm_medium=retargeting&utm_campaign=winback-90',
        ];
    }
}
