<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Services;

use App\Domain\Catalog\Media\Enums\MediaOrigin;
use App\Domain\Catalog\Media\Models\Media;
use App\Domain\Catalog\Media\Services\MediaUsages;
use Illuminate\Validation\ValidationException;

/**
 * The library file behind a product image: which one may become an image, and what happens to one
 * the product stops showing. Both lock the media row, inside the caller's transaction.
 */
final readonly class ProductImageMedia
{
    public function __construct(private MediaUsages $usages) {}

    /** @throws ValidationException on `$field` */
    public function usable(int $mediaId, string $field): Media
    {
        $media = Media::query()->lockForUpdate()->find($mediaId);

        if ($media === null) {
            throw ValidationException::withMessages([$field => (string) __('validation.exists', ['attribute' => 'media id'])]);
        }

        if (! $media->isImage()) {
            throw ValidationException::withMessages([$field => (string) __('media.attach.not_image')]);
        }

        // A gallery image is cropped, sent to Google Merchant and Meta feeds, and shown
        // through renditions — all raster. SVG stays in the library for content blocks.
        if ($media->isVector()) {
            throw ValidationException::withMessages([$field => (string) __('media.attach.svg')]);
        }

        return $media;
    }

    /**
     * A product-origin file (uploaded through the product form) goes with its last usage, as before
     * the library existed; a library file stays, as Unused (docs/api/media-library.md, decision 10).
     * Call it after the image row was changed or deleted.
     *
     * @return string|null the base to delete after commit, or null to keep the files
     */
    public function release(int $mediaId): ?string
    {
        $media = Media::query()->lockForUpdate()->find($mediaId);

        if ($media === null || $media->origin !== MediaOrigin::Product || $this->usages->isUsed($media->id)) {
            return null;
        }

        $base = $media->base_path;
        $media->delete();

        return $base;
    }
}
