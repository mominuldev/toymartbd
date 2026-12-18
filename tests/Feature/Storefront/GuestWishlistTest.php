<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\Product;
use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Customer\Actions\MergeGuestWishlist;
use App\Domain\Customer\Actions\PruneGuestWishlists;
use App\Domain\Customer\Models\Customer;
use App\Domain\Customer\Models\GuestWishlist;
use App\Domain\Customer\Models\GuestWishlistItem;
use App\Domain\Customer\Models\WishlistItem;
use Tests\Feature\Cart\CartTestKit;
use Tests\Feature\Storefront\Account\AccountTestKit;

/*
 * Guest wishlist (storefront spec §A22, docs/api/wishlist.md): saving without signing in, found
 * by its own opaque token, never another visitor's list, merged into `wishlist_items` at sign-in
 * (idempotent, de-duplicated, capped), pruned after its sliding expiry.
 */

const GW_HEADER = 'X-Wishlist-Token';
const GW_PHONE = '01712345678';
const GW_PASSWORD = 'rainbow-blocks-42';

beforeEach(function (): void {
    $this->token = CartTestKit::storefrontToken();
});

function gw(?string $wishlistToken = null): Illuminate\Foundation\Testing\TestCase
{
    // Headers persist between requests in one test: start clean every time.
    $test = test()->flushHeaders()->withToken(test()->token);

    return $wishlistToken === null ? $test : $test->withHeaders([GW_HEADER => $wishlistToken]);
}

/** Start a guest list with one toy; returns its token. */
function gwStart(int $productId): string
{
    app('auth')->forgetGuards();

    return gw()->postJson('/api/v1/storefront/wishlist', ['product_id' => $productId])->assertCreated()->json('token');
}

function gwSignIn(string $wishlistToken): Illuminate\Testing\TestResponse
{
    app('auth')->forgetGuards();

    return test()->flushHeaders()->withToken(test()->token)->withHeaders([GW_HEADER => $wishlistToken])
        ->postJson('/api/v1/storefront/auth/password', ['phone' => GW_PHONE, 'password' => GW_PASSWORD]);
}

/** @return Illuminate\Support\Collection<int, int> product ids */
function gwFillerProducts(int $count): Illuminate\Support\Collection
{
    return Product::factory()->withoutVariants()->count($count)->create()->pluck('id');
}

function gwCustomer(): Customer
{
    $customer = Customer::factory()->create(['name' => 'সাদিয়া ইসলাম', 'phone' => '+8801712345678']);
    $customer->password = GW_PASSWORD;
    $customer->password_set_at = now();
    $customer->phone_verified_at = now();
    $customer->save();

    return $customer;
}

it('needs the storefront server token', function (): void {
    $this->getJson('/api/v1/storefront/wishlist')->assertUnauthorized();
    $this->postJson('/api/v1/storefront/wishlist', ['product_id' => 1])->assertUnauthorized();

    // A customer's own token is not the storefront server's.
    $bearer = AccountTestKit::tokenFor(Customer::factory()->create(['phone' => '+8801812345678']));
    $this->withToken($bearer)->postJson('/api/v1/storefront/wishlist', ['product_id' => 1])->assertForbidden();
});

it('saves without signing in, starting a list with its own token, and reads cards live', function (): void {
    $variant = CartTestKit::variant('1250.00', 0);
    $productId = $variant->product_id;

    $response = gw()->postJson('/api/v1/storefront/wishlist', ['product_id' => $productId])->assertCreated()
        ->assertJsonPath('item_count', 1)
        ->assertJsonPath('items.0.product_id', $productId)
        ->assertJsonPath('items.0.available', true)
        ->assertJsonPath('items.0.product.in_stock', false);
    $token = $response->json('token');
    expect($token)->toBeString()->toHaveLength(GuestWishlist::TOKEN_LENGTH);

    // Only the hash is stored.
    $list = GuestWishlist::query()->sole();
    expect($list->token_hash)->toBe(hash('sha256', $token))
        ->and(json_encode($list->getAttributes()))->not->toContain($token);

    // Saving again is a no-op (200), and the token is never a new one.
    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => $productId])->assertOk()
        ->assertJsonPath('token', $token)->assertJsonPath('item_count', 1);
    expect(GuestWishlistItem::query()->count())->toBe(1);

    ProductVariant::query()->whereKey($variant->id)->update(['price' => '990.00']);
    CartTestKit::stock($variant, 4);

    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist')->assertOk()
        ->assertJsonPath('items.0.product.price', '990.00')
        ->assertJsonPath('items.0.product.in_stock', true);

    app('auth')->forgetGuards();
    gw($token)->deleteJson("/api/v1/storefront/wishlist/{$productId}")->assertNoContent();
    app('auth')->forgetGuards();
    gw($token)->deleteJson("/api/v1/storefront/wishlist/{$productId}")->assertNoContent();
    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist')->assertOk()->assertJsonPath('item_count', 0)->assertJsonCount(0, 'items');
});

it('refuses unpublished products, and an unknown, malformed or expired token', function (): void {
    $product = CartTestKit::variant()->product;
    $token = gwStart($product->id);

    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => 999999])->assertUnprocessable();

    // Unpublished: cannot be newly saved, and one already saved shows as unavailable with no card.
    $product->forceFill(['published_at' => null])->save();
    app('auth')->forgetGuards();
    gw()->postJson('/api/v1/storefront/wishlist', ['product_id' => $product->id])->assertUnprocessable();
    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist')->assertOk()
        ->assertJsonPath('items.0.available', false)->assertJsonPath('items.0.product', null);
    $product->forceFill(['published_at' => now()->subDay()])->save();

    foreach (['', 'not-a-token', str_repeat('a', 40)] as $bad) {
        app('auth')->forgetGuards();
        gw($bad === '' ? null : $bad)->getJson('/api/v1/storefront/wishlist')->assertNotFound()
            ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/not-found');
        if ($bad !== '') {
            app('auth')->forgetGuards();
            // An unknown token never silently starts a new list.
            gw($bad)->postJson('/api/v1/storefront/wishlist', ['product_id' => $product->id])->assertNotFound();
            app('auth')->forgetGuards();
            gw($bad)->deleteJson("/api/v1/storefront/wishlist/{$product->id}")->assertNotFound();
        }
    }
    expect(GuestWishlist::query()->count())->toBe(1);

    $this->travel(GuestWishlist::LIFETIME_DAYS + 1)->days();
    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist')->assertNotFound();
});

it('answers an unlisted query parameter with a 400 (rule 16)', function (): void {
    $token = gwStart(CartTestKit::variant()->product_id);

    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist?sort=price')->assertStatus(400)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/bad-request');
    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist?locale=en')->assertOk();
});

it('never shows or changes another visitor\'s list', function (): void {
    $mine = CartTestKit::variant()->product_id;
    $theirs = CartTestKit::variant()->product_id;
    $myToken = gwStart($mine);
    $theirToken = gwStart($theirs);
    expect($myToken)->not->toBe($theirToken);

    app('auth')->forgetGuards();
    gw($myToken)->getJson('/api/v1/storefront/wishlist')->assertOk()
        ->assertJsonPath('item_count', 1)->assertJsonPath('items.0.product_id', $mine);

    // Removing their toy with my token touches only my list.
    app('auth')->forgetGuards();
    gw($myToken)->deleteJson("/api/v1/storefront/wishlist/{$theirs}")->assertNoContent();
    app('auth')->forgetGuards();
    gw($theirToken)->getJson('/api/v1/storefront/wishlist')->assertOk()
        ->assertJsonPath('item_count', 1)->assertJsonPath('items.0.product_id', $theirs);

    // The guest list never shows up on an account, nor an account's list on a guest token.
    $customer = Customer::factory()->create(['phone' => '+8801912345678']);
    WishlistItem::query()->create(['customer_id' => $customer->id, 'product_id' => $theirs]);
    app('auth')->forgetGuards();
    gw($myToken)->getJson('/api/v1/storefront/wishlist')->assertJsonPath('item_count', 1);
});

it('caps a guest list like the account list', function (): void {
    $first = CartTestKit::variant()->product_id;
    $token = gwStart($first);
    $list = GuestWishlist::query()->sole();
    GuestWishlistItem::query()->insert(gwFillerProducts(WishlistItem::MAX_ITEMS - 1)
        ->map(fn (int $id): array => ['guest_wishlist_id' => $list->id, 'product_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());

    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => CartTestKit::variant()->product_id])->assertUnprocessable()
        ->assertJsonPath('errors.0.field', 'product_id');
    // Re-saving one already on a full list is still a no-op.
    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => $first])->assertOk();
    expect(GuestWishlistItem::query()->count())->toBe(WishlistItem::MAX_ITEMS);
});

it('merges the guest list into the account at sign-in: de-duplicated, idempotent, token spent', function (): void {
    $customer = gwCustomer();
    $both = CartTestKit::variant()->product_id;
    $guestOnly = CartTestKit::variant()->product_id;
    WishlistItem::query()->create(['customer_id' => $customer->id, 'product_id' => $both]);

    $token = gwStart($both);
    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => $guestOnly])->assertOk();

    gwSignIn($token)->assertOk()
        ->assertJsonPath('wishlist.merged', 1)
        ->assertJsonPath('wishlist.item_count', 2);

    expect(WishlistItem::query()->where('customer_id', $customer->id)->pluck('product_id')->sort()->values()->all())
        ->toBe(collect([$both, $guestOnly])->sort()->values()->all())
        ->and(GuestWishlist::query()->count())->toBe(0)
        ->and(GuestWishlistItem::query()->count())->toBe(0);

    // A retried sign-in with the same (now spent) token merges nothing twice.
    gwSignIn($token)->assertOk()->assertJsonPath('wishlist.merged', 0)->assertJsonPath('wishlist.item_count', 2);
    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist')->assertNotFound();

    // Without the header the session carries no wishlist block.
    app('auth')->forgetGuards();
    $this->flushHeaders()->withToken($this->token)->postJson('/api/v1/storefront/auth/password', ['phone' => GW_PHONE, 'password' => GW_PASSWORD])
        ->assertOk()->assertJsonPath('wishlist', null);
});

it('merges on an SMS-code sign-in too', function (): void {
    $sms = AccountTestKit::fakeSms();
    $product = CartTestKit::variant()->product_id;
    $token = gwStart($product);

    app('auth')->forgetGuards();
    $this->withToken($this->token)->postJson('/api/v1/storefront/auth/otp', ['phone' => GW_PHONE])->assertStatus(202);
    app('auth')->forgetGuards();
    $this->withToken($this->token)->withHeaders([GW_HEADER => $token])
        ->postJson('/api/v1/storefront/auth/otp/verify', ['phone' => GW_PHONE, 'code' => $sms->lastCode()])
        ->assertOk()->assertJsonPath('wishlist.merged', 1)->assertJsonPath('wishlist.item_count', 1);

    $customer = Customer::query()->where('phone', '+8801712345678')->sole();
    expect(WishlistItem::query()->where('customer_id', $customer->id)->value('product_id'))->toBe($product);
});

it('keeps the account list within its cap on merge, newest guest saves first', function (): void {
    $customer = gwCustomer();
    $older = CartTestKit::variant()->product_id;
    $newer = CartTestKit::variant()->product_id;
    $token = gwStart($older);
    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => $newer])->assertOk();

    // One slot left on the account list.
    WishlistItem::query()->insert(gwFillerProducts(WishlistItem::MAX_ITEMS - 1)
        ->map(fn (int $id): array => ['customer_id' => $customer->id, 'product_id' => $id, 'created_at' => now(), 'updated_at' => now()])->all());

    $merge = app(MergeGuestWishlist::class)->handle($token, $customer->id);

    expect($merge->merged)->toBe(1)
        ->and($merge->itemCount)->toBe(WishlistItem::MAX_ITEMS)
        ->and(WishlistItem::query()->where('customer_id', $customer->id)->where('product_id', $newer)->exists())->toBeTrue()
        ->and(WishlistItem::query()->where('customer_id', $customer->id)->where('product_id', $older)->exists())->toBeFalse()
        ->and(GuestWishlist::query()->count())->toBe(0);
});

it('prunes guest lists past their sliding expiry, bounded per run', function (): void {
    $product = CartTestKit::variant()->product_id;
    $kept = gwStart($product);
    $stale = GuestWishlist::query()->create(['token_hash' => hash('sha256', 'stale'), 'expires_at' => now()->subDay()]);
    GuestWishlistItem::query()->create(['guest_wishlist_id' => $stale->id, 'product_id' => $product]);
    GuestWishlist::query()->create(['token_hash' => hash('sha256', 'stale-2'), 'expires_at' => now()->subDays(2)]);
    GuestWishlist::query()->create(['token_hash' => hash('sha256', 'stale-3'), 'expires_at' => now()->subDays(3)]);

    expect(app(PruneGuestWishlists::class)->handle(2))->toBe(2);
    $this->artisan('toymart:wishlists:prune')->assertSuccessful();

    expect(GuestWishlist::query()->count())->toBe(1)
        ->and(GuestWishlistItem::query()->where('guest_wishlist_id', $stale->id)->exists())->toBeFalse();
    app('auth')->forgetGuards();
    gw($kept)->getJson('/api/v1/storefront/wishlist')->assertOk();
});

it('slides the expiry forward on every save', function (): void {
    $token = gwStart(CartTestKit::variant()->product_id);
    $this->travel(GuestWishlist::LIFETIME_DAYS - 1)->days();

    app('auth')->forgetGuards();
    gw($token)->postJson('/api/v1/storefront/wishlist', ['product_id' => CartTestKit::variant()->product_id])->assertOk();
    $this->travel(10)->days();
    app('auth')->forgetGuards();
    gw($token)->getJson('/api/v1/storefront/wishlist')->assertOk()->assertJsonPath('item_count', 2);
});

it('schedules the guest wishlist prune hourly', function (): void {
    $event = collect(app(Illuminate\Console\Scheduling\Schedule::class)->events())
        ->first(fn ($e): bool => str_contains((string) $e->command, 'toymart:wishlists:prune'));

    expect($event)->not->toBeNull()->and($event->expression)->toBe('0 * * * *');
});
