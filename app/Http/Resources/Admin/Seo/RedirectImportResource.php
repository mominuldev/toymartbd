<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin\Seo;

use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A redirect CSV import that saved every row. `errors` is always empty here (a file with a bad
 * row is a 422 `validation-error` problem); it stays in the shape for existing clients.
 *
 * @property array{created: int, updated: int, errors: list<array{line: int, field: string, message: string}>} $resource
 */
#[SchemaName('RedirectImport')]
final class RedirectImportResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            /** @var int */
            'created' => $this->resource['created'],
            /** @var int */
            'updated' => $this->resource['updated'],
            /** @var list<array{line: int, field: string, message: string}> */
            'errors' => $this->resource['errors'],
        ];
    }
}
