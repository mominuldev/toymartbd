<?php

declare(strict_types=1);

namespace Tests\Feature\Loyalty;

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Events\OrderDelivered;
use App\Domain\Ordering\Models\Order;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;

/** Shared set-up for the loyalty tests: a program switched on, and delivered orders. */
final class LoyaltyKit
{
    /** @param array<string, mixed> $overrides */
    public static function programOn(array $overrides = []): void
    {
        Setting::put(LoyaltySettings::KEY, array_replace(LoyaltyProgram::placeholder()->toArray(), ['enabled' => true], $overrides), SettingGroup::Loyalty);
        app(LoyaltySettings::class)->refresh();
    }

    public static function deliveredOrder(string $subtotal = '1950.00', ?Customer $customer = null, string $discount = '0.00', OrderSource $source = OrderSource::Web): Order
    {
        return Order::factory()->status(OrderStatus::Delivered)->create([
            'customer_id' => ($customer ?? Customer::factory()->create())->id,
            'subtotal' => $subtotal,
            'discount_total' => $discount,
            'shipping_charge' => '70.00',
            'grand_total' => bcadd(bcsub($subtotal, $discount, 2), '70', 2),
            'source' => $source,
            'delivered_at' => now(),
        ]);
    }

    public static function deliver(Order $order): void
    {
        event(new OrderDelivered($order->id, $order->customer_id, 'shipped', 'delivered'));
    }
}
