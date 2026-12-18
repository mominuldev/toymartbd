<?php

declare(strict_types=1);

namespace App\Domain\Inbox\Models;

use App\Domain\Catalog\Models\Product;
use App\Domain\Inbox\Enums\CommentPlatform;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A Facebook Page post or an Instagram media item (`platform`) that received a comment (F6). `product_id` is read from a SKU or slug in the
 * caption (`product_source = caption`) or set by staff with "Fix product" (`staff`); the comment rules'
 * {post_product} / {post_link} blanks and the private reply's product card come from it.
 *
 * @property int $id
 * @property string $external_id
 * @property CommentPlatform $platform
 * @property string|null $caption
 * @property string|null $permalink
 * @property int|null $product_id
 * @property string|null $product_source
 * @property int|null $product_set_by
 * @property Carbon|null $fetched_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product|null $product
 */
#[Table(name: 'inbox_posts')]
final class InboxPost extends Model
{
    public const int MAX_CAPTION = 500;

    protected $attributes = ['platform' => 'facebook'];

    /** @var list<string> */
    protected $fillable = ['external_id', 'platform', 'caption', 'permalink', 'product_id', 'product_source', 'product_set_by', 'fetched_at'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['platform' => CommentPlatform::class, 'product_id' => 'integer', 'product_set_by' => 'integer', 'fetched_at' => 'datetime'];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /** @return HasMany<InboxComment, $this> */
    public function comments(): HasMany
    {
        return $this->hasMany(InboxComment::class, 'post_id');
    }
}
