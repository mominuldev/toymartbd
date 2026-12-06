<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\StoreSettings;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * Store settings › Business (Figma B · 38). The name, trade licence, BIN and hotline are the
 * same saved values `GET /settings/invoice` returns. Null = not set yet: the values are
 * placeholders until the owner supplies real ones (UI-UX-DESIGN-SPEC §10).
 *
 * @property array{values: array<string, string|null>, whatsapp: string|null, messenger: string|null, social: array{facebook_url: string|null, instagram_url: string|null, youtube_url: string|null, tiktok_url: string|null}, placeholders: list<string>, default_names: array{name_en: string, name_bn: string}, hotline_default: string|null} $resource
 */
#[SchemaName('BusinessDetails')]
final class BusinessDetailsResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $v = $this->resource['values'];

        return [
            /** @var string|null */
            'name_en' => $v['name_en'] ?? null,
            /** @var string|null */
            'name_bn' => $v['name_bn'] ?? null,
            /** @var string|null */
            'trade_licence' => $v['trade_licence'] ?? null,
            /** @var string|null */
            'bin' => $v['bin'] ?? null,
            /** @var string|null */
            'hotline' => $v['hotline'] ?? null,
            /**
             * E.164, e.g. `+8801711000222`.
             *
             * @var string|null
             */
            'whatsapp' => $this->resource['whatsapp'],
            /**
             * The Facebook Page username or numeric id behind `https://m.me/{messenger}`.
             *
             * @var string|null
             */
            'messenger' => $this->resource['messenger'],
            /**
             * The shop's Facebook Page (https, facebook.com / fb.com). Served to the storefront for `sameAs`.
             *
             * @var string|null
             */
            'facebook_url' => $this->resource['social']['facebook_url'],
            /**
             * The shop's Instagram profile (https, instagram.com).
             *
             * @var string|null
             */
            'instagram_url' => $this->resource['social']['instagram_url'],
            /**
             * The shop's YouTube channel (https, youtube.com / youtu.be).
             *
             * @var string|null
             */
            'youtube_url' => $this->resource['social']['youtube_url'],
            /**
             * The shop's TikTok profile (https, tiktok.com).
             *
             * @var string|null
             */
            'tiktok_url' => $this->resource['social']['tiktok_url'],
            /**
             * What invoices print while a name is unset (the brand name).
             *
             * @var array{name_en: string, name_bn: string}
             */
            'default_names' => $this->resource['default_names'],
            /**
             * The hotline order messages use while none is saved here (env `STORE_HOTLINE`).
             *
             * @var string|null
             */
            'hotline_default' => $this->resource['hotline_default'],
            /**
             * Fields of this section an invoice still prints as "[placeholder]".
             *
             * @var list<string>
             */
            'placeholders' => $this->resource['placeholders'],
        ];
    }
}
