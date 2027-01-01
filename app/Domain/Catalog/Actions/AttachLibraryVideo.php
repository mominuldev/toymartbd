<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Jobs\DeleteProductVideo;
use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Use a media-library video as the product's video. The product references the media row, so nothing
 * is copied and a Replace in the library updates the product. A video uploaded on the product before
 * is deleted after commit.
 */
final class AttachLibraryVideo
{
    /** @throws ValidationException on `media_id` */
    public function handle(Product $product, int $mediaId): Product
    {
        return DB::transaction(static function () use ($product, $mediaId): Product {
            // Lock order: product, then media — the same order as the product-image writes.
            $product = Product::query()->lockForUpdate()->findOrFail($product->id);
            $media = Media::query()->lockForUpdate()->find($mediaId);

            if ($media === null) {
                throw ValidationException::withMessages(['media_id' => (string) __('validation.exists', ['attribute' => 'media id'])]);
            }
            if (! $media->isVideo()) {
                throw ValidationException::withMessages(['media_id' => (string) __('media.attach.not_video')]);
            }

            $previous = $product->video_path;
            $product->forceFill(['video_media_id' => $media->id, 'video_path' => null, 'video_name' => null, 'video_size' => null])->save();

            if ($previous !== null) {
                DeleteProductVideo::dispatch($previous);
            }
            ProductChanged::dispatch($product->id, $product->slug);

            return $product;
        });
    }
}
