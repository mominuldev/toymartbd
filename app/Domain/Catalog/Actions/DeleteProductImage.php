<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Jobs\DeleteMediaFiles;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\ProductImageMedia;
use Illuminate\Support\Facades\DB;

/**
 * Delete a product image. Positions close up; if it was the primary, the first
 * remaining image becomes primary. Its files are removed by a queued job after
 * commit (rule 4), and only when no other image row shares them.
 */
final readonly class DeleteProductImage
{
    public function __construct(private ProductImageMedia $media) {}

    public function handle(ProductImage $image): void
    {
        DB::transaction(function () use ($image): void {
            $product = Product::query()->lockForUpdate()->findOrFail($image->product_id);
            $image = ProductImage::query()->lockForUpdate()->find($image->id);

            if ($image === null) {
                return;
            }

            $path = $image->path;
            $mediaId = $image->media_id;
            $wasPrimary = $image->is_primary;

            // The video keeps its place between the images that stay.
            $before = ProductImage::query()->where('product_id', $product->id)
                ->where(static fn ($q) => $q->where('position', '<', $image->position)->orWhere(static fn ($q) => $q->where('position', $image->position)->where('id', '<', $image->id)))
                ->count();
            if ($product->video_position !== null && $before < $product->video_position) {
                $product->video_position--;
                $product->save();
            }

            $image->delete();

            if ($mediaId !== null) {
                $path = $this->media->release($mediaId);
            }

            $remaining = ProductImage::query()->where('product_id', $product->id)->orderBy('position')->orderBy('id')->get();

            foreach ($remaining as $position => $other) {
                $other->position = $position;

                if ($wasPrimary && $position === 0) {
                    $other->is_primary = true;
                }

                $other->save();
            }

            if ($path !== null && $path !== '') {
                DeleteMediaFiles::dispatch($path);
            }

            ProductChanged::dispatch($product->id, $product->slug);
        });
    }
}
