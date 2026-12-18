<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * One order update in one language, as a Messenger utility template on the Page.
 *
 * @property array{key: string, locale: string, meta_name: string, status: string, error: ?string, synced_at: ?string} $resource
 */
#[SchemaName('MessengerTemplateRow')]
final class MessengerTemplateRowResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var string The order update, e.g. `order.shipped`. */
            'key' => $r['key'],
            /** @var 'en'|'bn' */
            'locale' => $r['locale'],
            /** @var string The template's name on the Page (WhatsApp name + body hash). */
            'meta_name' => $r['meta_name'],
            /**
             * Only `approved` is sent. `not_synced`: this copy has never been sent to the Page.
             *
             * @var 'not_synced'|'draft'|'submitted'|'approved'|'rejected'|'paused'|'disabled'
             */
            'status' => $r['status'],
            /** @var string|null What Meta said, when it refused. */
            'error' => $r['error'],
            /** @var string|null ISO 8601 */
            'synced_at' => $r['synced_at'],
        ];
    }
}
