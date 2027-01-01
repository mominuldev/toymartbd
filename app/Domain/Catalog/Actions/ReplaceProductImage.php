<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Jobs\DeleteMediaFiles;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\ProductImageMedia;
use App\Domain\Catalog\Services\ProductImageMediaMirror;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Put a library image in the place of a product image: same row, position, primary flag and
 * variant. The alt text is the library file's own; a language it lacks takes the old image's. The
 * old file is let go as on a delete.
 */
final readonly class ReplaceProductImage
{
    public function __construct(private ProductImageMedia $media, private ProductImageMediaMirror $mirror) {}

    /** @throws ValidationException on `replaced_images` */
    public function handle(ProductImage $image, int $mediaId): ProductImage
    {
        return DB::transaction(function () use ($image, $mediaId): ProductImage {
            // Lock order: product, image, then media — as every product-image write.
            $product = Product::query()->lockForUpdate()->findOrFail($image->product_id);
            $image = ProductImage::query()->lockForUpdate()->findOrFail($image->id);

            if ($image->media_id === $mediaId) {
                return $image;
            }

            $media = $this->media->usable($mediaId, 'replaced_images');

            if (ProductImage::query()->where('product_id', $product->id)->where('media_id', $media->id)->exists()) {
                throw ValidationException::withMessages(['replaced_images' => (string) __('media.attach.already_attached')]);
            }

            $media->alt_text ??= $image->alt_text;
            $media->alt_text_bn ??= $image->alt_text_bn;
            $altChanged = $media->isDirty();
            $media->save();

            $oldPath = $image->path;
            $oldMediaId = $image->media_id;
            $image->media_id = $media->id;
            $image->save();
            $this->mirror->sync($media, revalidate: $altChanged);

            $release = $oldMediaId !== null ? $this->media->release($oldMediaId) : $oldPath;
            if ($release !== null && $release !== '') {
                DeleteMediaFiles::dispatch($release);
            }

            ProductChanged::dispatch($product->id, $product->slug);

            return $image->refresh();
        });
    }
}
