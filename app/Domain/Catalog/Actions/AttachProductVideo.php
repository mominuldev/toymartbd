<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Actions;

use App\Domain\Catalog\Events\ProductChanged;
use App\Domain\Catalog\Jobs\DeleteProductVideo;
use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\MediaUrls;
use App\Domain\Catalog\Services\ProductVideoFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Attach (or replace) a product's uploaded video. The file is checked and written to the public
 * media disk under a random key before the transaction (rule 4); one short transaction points the
 * product at it; the replaced file is deleted after commit.
 */
final readonly class AttachProductVideo
{
    public function __construct(private ProductVideoFiles $files) {}

    /** @throws ValidationException */
    public function handle(Product $product, string $uploadedPath, string $clientName): Product
    {
        ['extension' => $extension, 'size' => $size] = $this->files->inspect($uploadedPath);

        $key = DeleteProductVideo::PREFIX."{$product->id}/".Str::lower((string) Str::ulid()).'.'.$extension;
        $disk = Storage::disk(MediaUrls::disk());
        $stream = fopen($uploadedPath, 'rb');
        $stored = $stream !== false && $disk->put($key, $stream);
        if (is_resource($stream)) {
            fclose($stream);
        }
        if (! $stored) {
            throw new RuntimeException('The product video could not be written to the media disk.');
        }

        try {
            return DB::transaction(function () use ($product, $key, $clientName, $extension, $size): Product {
                $product = Product::query()->lockForUpdate()->findOrFail($product->id);
                $previous = $product->video_path;

                $product->forceFill([
                    'video_media_id' => null,
                    'video_path' => $key,
                    'video_name' => ProductVideoFiles::displayName($clientName, $extension),
                    'video_size' => $size,
                ])->save();

                if ($previous !== null) {
                    DeleteProductVideo::dispatch($previous);
                }
                ProductChanged::dispatch($product->id, $product->slug);

                return $product;
            });
        } catch (Throwable $e) {
            $disk->delete($key);

            throw $e;
        }
    }
}
