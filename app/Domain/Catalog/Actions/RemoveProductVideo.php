<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Jobs\DeleteProductVideo;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;

/**
 * Detach a product's uploaded video (idempotent); the file is deleted after commit,
 * unless it is the media library's. A video link stays.
 */
final class RemoveProductVideo
{
    public function handle(Product $product): Product
    {
        return DB::transaction(function () use ($product): Product {
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $key = $product->video_path;

            if ($key === null && $product->video_media_id === null) {
                return $product;
            }

            $product->forceFill(['video_path' => null, 'video_name' => null, 'video_size' => null, 'video_media_id' => null, 'video_position' => null])->save();

            if ($key !== null) {
                DeleteProductVideo::dispatch($key);
            }
            ProductChanged::dispatch($product->id, $product->slug);

            return $product;
        });
    }
}
