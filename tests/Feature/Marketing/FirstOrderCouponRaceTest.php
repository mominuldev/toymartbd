<?php

declare(strict_types=1);

use App\Domain\Marketing\Enums\CouponRejection;
use App\Domain\Marketing\Exceptions\CouponRejected;
use App\Domain\Marketing\Models\Coupon;
use App\Domain\Marketing\Services\CouponUsages;
use App\Domain\Ordering\Actions\PlaceOrder;
use App\Domain\Ordering\Checkout\CheckoutData;
use App\Domain\Ordering\Checkout\CheckoutNotReady;
use App\Domain\Ordering\Models\Order;
use App\Support\Money;
use App\Support\PhoneNumber;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Cart\CartTestKit;
use Tests\Feature\Checkout\Support\CheckoutKit;
use Tests\Support\ForkRace;

/*
 * A first-order-only coupon is checked while pricing (a plain read), then again when it is used,
 * under the coupon's row lock (audit FU-M1). Without the second check, two overlapping checkouts
 * on one phone both priced before either order existed, and both redeemed it when the coupon has
 * no per-customer limit.
 */

beforeEach(function (): void {
    if (str_contains($this->name(), 'parallel') && ! onlyOnMysql()) {
        ForkRace::open('first_order_coupon_race');
    }
});

afterEach(function (): void {
    if (str_contains($this->name(), 'parallel') && ! onlyOnMysql()) {
        ForkRace::close();
    }
});

it('refuses a first-order coupon at use when the phone already has another order', function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    config(['risk.first_order_hold_threshold' => '100000.00']);
    $coupon = Coupon::factory()->fixed('100.00')->create(['code' => 'FIRST100', 'first_order_only' => true, 'usage_limit_per_customer' => null]);
    $variant = CartTestKit::variant('1000.00', 10);

    // The phone's first order used the coupon; a second order was written, priced while the first
    // was still uncommitted — here, the use re-check is what stands between it and the coupon.
    $first = app(PlaceOrder::class)->handle(CheckoutKit::data(CheckoutKit::cart([$variant->id => 1], 'FIRST100')));
    $second = app(PlaceOrder::class)->handle(CheckoutKit::data(CheckoutKit::cart([$variant->id => 1])));
    expect($first->coupon_code)->toBe('FIRST100');

    $use = fn () => DB::transaction(fn () => app(CouponUsages::class)->record($coupon, $second->id, PhoneNumber::parse(CheckoutKit::PHONE), Money::of('100.00'), $second->customer_id));
    expect($use)->toThrow(fn (CouponRejected $e) => expect($e->reason)->toBe(CouponRejection::FirstOrderOnly));

    // A different phone with no history may still use it.
    $other = app(PlaceOrder::class)->handle(CheckoutKit::data(CheckoutKit::cart([$variant->id => 1], 'FIRST100'), '01812345678'));
    expect($other->coupon_code)->toBe('FIRST100')
        ->and(DB::table('coupon_usages')->where('coupon_id', $coupon->id)->count())->toBe(2);
});

it('lets only one of two parallel checkouts on one phone use a first-order coupon', function (): void {
    expect(function_exists('pcntl_fork'))->toBeTrue('pcntl is required for the race test');
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    config(['risk.first_order_hold_threshold' => '100000.00']);
    Coupon::factory()->fixed('100.00')->create(['code' => 'FIRST100', 'first_order_only' => true, 'usage_limit_per_customer' => null]);

    $inputs = [];
    for ($i = 0; $i < 4; $i++) {
        $variant = CartTestKit::variant('1000.00', 5);
        $inputs[] = CheckoutKit::data(CheckoutKit::cart([$variant->id => 1], 'FIRST100'));
    }

    $results = ForkRace::run(array_map(static fn (CheckoutData $input): Closure => static function () use ($input): string {
        try {
            return app(PlaceOrder::class)->handle($input)->number;
        } catch (CouponRejected $e) {
            return 'refused: '.$e->reason->value;
        } catch (CheckoutNotReady) {
            // Priced after the winner committed: the coupon was refused while pricing.
            return 'refused: not_ready';
        }
    }, $inputs));

    $placed = array_filter($results, static fn (string $r): bool => str_starts_with($r, 'TMB-'));
    expect(count($placed))->toBe(1)
        ->and(array_diff($results, $placed, ['refused: first_order_only', 'refused: not_ready']))->toBe([])
        ->and(DB::table('coupon_usages')->count())->toBe(1)
        ->and(Order::query()->whereNotNull('coupon_code')->count())->toBe(1);
})->group('mysql')->skip(onlyOnMysql(...), 'Parallel checkouts need MySQL row locking (make test-mysql).');
