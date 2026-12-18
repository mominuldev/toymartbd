<?php

declare(strict_types=1);

use App\Domain\Cart\Models\Cart;
use App\Domain\Ordering\Actions\PlaceOrder;
use App\Domain\Ordering\Enums\FollowUpOutcome;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\CartFollowUp;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Tests\Feature\Cart\CartTestKit;
use Tests\Feature\Checkout\Support\CheckoutKit;
use Tests\Feature\Orders\Support;
use Tests\Support\RoleMatrix;

/*
 * Unfinished orders (Figma B · 02b 789:76264, docs/api/unfinished-orders.md): checkouts that
 * left a phone but were never placed. Listed only once idle and within the window, never
 * when the phone ordered since; a staff call log drives the status; staff turn one into a
 * phone order that closes the customer's cart, so it cannot be placed twice; recovery
 * counts placed and delivered money separately; phones masked without customers.view_pii.
 */

beforeEach(function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    config(['risk.first_order_hold_threshold' => '100000.00', 'unfinished_orders.idle_minutes' => 30, 'unfinished_orders.window_days' => 7]);
    $this->travelTo(Carbon::parse('2026-12-10 12:00', 'Asia/Dhaka'));
});

/** A guest cart with one line that left a phone at the cart, `$ago` minutes ago. */
function unfinishedCart(string $phone = '01812345678', int $quantity = 1, string $price = '1000.00', int $ago = 45): Cart
{
    $now = now()->copy();
    test()->travelTo($now->copy()->subMinutes($ago));
    $variant = CartTestKit::variant($price, 10);
    $token = CheckoutKit::cart([$variant->id => $quantity]);
    test()->withToken(CartTestKit::storefrontToken())->putJson('/api/v1/storefront/cart/contact', [
        'phone' => $phone, 'marketing_consent' => false, 'locale' => 'bn',
    ], [CartTestKit::HEADER => $token])->assertNoContent();
    // The storefront bearer token must not ride along on the admin calls that follow.
    test()->withoutToken();
    auth()->forgetGuards();
    test()->travelTo($now);

    return Cart::query()->where('token', $token)->sole();
}

/** @return list<int> */
function listedIds(string $query = ''): array
{
    return array_column(test()->getJson('/api/v1/admin/unfinished-orders'.$query)->assertOk()->json('data'), 'id');
}

function logCall(Cart $cart, string $outcome, array $extra = []): Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/admin/unfinished-orders/{$cart->id}/follow-ups", ['outcome' => $outcome, ...$extra]);
}

it('lists an idle checkout with a phone, and leaves out one still in progress, empty or without contact', function (): void {
    $idle = unfinishedCart('01812345678', ago: 45);
    $busy = unfinishedCart('01912345678', ago: 10);
    $anonymous = Cart::query()->findOrFail(Cart::query()->where('token', CheckoutKit::cart([CartTestKit::variant()->id => 1]))->value('id'));
    $anonymous->forceFill(['updated_at' => now()->subHour()])->saveQuietly();
    Support::actingAs(Role::OrderOperator);

    $json = test()->getJson('/api/v1/admin/unfinished-orders')->assertOk()->json('data');

    expect(array_column($json, 'id'))->toBe([$idle->id])
        ->and($json[0])->toMatchArray([
            'status' => 'not_contacted',
            'phone' => '018****5678',
            'phone_e164' => '+8801812345678',
            'item_count' => 1,
            'cart_value' => '1000.00',
            'history' => ['orders' => 0, 'delivered' => 0, 'returned' => 0],
            'last_follow_up' => null,
            'order' => null,
        ])
        ->and($busy->id)->not->toBeIn(array_column($json, 'id'));
});

it('leaves out a checkout older than the window, and one whose phone ordered since', function (): void {
    $old = unfinishedCart('01812345678', ago: 8 * 24 * 60);
    $ordered = unfinishedCart('01712345678', ago: 60);
    // The same phone then checks out another cart: they bought, so nobody should call.
    app(PlaceOrder::class)->handle(CheckoutKit::data(CheckoutKit::cart([CartTestKit::variant()->id => 1]), phone: '01712345678'));
    $open = unfinishedCart('01912345678', ago: 60);
    Support::actingAs(Role::Manager);

    expect(listedIds())->toBe([$open->id])
        ->and(listedIds())->not->toContain($old->id, $ordered->id);
});

it('masks the phone without customers.view_pii and gives no full number', function (): void {
    unfinishedCart();
    Support::actingAs(Role::Viewer);

    $row = test()->getJson('/api/v1/admin/unfinished-orders')->assertOk()->json('data.0');

    expect($row['phone'])->toBe('018****5678')->and($row['phone_e164'])->toBeNull();
});

it('moves through the tabs as calls are logged: follow-up, then dropped', function (): void {
    $a = unfinishedCart('01812345678');
    $b = unfinishedCart('01912345678');
    $user = Support::actingAs(Role::OrderOperator);

    logCall($a, 'no_answer', ['note' => 'Rang twice'])->assertCreated()
        ->assertJsonPath('outcome', 'no_answer')->assertJsonPath('by', $user->name);
    expect(listedIds('?filter[status]=follow_up'))->toBe([$a->id])
        ->and(listedIds('?filter[status]=not_contacted'))->toBe([$b->id]);

    logCall($a, 'not_interested')->assertCreated();
    expect(listedIds('?filter[status]=dropped'))->toBe([$a->id])
        ->and(listedIds('?filter[status]=follow_up'))->toBe([]);

    $summary = test()->getJson('/api/v1/admin/unfinished-orders/summary')->assertOk()->json();
    expect($summary['counts'])->toBe(['not_contacted' => 1, 'follow_up' => 0, 'converted' => 0, 'dropped' => 1])
        ->and($summary['open'])->toBe(2)
        ->and($summary['open_value'])->toBe('2000.00')
        ->and($summary['recovered'])->toBe(0);

    $row = collect(test()->getJson('/api/v1/admin/unfinished-orders')->json('data'))->firstWhere('id', $a->id);
    expect($row['status'])->toBe('dropped')->and($row['follow_up_count'])->toBe(2)
        ->and($row['last_follow_up']['outcome'])->toBe('not_interested');
});

it('needs a future call-back time for call_back, and keeps the call log insert-only', function (): void {
    $cart = unfinishedCart();
    Support::actingAs(Role::OrderOperator);

    $errors = logCall($cart, 'call_back')->assertUnprocessable()->json('errors');
    expect(collect($errors)->pluck('field')->all())->toContain('callback_at');
    logCall($cart, 'call_back', ['callback_at' => now()->subHour()->toIso8601String()])->assertUnprocessable();
    logCall($cart, 'nonsense')->assertUnprocessable();

    $at = now()->addHours(4)->startOfMinute();
    logCall($cart, 'call_back', ['callback_at' => $at->toIso8601String()])->assertCreated()
        ->assertJsonPath('callback_at', $at->utc()->format('Y-m-d\TH:i:s\Z'));

    $row = CartFollowUp::query()->sole();
    expect(fn () => $row->update(['note' => 'edited']))->toThrow(LogicException::class)
        ->and(fn () => $row->delete())->toThrow(LogicException::class);
});

it('turns an unfinished order into a phone order that closes the customer cart, once', function (): void {
    $cart = unfinishedCart('01712345678', quantity: 2);
    $variantId = $cart->items()->sole()->variant_id;
    Support::actingAs(Role::OrderOperator);
    logCall($cart, 'will_order')->assertCreated();

    $detail = test()->getJson("/api/v1/admin/unfinished-orders/{$cart->id}")->assertOk()->json();
    expect($detail['lines'])->toHaveCount(1)
        ->and($detail['lines'][0])->toMatchArray(['variant_id' => $variantId, 'quantity' => 2, 'price' => '1000.00', 'sellable' => true, 'available' => 10])
        ->and($detail['follow_ups'][0]['outcome'])->toBe('will_order')
        ->and($detail['unfinished'])->toMatchArray(['id' => $cart->id, 'status' => 'follow_up', 'phone' => '017****5678']);

    $total = test()->postJson('/api/v1/admin/orders/quote', Support::body([$variantId => 2]))->json('grand_total');
    $body = Support::body([$variantId => 2], ['expected_total' => $total, 'source_cart_id' => $cart->id]);
    $id = test()->postJson('/api/v1/admin/orders', $body, ['Idempotency-Key' => (string) Str::uuid()])->assertCreated()->json('id');

    $order = Order::query()->findOrFail($id);
    $cart->refresh();
    expect($order->source)->toBe(OrderSource::Phone)
        ->and($cart->converted_at)->not->toBeNull()
        ->and($cart->recovered_order_id)->toBe($order->id)
        ->and(listedIds('?filter[status]=converted'))->toBe([$cart->id])
        ->and(test()->getJson('/api/v1/admin/unfinished-orders')->json('data.0.order'))->toMatchArray(['id' => $order->id, 'number' => $order->number]);

    // Placed, not yet delivered: revenue is recognised on delivery (rule 10).
    $summary = test()->getJson('/api/v1/admin/unfinished-orders/summary')->json();
    expect($summary['recovered'])->toBe(1)
        ->and($summary['recovered_placed'])->toBe((string) $order->grand_total)
        ->and($summary['recovered_delivered'])->toBe('0.00');

    // The same cart cannot become a second order, nor take another call.
    test()->postJson('/api/v1/admin/orders', $body, ['Idempotency-Key' => (string) Str::uuid()])
        ->assertStatus(409)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/conflict')
        ->assertJsonPath('errors.0.field', 'source_cart_id');
    logCall($cart, 'no_answer')->assertStatus(409);
    expect(Order::query()->count())->toBe(1);

    Support::assertStockInvariants();
    Support::assertOrderFinancials($order);

    // Once delivered, it counts as delivered recovery too.
    $order->forceFill(['status' => OrderStatus::Delivered])->saveQuietly();
    expect(test()->getJson('/api/v1/admin/unfinished-orders/summary')->json('recovered_delivered'))->toBe((string) $order->grand_total);
});

it('keeps a web order that nobody followed up out of Converted', function (): void {
    $token = CheckoutKit::cart([CartTestKit::variant()->id => 1]);
    app(PlaceOrder::class)->handle(CheckoutKit::data($token));
    Support::actingAs(Role::Manager);

    expect(listedIds('?filter[status]=converted'))->toBe([]);
});

it('searches by phone digits and by customer name, and refuses an unlisted filter', function (): void {
    $a = unfinishedCart('01812345678');
    $b = unfinishedCart('01912340000');
    Support::actingAs(Role::Manager);

    expect(listedIds('?filter[search]=01812'))->toBe([$a->id])
        ->and(listedIds('?filter[search]=0000'))->toBe([$b->id])
        ->and(listedIds('?filter[search]=Nobody'))->toBe([]);

    test()->getJson('/api/v1/admin/unfinished-orders?filter[risk]=high')->assertStatus(400);
    test()->getJson('/api/v1/admin/unfinished-orders?filter[status]=lost')->assertStatus(400);
    test()->getJson('/api/v1/admin/unfinished-orders/999999')->assertNotFound();
});

it('guards the unfinished-orders routes by role', function (): void {
    $cart = unfinishedCart();

    RoleMatrix::assert($this, Permission::OrdersView, fn () => $this->getJson('/api/v1/admin/unfinished-orders'));
    RoleMatrix::assert($this, Permission::OrdersView, fn () => $this->getJson('/api/v1/admin/unfinished-orders/summary'));
    RoleMatrix::assert($this, Permission::OrdersView, fn () => $this->getJson("/api/v1/admin/unfinished-orders/{$cart->id}"));
    RoleMatrix::assert($this, Permission::OrdersUpdate, fn () => $this->postJson("/api/v1/admin/unfinished-orders/{$cart->id}/follow-ups", ['outcome' => FollowUpOutcome::NoAnswer->value]), 201);
});
