<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Actions;

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\Enums\LoyaltyEntryType;
use App\Domain\Loyalty\Models\LoyaltyTransaction;
use App\Domain\Loyalty\Services\LoyaltyLedger;
use App\Domain\Loyalty\Services\LoyaltySettings;
use App\Domain\Loyalty\Services\PointsCalculator;
use App\Domain\Loyalty\Services\SpendWindow;
use App\Domain\Ordering\Enums\OrderSource;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Support\DhakaDate;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\DB;

/**
 * Points for a delivered order (Figma B · 50 "Earning"), run from OrderDelivered (rule 2: Loyalty
 * listens, it never writes from Ordering). Rule 10: revenue — and so points — is recognised on
 * delivery only; a cancelled or never-delivered order earns nothing.
 *
 *   basis   delivered goods value after discounts, delivery charge excluded
 *           (subtotal + tax_total − discount_total = Σ line_total, DATABASE-DESIGN §5.4)
 *   tier    from the 12-month delivered spend BEFORE this order (Dhaka dates, rule 11)
 *   points  PointsCalculator (points per ৳100 × tier multiplier, rounded by the program)
 *
 * Skipped when the program is off, for a POS sale while POS earning is off, and for a
 * customer without a valid mobile number (the POS walk-in row). The first delivered order also
 * credits the first-order bonus when it is on. Idempotent: the rows are keyed
 * `earn:order:{id}` and `bonus:first_order:{customer}`, so a replayed event writes nothing.
 * Not retroactive: changing the settings never recomputes points already earned.
 */
final readonly class EarnPointsForOrder
{
    private const array EARNABLE = [OrderStatus::Delivered, OrderStatus::Completed, OrderStatus::PartiallyReturned];

    public function __construct(private LoyaltySettings $settings, private LoyaltyLedger $ledger) {}

    public static function key(int $orderId): string
    {
        return "earn:order:{$orderId}";
    }

    public static function bonusKey(int $customerId): string
    {
        return "bonus:first_order:{$customerId}";
    }

    public function handle(int $orderId): ?LoyaltyTransaction
    {
        $program = $this->settings->program();
        if (! $program->enabled) {
            return null;
        }

        return DB::transaction(function () use ($orderId, $program): ?LoyaltyTransaction {
            $order = Order::query()->find($orderId);
            if ($order === null || $order->delivered_at === null || ! in_array($order->status, self::EARNABLE, true)) {
                return null;
            }
            if ($order->source === OrderSource::Pos ? ! $program->earnPos : ! $program->earnOnline) {
                return null;
            }
            $customer = Customer::query()->find($order->customer_id);
            if ($customer === null || ! PhoneNumber::isValid($customer->phone)) {
                return null;
            }

            $basis = $order->subtotal->plus($order->tax_total)->minus($order->discount_total);
            if ($basis->compareTo(Money::zero()) <= 0) {
                return null;
            }

            $account = $this->ledger->lock($customer->id);
            if ($this->ledger->exists(self::key($order->id))) {
                return null;
            }

            $on = DhakaDate::dayOf($order->delivered_at);
            $tier = $program->tierFor(SpendWindow::forCustomer($customer->id, $on, $order->id));
            $points = PointsCalculator::points($basis, $program, $tier);
            $firstEarn = ! LoyaltyTransaction::query()->where('customer_id', $customer->id)->where('type', LoyaltyEntryType::Earned)->exists();

            $row = $this->ledger->append($account, LoyaltyEntryType::Earned, $points, self::key($order->id), $on, $basis, [
                'order_id' => $order->id,
                'source_type' => 'order',
                'source_id' => $order->id,
                'tier_code' => $tier->code,
                'multiplier' => $tier->multiplier,
            ]);

            if ($firstEarn && $program->firstOrderBonusEnabled && $program->firstOrderBonusPoints > 0 && ! $this->ledger->exists(self::bonusKey($customer->id))) {
                $this->ledger->append($account, LoyaltyEntryType::Bonus, $program->firstOrderBonusPoints, self::bonusKey($customer->id), $on, null, [
                    'order_id' => $order->id,
                    'source_type' => 'first_order_bonus',
                    'source_id' => $order->id,
                ]);
            }

            return $row;
        });
    }
}
