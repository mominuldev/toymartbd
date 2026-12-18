<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * What "Sync to Messenger" did: one count per template and language.
 *
 * @property array{templates: int, approved: int, pending: int, rejected: int, failed: int, problems: list<array{key: string, locale: string, error: string}>} $resource
 */
#[SchemaName('MessengerTemplateSync')]
final class MessengerTemplateSyncResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $r = $this->resource;

        return [
            /** @var int Order updates × languages looked at. */
            'templates' => $r['templates'],
            /** @var int Approved on the Page: these will be sent. */
            'approved' => $r['approved'],
            /** @var int Still with Meta. */
            'pending' => $r['pending'],
            /** @var int Rejected, paused or disabled by Meta. */
            'rejected' => $r['rejected'],
            /** @var int Meta refused to create it (see `problems`). */
            'failed' => $r['failed'],
            /** @var list<array{key: string, locale: 'en'|'bn', error: string}> Up to 50 that are not approved, and why. */
            'problems' => $r['problems'],
        ];
    }
}
