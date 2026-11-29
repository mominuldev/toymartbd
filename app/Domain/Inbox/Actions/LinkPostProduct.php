<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Actions;

use App\Domain\Inbox\DTOs\CommentPostData;
use App\Domain\Inbox\Models\InboxPost;
use App\Domain\Inbox\Support\CaptionProduct;
use Illuminate\Support\Facades\DB;

/**
 * Links a Page post to the product it shows (F6). Two use cases:
 *
 *  - {@see self::fromCaption()}: the caption Graph returned is stored once and a SKU or slug in it links
 *    the product ({@see CaptionProduct}), unless staff already chose one;
 *  - {@see self::byStaff()}: "Fix product" (inbox.reply) — staff set or clear it; it wins from then on.
 */
final readonly class LinkPostProduct
{
    public function fromCaption(int $postId, CommentPostData $data): void
    {
        DB::transaction(function () use ($postId, $data): void {
            /** @var InboxPost|null $post */
            $post = InboxPost::query()->lockForUpdate()->find($postId);
            if ($post === null || $post->fetched_at !== null) {
                return;
            }
            $post->caption = $data->caption === null ? null : mb_substr($data->caption, 0, InboxPost::MAX_CAPTION);
            $post->permalink ??= $data->permalink === null ? null : mb_substr($data->permalink, 0, 500);
            $post->fetched_at = now();
            if ($post->product_source !== 'staff') {
                $product = CaptionProduct::find($data->caption);
                $post->product_id = $product?->id;
                $post->product_source = $product === null ? null : 'caption';
            }
            $post->save();
        });
    }

    public function byStaff(InboxPost $post, ?int $productId, ?int $userId): InboxPost
    {
        return DB::transaction(function () use ($post, $productId, $userId): InboxPost {
            /** @var InboxPost $locked */
            $locked = InboxPost::query()->lockForUpdate()->findOrFail($post->id);
            $locked->product_id = $productId;
            $locked->product_source = 'staff';
            $locked->product_set_by = $userId;
            $locked->save();

            return $locked->load('product');
        });
    }
}
