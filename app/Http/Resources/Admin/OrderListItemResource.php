<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Queries\OrderAnomalies;
use App\Http\Resources\ApiResource;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * A row of the admin order board (UI-UX-DESIGN-SPEC §"Order board"): number, time,
 * customer name + **masked** phone (always — the list never shows a full number, rule 20),
 * items count, total, payment method, statuses, risk. Money is a decimal string.
 *
 * @property Order $resource
 */
#[SchemaName('OrderListItem')]
final class OrderListItemResource extends ApiResource
{
    public const array RELATIONS = [];

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $order = $this->resource;

        return [
            'id' => $order->id,
            'number' => $order->number,
            /** @var 'pending'|'on_hold'|'confirmed'|'processing'|'ready_to_ship'|'shipped'|'delivered'|'completed'|'cancelled'|'returned'|'partially_returned' */
            'status' => $order->status->value,
            /** @var 'unpaid'|'pending'|'partially_paid'|'paid'|'partially_refunded'|'refunded'|'failed' */
            'payment_status' => $order->payment_status->value,
            /** @var 'unfulfilled'|'partially_fulfilled'|'fulfilled'|'returned' */
            'fulfillment_status' => $order->fulfillment_status->value,
            /** @var string|null */
            'payment_method' => $order->payment_method,
            /** @var 'web'|'admin'|'phone'|'facebook'|'whatsapp'|'pos' */
            'source' => $order->source->value,
            'customer_id' => $order->customer_id,
            'customer_name' => $order->shipping_name,
            'customer_phone_masked' => $order->maskedShippingPhone(),
            /** @var string|null */
            'district' => $order->shipping_district,
            /** @var int */
            'items_count' => (int) ($order->getAttribute('items_count') ?? 0),
            'grand_total' => $order->grand_total->toDecimal(),
            'due_total' => $order->due_total->toDecimal(),
            'paid_total' => $order->paid_total->toDecimal(),
            'refunded_total' => $order->refunded_total->toDecimal(),
            /** @var int|null */
            'risk_score' => $order->risk_score,
            /** @var 'low'|'medium'|'high'|null */
            'risk_level' => $order->risk_level?->value,
            /**
             * BD Courier's stored record of this phone across couriers (rule 24e) — external
             * evidence shown beside the risk score, never added to it (rule 24). Null when the
             * phone was never checked. Rate and band are the server's.
             *
             * @var array{rate: int|null, parcels: int, band: 'trusted'|'good'|'watch'|'risky'|'no_record', fetched_at: string}|null
             */
            'courier_delivery' => $order->getAttribute('courier_delivery'),
            /** @var 'not_required'|'pending'|'verified'|'failed' */
            'verification_status' => $order->verification_status->value,
            /**
             * Why this status combination should not exist, or null (spec A12 anomaly list).
             *
             * @var 'delivered_unpaid'|'refund_pending'|'goods_before_shipping'|'shipped_unfulfilled'|'payment_failed'|null
             */
            'anomaly' => OrderAnomalies::reason($order),
            /** @var string|null */
            'placed_at' => $order->placed_at?->toIso8601String(),
            /** @var string|null */
            'created_at' => $order->created_at?->toIso8601String(),
        ];
    }
}
