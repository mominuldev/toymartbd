<?php

declare(strict_types=1);

namespace App\Http\Resources\Storefront;

use App\Domain\Invoicing\Enums\CartButtonPosition;
use App\Domain\Invoicing\Enums\GalleryThumbnailPosition;
use App\Http\Resources\ApiResource;
use Illuminate\Http\Request;

/**
 * `GET /storefront/store-info` — the shop's public contact and legal details, entered once in
 * Admin → Settings → Store → Business (the same values invoices print). A value the owner has
 * not set is null, and the storefront then shows its marked sample instead (launch item F4).
 * Site & branding (Store settings) adds the site name, tagline, description, logos, share image and
 * favicons — all nullable. The social profile URLs (Business, additive 2026-12-06) feed schema.org `sameAs`
 * and the footer's social tiles. The footer copyright line and its payment methods (additive 2026-12-21)
 * come from Site & branding and Integrations › Payments. Public data only: nothing here is a secret or personal.
 *
 * @property array{name_en: string, name_bn: string, hotline: string|null, whatsapp: string|null, messenger: string|null, facebook_url: string|null, instagram_url: string|null, youtube_url: string|null, tiktok_url: string|null, email: string|null, address_en: string|null, address_bn: string|null, trade_licence: string|null, bin: string|null, site_name_en: string|null, site_name_bn: string|null, tagline_en: string|null, tagline_bn: string|null, description_en: string|null, description_bn: string|null, copyright_en: string|null, copyright_bn: string|null, logo: array{url: string, width: int, height: int}|null, logo_dark: array{url: string, width: int, height: int}|null, share_image: array{url: string, width: int, height: int}|null, icons: array{png32: string, png180: string, png192: string, png512: string}|null, payment_methods: list<string>, cart_button_position: CartButtonPosition, gallery_thumbnail_position: GalleryThumbnailPosition, gallery_zoom: bool} $resource
 */
final class StoreInfoResource extends ApiResource
{
    /**
     * @return array{name_en: string, name_bn: string, hotline: string|null, hotline_tel: string|null, whatsapp: string|null, whatsapp_display: string|null, messenger: string|null, facebook_url: string|null, instagram_url: string|null, youtube_url: string|null, tiktok_url: string|null, email: string|null, address_en: string|null, address_bn: string|null, trade_licence: string|null, bin: string|null, site_name_en: string|null, site_name_bn: string|null, tagline_en: string|null, tagline_bn: string|null, description_en: string|null, description_bn: string|null, copyright_en: string|null, copyright_bn: string|null, logo: array{url: string, width: int, height: int}|null, logo_dark: array{url: string, width: int, height: int}|null, share_image: array{url: string, width: int, height: int}|null, icons: array{png32: string, png180: string, png192: string, png512: string}|null, payment_methods: list<string>, cart_button_position: CartButtonPosition, gallery_thumbnail_position: GalleryThumbnailPosition, gallery_zoom: bool}
     */
    public function toArray(Request $request): array
    {
        $info = $this->resource;
        $hotline = $info['hotline'];
        $whatsapp = $info['whatsapp'];

        return [
            'name_en' => $info['name_en'],
            'name_bn' => $info['name_bn'],
            /** As the owner typed it (e.g. "09610-123456"). Western digits. */
            'hotline' => $hotline,
            /** `tel:` link target, `+880…` E.164 form; null when no hotline is set. */
            'hotline_tel' => self::tel($hotline),
            /** E.164 (`+8801…`), for a wa.me link. */
            'whatsapp' => $whatsapp,
            /** Local form for display, `01712-345678`. */
            'whatsapp_display' => self::localMobile($whatsapp),
            /** The Facebook Page username or numeric id, for a `https://m.me/{messenger}` link. */
            'messenger' => $info['messenger'],
            /**
             * The shop's Facebook Page, an https URL on facebook.com / fb.com (Business, additive). For `sameAs`.
             *
             * @var string|null
             */
            'facebook_url' => $info['facebook_url'],
            /**
             * The shop's Instagram profile, an https URL on instagram.com.
             *
             * @var string|null
             */
            'instagram_url' => $info['instagram_url'],
            /**
             * The shop's YouTube channel, an https URL on youtube.com / youtu.be.
             *
             * @var string|null
             */
            'youtube_url' => $info['youtube_url'],
            /**
             * The shop's TikTok profile, an https URL on tiktok.com.
             *
             * @var string|null
             */
            'tiktok_url' => $info['tiktok_url'],
            'email' => $info['email'],
            'address_en' => $info['address_en'],
            'address_bn' => $info['address_bn'],
            'trade_licence' => $info['trade_licence'],
            'bin' => $info['bin'],
            /**
             * Site & branding (additive, P10). The storefront falls back to `name_en` while blank.
             *
             * @var string|null
             */
            'site_name_en' => $info['site_name_en'],
            /** @var string|null */
            'site_name_bn' => $info['site_name_bn'],
            /** @var string|null */
            'tagline_en' => $info['tagline_en'],
            /** @var string|null */
            'tagline_bn' => $info['tagline_bn'],
            /**
             * The search and social description (meta description, Open Graph).
             *
             * @var string|null
             */
            'description_en' => $info['description_en'],
            /** @var string|null */
            'description_bn' => $info['description_bn'],
            /**
             * The footer's copyright line (Site & branding); `{year}` stands for the current year.
             * Null keeps the storefront's own line.
             *
             * @var string|null
             */
            'copyright_en' => $info['copyright_en'],
            /** @var string|null */
            'copyright_bn' => $info['copyright_bn'],
            /**
             * Logo for light backgrounds: a ~480 px rendition with its pixel size.
             *
             * @var array{url: string, width: int, height: int}|null
             */
            'logo' => $info['logo'],
            /**
             * Logo for dark backgrounds: a ~480 px rendition with its pixel size.
             *
             * @var array{url: string, width: int, height: int}|null
             */
            'logo_dark' => $info['logo_dark'],
            /**
             * The default Open Graph image: the 1200 px rendition (smaller if the source is).
             *
             * @var array{url: string, width: int, height: int}|null
             */
            'share_image' => $info['share_image'],
            /**
             * Absolute URLs of the PNG favicons rendered from the store icon; null until rendered.
             *
             * @var array{png32: string, png180: string, png192: string, png512: string}|null
             */
            'icons' => $info['icons'],
            /**
             * The footer's "We accept": `cod` first (always), then each online method whose gateway is
             * enabled now — e.g. `["cod", "sslcommerz"]`. The storefront maps each to the brands it carries.
             *
             * @var list<string>
             */
            'payment_methods' => $info['payment_methods'],
            /**
             * Where the sticky cart button sits on desktop (Site & branding, additive 2026-12-23).
             *
             * @var CartButtonPosition
             */
            'cart_button_position' => $info['cart_button_position'],
            /**
             * Where the product page's gallery thumbnails sit on desktop (Site & branding, additive 2027-01-01).
             *
             * @var GalleryThumbnailPosition
             */
            'gallery_thumbnail_position' => $info['gallery_thumbnail_position'],
            /**
             * Whether hovering the product page's main photo magnifies it on desktop (Site & branding, additive 2027-01-01).
             *
             * @var bool
             */
            'gallery_zoom' => $info['gallery_zoom'],
        ];
    }

    private static function tel(?string $number): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $number) ?? '';
        if ($digits === '') {
            return null;
        }
        if (str_starts_with($digits, '880')) {
            return 'tel:+'.$digits;
        }

        return 'tel:+88'.$digits;
    }

    private static function localMobile(?string $e164): ?string
    {
        if ($e164 === null) {
            return null;
        }
        $local = '0'.substr((string) preg_replace('/\D+/', '', $e164), 3);

        return strlen($local) === 11 ? substr($local, 0, 5).'-'.substr($local, 5) : $local;
    }
}
