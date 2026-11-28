<?php

declare(strict_types=1);

namespace App\Domain\Notification\Actions;

use App\Domain\Notification\Enums\CartRecoveryStatus;
use App\Domain\Notification\Enums\NotificationStatus;
use App\Domain\Notification\Models\CartRecovery;
use App\Domain\Notification\Models\RetargetingSend;
use App\Domain\Ordering\Models\Order;
use Illuminate\Support\Facades\DB;

/**
 * An order was placed: credit it to the campaign message that brought the customer back, the
 * way cart recovery does (P7) — the order is recorded now, and its revenue counts in the report
 * only once it is delivered (rule 10).
 *
 * The message must have been SENT before the order and within `retargeting.attribution_days`
 * of it. A message about this very cart wins; otherwise the latest one (last touch). One order
 * credits one message, and one message is credited with one order. An order from a cart the cart
 * reminder messaged belongs to that reminder, so it is never counted twice. Idempotent.
 */
final class MarkRetargetingRecovered
{
    public function handle(int $orderId): void
    {
        $order = Order::query()->find($orderId);
        if ($order === null || $order->created_at === null) {
            return;
        }
        if ($order->cart_id !== null && CartRecovery::query()->where('cart_id', $order->cart_id)->where('status', CartRecoveryStatus::Messaged->value)->exists()) {
            return;
        }
        $placed = $order->created_at;
        $since = $placed->copy()->subDays(max(1, (int) config('retargeting.attribution_days', 7)));

        DB::transaction(function () use ($order, $placed, $since): void {
            if (RetargetingSend::query()->where('recovered_order_id', $order->id)->exists()) {
                return;
            }
            $send = RetargetingSend::query()
                ->join('notification_logs', 'notification_logs.id', '=', 'retargeting_sends.notification_log_id')
                ->where('retargeting_sends.customer_id', $order->customer_id)
                ->whereNull('retargeting_sends.recovered_order_id')
                ->where('notification_logs.status', NotificationStatus::Sent->value)
                ->whereNotNull('notification_logs.sent_at')
                ->where('notification_logs.sent_at', '>=', $since)
                ->where('notification_logs.sent_at', '<=', $placed)
                ->orderByRaw('CASE WHEN retargeting_sends.cart_id = ? THEN 0 ELSE 1 END', [(int) $order->cart_id])
                ->orderByDesc('notification_logs.sent_at')
                ->orderByDesc('retargeting_sends.id')
                ->lockForUpdate()
                ->first(['retargeting_sends.*']);
            if ($send === null) {
                return;
            }
            $send->recovered_order_id = $order->id;
            $send->recovered_at = now();
            $send->save();
        });
    }
}
