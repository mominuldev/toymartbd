<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Admin;

use App\Domain\Catalog\Actions\AttachLibraryVideo;
use App\Domain\Catalog\Actions\AttachProductVideo;
use App\Domain\Catalog\Actions\RemoveProductVideo;
use App\Domain\Catalog\Models\Product;
use App\Http\Controllers\Api\V1\ApiController;
use App\Http\Requests\Admin\Product\StoreProductVideoRequest;
use App\Http\Resources\Admin\ProductVideoResource;
use Dedoc\Scramble\Attributes\Response as OpenApiResponse;

/**
 * A product's uploaded video. A video link (`video_url`) travels in the product document; when both
 * are set the product page plays the uploaded file.
 */
final class ProductVideoController extends ApiController
{
    /** `POST /products/{product}/video` — attach or replace, with a `file` or a library `media_id`; needs catalog.update. */
    #[OpenApiResponse(422, 'Not an MP4 or WebM video by content, or over 50 MB (`validation-error` on `file`)')]
    public function store(StoreProductVideoRequest $request, Product $product, AttachProductVideo $attach, AttachLibraryVideo $attachLibrary): ProductVideoResource
    {
        $mediaId = $request->mediaId();

        if ($mediaId !== null) {
            return new ProductVideoResource($attachLibrary->handle($product, $mediaId));
        }

        $file = $request->upload();

        return new ProductVideoResource($attach->handle($product, $file->getRealPath() ?: $file->getPathname(), $file->getClientOriginalName()));
    }

    /** `DELETE /products/{product}/video` — detach the upload (idempotent); needs catalog.update. */
    public function destroy(Product $product, RemoveProductVideo $remove): ProductVideoResource
    {
        $this->authorize('update', $product);

        return new ProductVideoResource($remove->handle($product));
    }
}
