<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Storefront;

use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Invoicing\Services\CompanyDetails;
use App\Domain\Invoicing\Services\StoreBranding;
use App\Domain\Notification\Support\StoreHotline;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Services\OnlineGateways;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Resources\Storefront\StoreInfoResource;

/**
 * The shop's public contact and legal details for the storefront chrome (header hotline,
 * footer legal bar, WhatsApp and Messenger chat links, social tiles and schema.org `sameAs`, error pages). One
 * source: Admin → Settings → Store → Business (`invoice.company.*` + `store.whatsapp` + `store.messenger` +
 * `store.social.*`), plus Site & branding
 * (`store.branding.*`: site name, tagline, description, footer copyright, logos, share image, favicons),
 * plus the payment methods the footer lists (COD and each enabled online gateway). The storefront
 * caches it under the `store-info` tag; the admin purges that tag on every Business, Invoice-details,
 * Site & branding or payment-gateway save (and `toymart:payments:gateway`), and again once the
 * favicons are rendered.
 */
final class StoreInfoController extends ApiController
{
    public const string CACHE_TAG = 'store-info';

    /** The header logo rendition (~480 px: a 40 px-high logo at 2× with room to spare). */
    public const int LOGO_WIDTH = 480;

    /** The Open Graph image rendition (1200 × 630). */
    public const int SHARE_WIDTH = 1200;

    /** `GET /storefront/store-info`. */
    public function show(CompanyDetails $company, StoreBranding $branding, OnlineGateways $gateways): StoreInfoResource
    {
        $saved = $company->saved();
        $brand = $branding->saved();
        $brandText = static fn (string $field): ?string => is_string($brand[$field] ?? null) ? trim((string) $brand[$field]) : null;
        $image = static fn (string $field): ?Media => StoreBranding::readyImage(is_int($brand[$field] ?? null) ? $brand[$field] : null);
        $social = $company->social();
        $text = static fn (string $field): ?string => is_string($saved[$field] ?? null) && trim((string) $saved[$field]) !== '' ? trim((string) $saved[$field]) : null;

        return new StoreInfoResource([
            'name_en' => $text('name_en') ?? CompanyDetails::DEFAULT_NAMES['name_en'],
            'name_bn' => $text('name_bn') ?? CompanyDetails::DEFAULT_NAMES['name_bn'],
            'hotline' => StoreHotline::confirmed(),
            'whatsapp' => $company->whatsapp(),
            'messenger' => $company->messenger(),
            'facebook_url' => $social['facebook_url'],
            'instagram_url' => $social['instagram_url'],
            'youtube_url' => $social['youtube_url'],
            'tiktok_url' => $social['tiktok_url'],
            'email' => $text('email'),
            'address_en' => $text('address_en'),
            'address_bn' => $text('address_bn'),
            'trade_licence' => $text('trade_licence'),
            'bin' => $text('bin'),
            'site_name_en' => $brandText('site_name_en'),
            'site_name_bn' => $brandText('site_name_bn'),
            'tagline_en' => $brandText('tagline_en'),
            'tagline_bn' => $brandText('tagline_bn'),
            'description_en' => $brandText('description_en'),
            'description_bn' => $brandText('description_bn'),
            'copyright_en' => $brandText('copyright_en'),
            'copyright_bn' => $brandText('copyright_bn'),
            'logo' => StoreBranding::rendition($image('logo_media_id'), self::LOGO_WIDTH),
            'logo_dark' => StoreBranding::rendition($image('logo_dark_media_id'), self::LOGO_WIDTH),
            'share_image' => StoreBranding::rendition($image('share_image_media_id'), self::SHARE_WIDTH),
            'icons' => $branding->iconUrls(),
            'payment_methods' => self::paymentMethods($gateways),
            'cart_button_position' => $branding->cartButtonPosition(),
            'gallery_thumbnail_position' => $branding->galleryThumbnailPosition(),
            'gallery_zoom' => $branding->galleryZoom(),
        ]);
    }

    /**
     * What the footer lists under "We accept": `cod` first — always on (rule 33) — then each online
     * method whose gateway is enabled now (OnlineGateways: active, configured and, in production,
     * verified and live). The same list checkout offers (`GET /payment-methods`).
     *
     * @return list<string>
     */
    public static function paymentMethods(OnlineGateways $gateways): array
    {
        return [PaymentMethod::Cod->value, ...array_map(static fn (PaymentMethod $m): string => $m->value, $gateways->enabled())];
    }
}
