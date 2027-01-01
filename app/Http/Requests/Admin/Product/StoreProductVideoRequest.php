<?php

declare(strict_types=1);

namespace App\Http\Requests\Admin\Product;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\ProductVideoFiles;
use App\Http\Requests\ApiFormRequest;
use Illuminate\Http\UploadedFile;
use LogicException;

/**
 * `POST /products/{product}/video` — `multipart/form-data` with `file`: an MP4 or WebM video
 * (by content, ≤ 50 MB); or `media_id`, a video of the media library. Replaces any previous one. Needs catalog.update.
 */
final class StoreProductVideoRequest extends ApiFormRequest
{
    public function authorize(): bool
    {
        $product = $this->route('product');

        return $product instanceof Product && ($this->user()?->can('update', $product) ?? false);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** MP4 or WebM, at most 50 MB. The type is checked by content in AttachProductVideo. */
            'file' => ['required_without:media_id', 'prohibits:media_id', 'file', 'max:'.intdiv(ProductVideoFiles::maxBytes(), 1024)],
            'media_id' => ['nullable', 'integer'],
        ];
    }

    /** The library video, or null when a file was sent. */
    public function mediaId(): ?int
    {
        return $this->filled('media_id') ? $this->integer('media_id') : null;
    }

    public function upload(): UploadedFile
    {
        $file = $this->file('file');

        return $file instanceof UploadedFile ? $file : throw new LogicException('Validated file missing.');
    }
}
