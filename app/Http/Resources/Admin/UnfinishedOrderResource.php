<?php

declare(strict_types=1);

namespace App\Http\Resources\Admin;

use App\Domain\Cart\Models\Cart;
use App\Domain\Ordering\Enums\UnfinishedStatus;
use App\Domain\Ordering\Models\CartFollowUp;
use App\Domain\Ordering\Models\Order;
use App\Http\Resources\ApiResource;
use App\Models\User;
use App\Support\PhoneNumber;
use Dedoc\Scramble\Attributes\SchemaName;
use Illuminate\Http\Request;

/**
 * An unfinished order — a cart decorated by {@see \App\Domain\Ordering\Queries\UnfinishedOrders}
 * (Figma B · 02b 789:76264). `phone` is the masked form for everyone; `phone_e164` (for the
 * Call button) only with customers.view_pii (rule 20). `cart_value` is the cart's goods value
 * as the server last priced it (subtotal less discounts, no delivery).
 *
 * @property Cart $resource
 */
#[SchemaName('UnfinishedOrder')]
final class UnfinishedOrderResource extends ApiResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $cart = $this->resource;
        $user = $request->user();
        $pii = $user instanceof User && $user->can('viewPii', Order::class);
        $phone = $cart->getAttribute('phone_number');
        $phone = $phone instanceof PhoneNumber ? $phone : null;
        $last = $cart->getAttribute('last_follow_up');
        $order = $cart->getAttribute('recovered_order');
        /** @var UnfinishedStatus $status */
        $status = $cart->getAttribute('unfinished_status');
        /** @var array{orders: int, delivered: int, returned: int} $history */
        $history = $cart->getAttribute('history');

        return [
            'id' => $cart->id,
            /** @var 'not_contacted'|'follow_up'|'converted'|'dropped' */
            'status' => $status->value,
            /** @var string|null */
            'customer_name' => $cart->getAttribute('customer_name'),
            /** @var int|null */
            'customer_id' => $cart->customer_id,
            /** @var string|null */
            'phone' => $phone?->masked(),
            /** @var string|null */
            'phone_e164' => $pii ? $phone?->e164() : null,
            /** @var string|null */
            'area' => $cart->getAttribute('area'),
            /** @var string|null */
            'locale' => $cart->locale,
            'marketing_consent' => (bool) $cart->marketing_consent,
            'item_count' => $cart->item_count,
            /** @var int */
            'line_count' => (int) $cart->getAttribute('line_count'),
            /** @var list<string> */
            'line_preview' => $cart->getAttribute('line_preview'),
            /** @var string */
            'cart_value' => $cart->subtotal->minus($cart->discount_total)->toDecimal(),
            /** @var string|null */
            'last_active_at' => $cart->updated_at?->utc()->format('Y-m-d\TH:i:s\Z'),
            /** @var array{orders: int, delivered: int, returned: int} */
            'history' => $history,
            /** @var int */
            'follow_up_count' => $cart->getAttribute('follow_ups')->count(),
            'last_follow_up' => $last instanceof CartFollowUp ? new CartFollowUpResource($last) : null,
            /** @var array{id: int, number: string, status: string}|null */
            'order' => $order instanceof Order ? ['id' => $order->id, 'number' => $order->number, 'status' => $order->status->value] : null,
        ];
    }
}
