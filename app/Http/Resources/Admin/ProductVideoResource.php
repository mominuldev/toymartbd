<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Catalog\Models\Product;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A product's uploaded video — the same value as `Product.video_file`, returned by the video
 * endpoints so the form updates it without reloading the document.
 *
 * @property Product $resource
 */
#[SchemaName('ProductVideo')]
final class ProductVideoResource extends ApiResource
{
    /**
     * @return array{video_file: array{url: string, name: string, size_bytes: int}|null}
     */
    public function toArray(Request $request): array
    {
        return ['video_file' => self::file($this->resource)];
    }

    /** @return array{url: string, name: string, size_bytes: int}|null */
    public static function file(Product $product): ?array
    {
        return $product->videoFile();
    }
}
