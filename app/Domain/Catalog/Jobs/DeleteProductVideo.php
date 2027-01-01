<?php

declare(strict_types=1);

namespace App\Domain\Catalog\Jobs;

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Services\MediaUrls;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;

/**
 * Remove a replaced or detached product video from the media disk, after commit (rule 4). Skips a
 * file a product still points at: a duplicated product shares its source's video.
 */
final class DeleteProductVideo implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public const string PREFIX = 'products/videos/';

    public int $tries = 3;

    public function __construct(public readonly string $key)
    {
        $this->afterCommit();
        $queue = config('media.queue');
        $this->onQueue(is_string($queue) ? $queue : 'media');
    }

    public function handle(): void
    {
        if (! str_starts_with($this->key, self::PREFIX) || str_contains($this->key, '..')) {
            return;
        }

        if (Product::withTrashed()->where('video_path', $this->key)->exists()) {
            return;
        }

        Storage::disk(MediaUrls::disk())->delete($this->key);
    }
}
