<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\DTOs\ProductData;
use App\Domain\Catalog\DTOs\ProductWriteContext;
use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductImage;
use App\Domain\Catalog\Services\ProductWriter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Replace a product's document, variant matrix included (P4-CAT-03). Existing
 * variants keep their ids, SKUs and prices unless a row changes them; removing an
 * option value archives the variants that used it; adding one creates the new
 * combinations. The slug changes only when one is given — a rename never moves the
 * URL. Images and the video the form
 * removed, replaced or moved change in the same transaction, before the document's own rules run
 * (a removed image no longer needs alt text); a refused save changes none. ProductChanged fires after commit, and only when something changed.
 */
final readonly class UpdateProduct
{
    public function __construct(
        private ProductWriter $writer,
        private DeleteProductImage $deleteImage,
        private ReplaceProductImage $replaceImage,
        private AttachLibraryVideo $attachVideo,
        private RemoveProductVideo $removeVideo,
        private ReorderProductImages $reorderImages,
    ) {}

    /** @throws ValidationException */
    public function handle(Product $product, ProductData $data, ?ProductWriteContext $context = null): Product
    {
        try {
            return DB::transaction(function () use ($product, $data, $context): Product {
                $product = Product::query()->lockForUpdate()->findOrFail($product->id);
                $previousSlug = $product->slug;

                $this->writeMedia($product, $data);

                if (! $this->writer->write($product, $data, $context ?? new ProductWriteContext, isNew: false)) {
                    return $product;
                }

                ProductChanged::dispatch(
                    $product->id,
                    $product->slug,
                    $product->slug !== $previousSlug ? $previousSlug : null,
                );

                return $product;
            });
        } catch (UniqueConstraintViolationException $e) {
            throw CreateProduct::uniqueViolation($e);
        }
    }

    private function writeMedia(Product $product, ProductData $data): void
    {
        if ($data->removedImageIds === [] && $data->replacedImages === [] && $data->videoMediaId === null && ! $data->removeVideo && $data->imageOrder === null) {
            return;
        }

        $images = ProductImage::query()->where('product_id', $product->id)->orderBy('id')->get()->keyBy('id');

        foreach ($images->only($data->removedImageIds) as $image) {
            $this->deleteImage->handle($image);
        }

        foreach ($images->except($data->removedImageIds)->only(array_keys($data->replacedImages)) as $image) {
            $this->replaceImage->handle($image, $data->replacedImages[$image->id]);
        }

        if ($data->videoMediaId !== null) {
            $this->attachVideo->handle($product, $data->videoMediaId);
        } elseif ($data->removeVideo) {
            $this->removeVideo->handle($product);
        }

        if ($data->imageOrder !== null) {
            /** @var list<int> $current */
            $current = ProductImage::query()->where('product_id', $product->id)->orderBy('position')->orderBy('id')->pluck('id')->all();
            $known = array_values(array_intersect($data->imageOrder, $current));
            $this->reorderImages->handle($product, [...$known, ...array_values(array_diff($current, $known))], $data->videoPosition);
        }

        $product->refresh(); // the actions above wrote the row through models of their own
    }
}
