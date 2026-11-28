<?php

declare(strict_types=1);

namespace App\Domain\Ai\Inbox\AutoReply;

use App\Domain\Catalog\DTOs\ProductListingFilters;
use App\Domain\Catalog\Models\Brand;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductListing;
use App\Domain\Customer\Models\District;
use App\Domain\Fulfilment\Enums\DeliveryZone;
use App\Domain\Fulfilment\Services\DeliveryChargeResolver;
use App\Support\Money;
use App\Support\StorefrontUrl;
use Illuminate\Database\Eloquent\Builder;
use Throwable;

/**
 * The shop facts the auto-reply may quote, built server-side from the same services the storefront
 * uses — the model never computes money (rule 1):
 *
 *  - `products` — up to {@see self::PRODUCTS} listed products whose English or Bangla name or brand
 *    matches words from the customer's recent messages ({@see ProductListing}: active, published,
 *    an active variant). Each has its lowest regular price (`price_from`, before any offer the
 *    cart may apply), whether it is in stock, and its page link.
 *  - `delivery` — our published rate table ({@see DeliveryChargeResolver::publishedRates()}):
 *    the charge and days per zone, the free-delivery threshold; and, when the customer named a
 *    district we know, its zone — or `depends_on_area` when its upazilas price differently. An
 *    unknown place resolves to nothing: the model asks for the district rather than guessing.
 *
 * All amounts are display strings ("৳1,250"), never numbers to do arithmetic on.
 */
final readonly class ShopFacts
{
    public const int PRODUCTS = 3;

    /** Words that never identify a product (English, Banglish, Bangla). */
    private const array STOP = [
        'the', 'and', 'for', 'you', 'your', 'have', 'has', 'what', 'how', 'much', 'price', 'cost', 'available', 'stock', 'delivery', 'deliver',
        'please', 'want', 'need', 'can', 'any', 'there', 'this', 'that', 'with', 'from', 'hello', 'thanks', 'thank', 'order', 'send', 'koto', 'dam',
        'ache', 'ase', 'hobe', 'apnar', 'amar', 'ami', 'vai', 'bhai', 'apu', 'kivabe', 'kemon', 'taka', 'ki', 'koi',
        'দাম', 'কত', 'আছে', 'হবে', 'আমার', 'আপনার', 'আমি', 'ভাই', 'আপু', 'ডেলিভারি', 'টাকা', 'অর্ডার', 'চাই', 'দিন', 'কি', 'কী', 'একটা', 'এটা',
    ];

    public function __construct(private ProductListing $listing, private DeliveryChargeResolver $delivery) {}

    /**
     * @param  list<string>  $customerTexts  the customer's recent messages, oldest first
     * @return array{products: list<array<string, string>>, delivery: array<string, mixed>|null}
     */
    public function for(array $customerTexts, string $language): array
    {
        $words = self::words(implode(' ', $customerTexts));

        return [
            'products' => $this->products($words, $language),
            'delivery' => $this->delivery($words),
        ];
    }

    /**
     * @param  list<string>  $words
     * @return list<array<string, string>>
     */
    private function products(array $words, string $language): array
    {
        $words = array_values(array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 3 && ! in_array($w, self::STOP, true)));
        if ($words === []) {
            return [];
        }
        $words = array_slice($words, -8);

        /** @var Builder<Product> $query */
        $query = $this->listing->filtered(new ProductListingFilters);
        $query->where(function (Builder $q) use ($words): void {
            foreach ($words as $word) {
                $like = '%'.addcslashes($word, '%_\\').'%';
                $q->orWhere('products.name', 'like', $like)
                    ->orWhere('products.name_bn', 'like', $like)
                    ->orWhereIn('products.brand_id', fn ($b) => $b->select('id')->from('brands')->where('name', 'like', $like));
            }
        });

        $rows = $query->with('brand:id,name')->limit(40)->get();

        $scored = [];
        foreach ($rows as $product) {
            /** @var Product $product */
            $brand = $product->getRelationValue('brand');
            $hay = mb_strtolower($product->name.' '.$product->name_bn.' '.($brand instanceof Brand ? $brand->name : ''));
            $score = 0;
            foreach ($words as $word) {
                $score += str_contains($hay, $word) ? 1 : 0;
            }
            $scored[] = [$score, $product];
        }
        usort($scored, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
        $best = $scored[0][0] ?? 0;

        $base = rtrim((string) config('inbox.storefront_url', 'https://smartjunior.com.bd'), '/');
        $out = [];
        foreach (array_slice($scored, 0, self::PRODUCTS) as [$score, $product]) {
            if ($score < max(1, $best - 1)) {
                continue;
            }
            $name = $language === 'bn' && is_string($product->name_bn) && $product->name_bn !== '' ? $product->name_bn : $product->name;
            $price = $product->getAttribute('listing_price_min');
            $out[] = [
                'name' => $name,
                'price_from' => self::taka(Money::of(is_scalar($price) ? (string) $price : '0')),
                'stock' => ((int) $product->getAttribute('listing_in_stock')) === 1 ? 'in stock' : 'out of stock',
                'link' => StorefrontUrl::url($base, $language, '/products/'.$product->slug),
            ];
        }

        return $out;
    }

    /**
     * @param  list<string>  $words
     * @return array<string, mixed>|null
     */
    private function delivery(array $words): ?array
    {
        try {
            $rates = $this->delivery->publishedRates();
        } catch (Throwable) {
            return null; // No courier rate card yet: the model has no delivery figures and must not invent one.
        }

        $out = [
            'zones' => array_map(static fn (array $r): array => [
                'zone' => self::zone($r['zone']),
                'charge' => self::taka($r['charge']),
                'days' => $r['eta_days'][0].'-'.$r['eta_days'][1],
            ], $rates['zones']),
            'free_delivery_over' => $rates['free_shipping_threshold'] === null ? null : self::taka($rates['free_shipping_threshold']),
            'customer_district' => null,
        ];

        $district = $this->district($words);
        if ($district !== null) {
            $zone = $this->delivery->requiresUpazila($district) ? null : $this->delivery->zoneFor($district, null);
            $out['customer_district'] = [
                'name' => $district->name,
                'zone' => $zone === null ? 'depends_on_area (ask for the upazila/area)' : self::zone($zone),
            ];
        }

        return $out;
    }

    /**
     * A district the customer named, in English or Bangla. A word must START with the district's
     * name ("সিলেটে" → সিলেট, "sylhet-e" → Sylhet); anything else is not guessed (rule 32's spirit).
     *
     * @param  list<string>  $words
     */
    private function district(array $words): ?District
    {
        $words = array_values(array_filter($words, static fn (string $w): bool => mb_strlen($w) >= 3));
        if ($words === []) {
            return null;
        }

        foreach (District::query()->get(['id', 'name', 'name_bn']) as $district) {
            $names = array_filter([mb_strtolower($district->name), $district->name_bn], static fn (string $n): bool => mb_strlen($n) >= 3);
            foreach ($words as $word) {
                foreach ($names as $name) {
                    if (str_starts_with($word, $name)) {
                        return $district;
                    }
                }
            }
        }

        return null;
    }

    private static function zone(DeliveryZone $zone): string
    {
        return match ($zone) {
            DeliveryZone::InsideDhakaMetro => 'inside Dhaka city',
            DeliveryZone::DhakaSuburb => 'Dhaka suburbs',
            DeliveryZone::OutsideDhaka => 'outside Dhaka',
        };
    }

    /** @return list<string> */
    private static function words(string $text): array
    {
        preg_match_all('/[\p{L}\p{M}\p{N}]+/u', mb_strtolower($text), $m);

        return array_values(array_unique($m[0]));
    }

    private static function taka(Money $amount): string
    {
        $decimal = $amount->toDecimal();

        return '৳'.number_format((float) $decimal, str_ends_with($decimal, '.00') ? 0 : 2, '.', ',');
    }
}
