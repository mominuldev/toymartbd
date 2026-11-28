<?php

declare(strict_types=1);

namespace App\Http\Inbox;

use App\Domain\Fulfilment\Enums\DeliveryZone;
use App\Domain\Fulfilment\Services\DeliveryChargeResolver;
use App\Domain\Inbox\Contracts\ReplyShopFacts;
use App\Domain\Inbox\Enums\ReplyBlank;
use App\Domain\Invoicing\Services\CompanyDetails;
use App\Domain\Notification\Support\StoreHotline;
use App\Support\Money;
use Throwable;

/**
 * The shop blanks of a saved reply, from the same sources the storefront reads (rule 1 — nothing
 * computed here): the store name from Settings › Store › Business, the hotline only once it is a
 * real one ({@see StoreHotline::confirmed()}), and the published courier rate card
 * ({@see DeliveryChargeResolver::publishedRates()}) — no rate card yet means no delivery figures.
 */
final readonly class SettingsReplyShopFacts implements ReplyShopFacts
{
    public function __construct(private DeliveryChargeResolver $delivery, private CompanyDetails $company) {}

    public function values(string $locale): array
    {
        $saved = $this->company->saved();
        $field = $locale === 'en' ? 'name_en' : 'name_bn';
        $name = $saved[$field] ?? null;

        $charges = [];
        $free = null;
        try {
            $rates = $this->delivery->publishedRates();
            foreach ($rates['zones'] as $zone) {
                $charges[$zone['zone']->value] = self::taka($zone['charge']);
            }
            $free = $rates['free_shipping_threshold'] === null ? null : self::taka($rates['free_shipping_threshold']);
        } catch (Throwable) {
            // No courier rate card yet.
        }

        return [
            ReplyBlank::StoreName->value => is_string($name) && trim($name) !== '' ? trim($name) : CompanyDetails::DEFAULT_NAMES[$field],
            ReplyBlank::Hotline->value => StoreHotline::confirmed(),
            ReplyBlank::DeliveryInsideDhaka->value => $charges[DeliveryZone::InsideDhakaMetro->value] ?? null,
            ReplyBlank::DeliveryDhakaSuburb->value => $charges[DeliveryZone::DhakaSuburb->value] ?? null,
            ReplyBlank::DeliveryOutsideDhaka->value => $charges[DeliveryZone::OutsideDhaka->value] ?? null,
            ReplyBlank::FreeDeliveryOver->value => $free,
        ];
    }

    /** "৳1,250" — a display string, the format the storefront and the AI's shop facts print. */
    private static function taka(Money $amount): string
    {
        $decimal = $amount->toDecimal();

        return '৳'.number_format((float) $decimal, str_ends_with($decimal, '.00') ? 0 : 2, '.', ',');
    }
}
