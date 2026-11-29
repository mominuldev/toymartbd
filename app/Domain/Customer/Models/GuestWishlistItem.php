<?php

declare(strict_types=1);

namespace App\Domain\Customer\Models;

use App\Domain\Catalog\Models\Product;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A toy on a guest wishlist. Like {@see WishlistItem} it holds no price or stock — both are read
 * live from the catalog.
 *
 * @property int $id
 * @property int $guest_wishlist_id
 * @property int $product_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Product|null $product
 */
final class GuestWishlistItem extends Model
{
    /** @var list<string> */
    protected $fillable = ['guest_wishlist_id', 'product_id'];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['guest_wishlist_id' => 'integer', 'product_id' => 'integer'];
    }

    /** @return BelongsTo<GuestWishlist, $this> */
    public function wishlist(): BelongsTo
    {
        return $this->belongsTo(GuestWishlist::class, 'guest_wishlist_id');
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
