<?php

declare(strict_types=1);

namespace App\Domain\Customer\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * A signed-out shopper's wishlist (storefront spec §A22). Found by its own opaque token — the
 * Next.js server keeps it in an httpOnly cookie and forwards it as `X-Wishlist-Token` — never by
 * the cart token (DATABASE-DESIGN §3.3 explains why). Only the token's SHA-256 is stored.
 *
 * The token stops working {@see LIFETIME_DAYS} after the last save or remove; the prune command
 * deletes such lists. Signing in merges the list into `wishlist_items` and deletes it.
 *
 * @property int $id
 * @property string $token_hash
 * @property Carbon $expires_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
final class GuestWishlist extends Model
{
    /** Sliding lifetime: days after the last save or remove. */
    public const int LIFETIME_DAYS = 60;

    /** The plain token: 40 letters and digits. */
    public const int TOKEN_LENGTH = 40;

    /** @var list<string> */
    protected $fillable = ['token_hash', 'expires_at'];

    /** Set on a list created by this request; the plain token exists only then. */
    public ?string $plainToken = null;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['expires_at' => 'datetime'];
    }

    /** @return HasMany<GuestWishlistItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(GuestWishlistItem::class);
    }

    public static function newToken(): string
    {
        return Str::random(self::TOKEN_LENGTH);
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The live list for a token. A malformed, unknown or expired token matches nothing, so the
     * answer never says which tokens exist.
     *
     * @return Builder<self>
     */
    public static function forToken(?string $token): Builder
    {
        $query = self::query()->where('expires_at', '>', now());

        return is_string($token) && preg_match('/^[A-Za-z0-9]{'.self::TOKEN_LENGTH.'}$/', $token) === 1
            ? $query->where('token_hash', self::hashToken($token))
            : $query->whereRaw('1 = 0');
    }

    public function extendLifetime(): void
    {
        $this->expires_at = now()->addDays(self::LIFETIME_DAYS);
    }
}
