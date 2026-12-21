<?php

declare(strict_types=1);

use App\Domain\Cart\Actions\AddCartLine;
use App\Domain\Cart\Actions\MarkCartConverted;
use App\Domain\Cart\Actions\MergeGuestCart;
use App\Domain\Cart\Exceptions\CartNotFound;
use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Cart\Services\CartResolver;
use App\Domain\Customer\Models\Customer;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Ordering\Models\Order;
use Tests\Feature\Cart\CartTestKit;

/*
 * P4-CRT-01 — a guest cart merges into the account cart on login without duplicating lines.
 */

const MERGE_CUSTOMER_ID = 501;

beforeEach(function (): void {
    // The customer the carts are merged for, and the orders a cart converts into, must exist
    // (carts.customer_id / carts.order_id FKs).
    Customer::factory()->create(['id' => MERGE_CUSTOMER_ID]);
});

function guestCart(array $lines): Cart
{
    $token = null;
    foreach ($lines as $variantId => $qty) {
        $token = app(AddCartLine::class)->handle($token, $variantId, $qty)->cart->token;
    }

    return Cart::query()->where('token', $token)->sole();
}

it('merges a guest cart into the customer cart without duplicating lines', function (): void {
    $shared = CartTestKit::variant('500.00', 20);
    $guestOnly = CartTestKit::variant('200.00', 20);
    $customerOnly = CartTestKit::variant('300.00', 20);

    $customer = guestCart([$shared->id => 2, $customerOnly->id => 1]);
    $customer->update(['customer_id' => MERGE_CUSTOMER_ID]);
    $guest = guestCart([$shared->id => 3, $guestOnly->id => 1]);

    $merged = app(MergeGuestCart::class)->handle($guest->token, MERGE_CUSTOMER_ID);

    expect($merged->cart->id)->toBe($customer->id)
        ->and(CartItem::query()->where('cart_id', $customer->id)->orderBy('variant_id')->pluck('quantity', 'variant_id')->all())
        ->toBe([$shared->id => 5, $guestOnly->id => 1, $customerOnly->id => 1])
        ->and(CartItem::query()->where('cart_id', $guest->id)->count())->toBe(0)
        ->and($merged->breakdown->subtotal->toDecimal())->toBe('3000.00')
        ->and($merged->cart->refresh()->grand_total->toDecimal())->toBe('3000.00')
        ->and($guest->refresh()->merged_into_cart_id)->toBe($customer->id);

    // The guest token no longer resolves.
    expect(fn () => app(CartResolver::class)->find($guest->token))->toThrow(CartNotFound::class);
});

it('caps a merged quantity at the per-line maximum', function (): void {
    $v = CartTestKit::variant('10.00', 200);
    $customer = guestCart([$v->id => 60]);
    $customer->update(['customer_id' => MERGE_CUSTOMER_ID]);
    $guest = guestCart([$v->id => 60]);

    app(MergeGuestCart::class)->handle($guest->token, MERGE_CUSTOMER_ID);

    expect(CartItem::query()->sole()->quantity)->toBe(Cart::MAX_LINE_QUANTITY);
});

it('adopts the guest cart when the customer has none', function (): void {
    $v = CartTestKit::variant();
    $guest = guestCart([$v->id => 1]);

    $result = app(MergeGuestCart::class)->handle($guest->token, MERGE_CUSTOMER_ID);

    expect($result->cart->id)->toBe($guest->id)
        ->and($guest->refresh()->customer_id)->toBe(MERGE_CUSTOMER_ID)
        ->and(Cart::query()->count())->toBe(1);
});

it('keeps the customer\'s coupon, falling back to the guest\'s', function (): void {
    $v = CartTestKit::variant('1000.00');
    $mine = Coupon::factory()->create(['code' => 'MINE']);
    $theirs = Coupon::factory()->create(['code' => 'THEIRS']);

    $customer = guestCart([$v->id => 1]);
    $customer->update(['customer_id' => MERGE_CUSTOMER_ID, 'coupon_id' => $mine->id]);
    $guest = guestCart([$v->id => 1]);
    $guest->update(['coupon_id' => $theirs->id]);
    expect(app(MergeGuestCart::class)->handle($guest->token, MERGE_CUSTOMER_ID)->cart->coupon_id)->toBe($mine->id);

    $customer->update(['coupon_id' => null]);
    $guest2 = guestCart([$v->id => 1]);
    $guest2->update(['coupon_id' => $theirs->id]);
    expect(app(MergeGuestCart::class)->handle($guest2->token, MERGE_CUSTOMER_ID)->cart->coupon_id)->toBe($theirs->id);
});

it('returns the customer cart for an unknown guest token, creating one if needed', function (): void {
    $result = app(MergeGuestCart::class)->handle('2f9c8f8e-3b4a-4c55-9f0e-1d2c3b4a5f6e', MERGE_CUSTOMER_ID);

    expect($result->cart->customer_id)->toBe(MERGE_CUSTOMER_ID)
        ->and(app(MergeGuestCart::class)->handle(null, MERGE_CUSTOMER_ID)->cart->id)->toBe($result->cart->id);
});

it('closes a converted cart', function (): void {
    $cart = guestCart([CartTestKit::variant()->id => 1]);
    Order::factory()->create(['id' => 77]);
    Order::factory()->create(['id' => 78]);

    app(MarkCartConverted::class)->handle($cart->id, 77);
    app(MarkCartConverted::class)->handle($cart->id, 78);

    expect($cart->refresh()->order_id)->toBe(77)
        ->and(fn () => app(CartResolver::class)->find($cart->token))->toThrow(CartNotFound::class);
});

it('does not hand another customer\'s open cart to whoever signs in next (audit FU-M2)', function (): void {
    $v = CartTestKit::variant('1000.00');
    $coupon = Coupon::factory()->create(['code' => 'THEIRS']);
    $other = Customer::factory()->create();
    // Customer A's cart, its cookie left in the browser after A signed out.
    $theirs = guestCart([$v->id => 2]);
    $theirs->update(['customer_id' => $other->id, 'coupon_id' => $coupon->id]);

    $result = app(MergeGuestCart::class)->handle($theirs->token, MERGE_CUSTOMER_ID);

    expect($result->cart->id)->not->toBe($theirs->id)
        ->and($result->cart->customer_id)->toBe(MERGE_CUSTOMER_ID)
        ->and(CartItem::query()->where('cart_id', $result->cart->id)->count())->toBe(0)
        ->and($result->cart->coupon_id)->toBeNull();
    $theirs->refresh();
    expect($theirs->customer_id)->toBe($other->id)
        ->and($theirs->merged_into_cart_id)->toBeNull()
        ->and($theirs->coupon_id)->toBe($coupon->id)
        ->and(CartItem::query()->where('cart_id', $theirs->id)->sole()->quantity)->toBe(2);

    // The customer's own cart token still resolves to their cart.
    expect(app(MergeGuestCart::class)->handle($result->cart->token, MERGE_CUSTOMER_ID)->cart->id)->toBe($result->cart->id);
});

it('stops a merge at the line limit, the customer\'s lines first (audit FU-M3)', function (): void {
    $variants = [];
    for ($i = 0; $i < Cart::MAX_LINES + 3; $i++) {
        $variants[] = CartTestKit::variant('10.00', 20)->id;
    }
    $customerLines = array_slice($variants, 0, Cart::MAX_LINES - 2);
    $guestLines = array_slice($variants, Cart::MAX_LINES - 2);

    $customer = guestCart(array_fill_keys($customerLines, 1));
    $customer->update(['customer_id' => MERGE_CUSTOMER_ID]);
    // One shared variant (raises a quantity, adds no line) and five new ones: only two fit.
    $guest = guestCart(array_fill_keys([$customerLines[0], ...$guestLines], 1));

    app(MergeGuestCart::class)->handle($guest->token, MERGE_CUSTOMER_ID);

    $merged = CartItem::query()->where('cart_id', $customer->id)->pluck('quantity', 'variant_id');
    expect($merged)->toHaveCount(Cart::MAX_LINES)
        ->and($merged[$customerLines[0]])->toBe(2)
        ->and(array_diff($customerLines, $merged->keys()->all()))->toBe([])
        ->and(array_values(array_intersect($guestLines, $merged->keys()->all())))->toBe(array_slice($guestLines, 0, 2));
});
