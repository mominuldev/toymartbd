<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Seo;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A sitemap submission: `submitted` in demo mode (simulated), `success`, or `error` with a fixed,
 * translated `message` and the `reason` code (`auth_failed`, `no_access`, `provider_error`,
 * `unreachable`; null unless `error`).
 *
 * @property array{status: 'success'|'submitted'|'error', message: string, reason: ?string, submitted_at: string} $resource
 */
#[SchemaName('SearchConsoleSitemapSubmission')]
final class SearchConsoleSitemapSubmissionResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var 'success'|'submitted'|'error' */
            'status' => $this->resource['status'],
            /** @var string */
            'message' => $this->resource['message'],
            /** @var string|null */
            'reason' => $this->resource['reason'],
            /** @var string */
            'submitted_at' => $this->resource['submitted_at'],
        ];
    }
}
