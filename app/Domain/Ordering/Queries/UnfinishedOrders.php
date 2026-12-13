<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Queries;

use App\Domain\Cart\Models\Cart;
use App\Domain\Cart\Models\CartItem;
use App\Domain\Customer\Models\Address;
use App\Domain\Customer\Models\Customer;
use App\Domain\Ordering\Enums\FollowUpOutcome;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Enums\UnfinishedStatus;
use App\Domain\Ordering\Models\CartFollowUp;
use App\Domain\Ordering\Models\Order;
use App\Support\Money;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Unfinished orders (Figma B · 02b 789:76264, docs/api/unfinished-orders.md): checkouts
 * that have items and a phone (left at the cart) or a signed-in customer, but never became
 * an order. Listed once idle for `idle_minutes` — nobody is called mid-checkout — and only
 * within `window_days`. An open cart whose phone or customer placed an order since its last
 * change is left out: they bought, just not from this cart.
 *
 * A converted cart stays listed only when staff were involved (a logged call, or the staff
 * order made from it), so "Converted" measures recovery, not every web order. The status is
 * derived on read — never stored.
 */
final class UnfinishedOrders
{
    /**
     * Carts on the list, newest change first.
     *
     * @return Builder<Cart>
     */
    public function query(?Carbon $now = null): Builder
    {
        $now ??= now();
        $idleSince = $now->copy()->subMinutes(max(0, (int) config('unfinished_orders.idle_minutes', 30)));
        $since = $now->copy()->subDays(max(1, (int) config('unfinished_orders.window_days', 7)));

        return Cart::query()
            ->select('carts.*')
            ->whereNull('carts.merged_into_cart_id')
            ->where('carts.item_count', '>', 0)
            ->where(static fn (Builder $q) => $q->whereNotNull('carts.phone')->orWhereNotNull('carts.customer_id'))
            ->where('carts.updated_at', '>=', $since)
            ->where(static function (Builder $q) use ($idleSince, $now): void {
                $q->where(static function (Builder $open) use ($idleSince, $now): void {
                    $open->whereNull('carts.converted_at')
                        ->where('carts.updated_at', '<=', $idleSince)
                        ->where('carts.expires_at', '>', $now)
                        ->whereNotExists(static fn (QueryBuilder $o) => self::orderedSince($o));
                })->orWhere(static function (Builder $done): void {
                    $done->whereNotNull('carts.converted_at')
                        ->where(static fn (Builder $x) => $x->whereNotNull('carts.recovered_order_id')
                            ->orWhereExists(static fn (QueryBuilder $f) => self::followUps($f)));
                });
            })
            ->orderByDesc('carts.updated_at')
            ->orderByDesc('carts.id');
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function whereStatus(Builder $query, UnfinishedStatus $status): void
    {
        match ($status) {
            UnfinishedStatus::Converted => $query->whereNotNull('carts.converted_at'),
            UnfinishedStatus::NotContacted => $query->whereNull('carts.converted_at')
                ->whereNotExists(static fn (QueryBuilder $f) => self::followUps($f)),
            UnfinishedStatus::Dropped => $query->whereNull('carts.converted_at')
                ->whereExists(static fn (QueryBuilder $f) => self::latestDrops($f)),
            UnfinishedStatus::FollowUp => $query->whereNull('carts.converted_at')
                ->whereExists(static fn (QueryBuilder $f) => self::followUps($f))
                ->whereNotExists(static fn (QueryBuilder $f) => self::latestDrops($f)),
        };
    }

    /**
     * Name (customer), or phone digits on the cart or the customer.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     */
    public static function whereSearch(Builder $query, string $term): void
    {
        $term = trim($term);
        $digits = preg_replace('/\D+/', '', $term) ?? '';
        if (strlen($digits) >= 3 && strlen($digits) >= strlen(preg_replace('/[\s+\-]+/', '', $term) ?? '')) {
            // Stored E.164 (+8801…): a national "01712…" matches "+8801712…" as "1712…".
            $like = '%'.(str_starts_with($digits, '01') ? substr($digits, 1) : $digits).'%';
            $query->where(static fn (Builder $q) => $q->where('carts.phone', 'like', $like)
                ->orWhereIn('carts.customer_id', Customer::query()->select('id')->where('phone', 'like', $like)));

            return;
        }
        $like = '%'.addcslashes($term, '\\%_').'%';
        $query->whereIn('carts.customer_id', Customer::query()->select('id')->where('name', 'like', $like));
    }

    /**
     * Tab counts, the open cart value, and what staff recovered — the placed total (not
     * cancelled) and, separately, the delivered total: revenue is recognised on delivery
     * (rule 10).
     *
     * @return array{counts: array<string, int>, open: int, open_value: string, oldest_not_contacted_at: string|null, recovered: int, recovered_placed: string, recovered_delivered: string, idle_minutes: int, window_days: int}
     */
    public function summary(?Carbon $now = null): array
    {
        $counts = [];
        foreach (UnfinishedStatus::cases() as $status) {
            $q = $this->query($now);
            self::whereStatus($q, $status);
            $counts[$status->value] = $q->count();
        }

        $open = $this->query($now)->whereNull('carts.converted_at')->get(['carts.id', 'carts.subtotal', 'carts.discount_total']);
        $value = $open->reduce(static fn (Money $sum, Cart $c): Money => $sum->plus($c->subtotal->minus($c->discount_total)), Money::zero());

        $oldest = $this->query($now);
        self::whereStatus($oldest, UnfinishedStatus::NotContacted);
        $oldestAt = $oldest->reorder()->orderBy('carts.updated_at')->value('carts.updated_at');

        $converted = $this->query($now)->whereNotNull('carts.converted_at')->get(['carts.id', 'carts.order_id', 'carts.recovered_order_id']);
        $orderIds = $converted->map(static fn (Cart $c): ?int => $c->recovered_order_id ?? $c->order_id)->filter()->values();
        $orders = Order::query()->whereIn('id', $orderIds)->where('status', '!=', OrderStatus::Cancelled->value)->get(['id', 'status', 'grand_total']);
        $placed = Money::zero();
        $delivered = Money::zero();
        foreach ($orders as $order) {
            $placed = $placed->plus($order->grand_total);
            if (in_array($order->status, [OrderStatus::Delivered, OrderStatus::Completed], true)) {
                $delivered = $delivered->plus($order->grand_total);
            }
        }

        return [
            'counts' => $counts,
            'open' => $open->count(),
            'open_value' => $value->toDecimal(),
            'oldest_not_contacted_at' => $oldestAt === null ? null : Carbon::parse($oldestAt)->utc()->format('Y-m-d\TH:i:s\Z'),
            'recovered' => $counts[UnfinishedStatus::Converted->value],
            'recovered_placed' => $placed->toDecimal(),
            'recovered_delivered' => $delivered->toDecimal(),
            'idle_minutes' => (int) config('unfinished_orders.idle_minutes', 30),
            'window_days' => (int) config('unfinished_orders.window_days', 7),
        ];
    }

    /**
     * Everything a row shows, set as attributes on each cart: the customer, the phone (masked
     * and E.164 — the resource decides who sees the full one), the area, a line preview, our
     * own order history for that phone, the latest follow-up and the derived status.
     *
     * @param  Collection<int, Cart>  $carts
     */
    public function decorate(Collection $carts): void
    {
        if ($carts->isEmpty()) {
            return;
        }
        $ids = $carts->pluck('id');
        $customers = Customer::query()->whereIn('id', $carts->pluck('customer_id')->filter()->unique())->get(['id', 'name', 'phone'])->keyBy('id');
        $addresses = Address::query()->with('district')->whereIn('id', $carts->pluck('shipping_address_id')->filter()->unique())->get()->keyBy('id');
        $items = CartItem::query()->with(['variant.product' => static fn ($q) => $q->withTrashed()])
            ->whereIn('cart_id', $ids)->orderBy('id')->get()->groupBy('cart_id');
        $followUps = CartFollowUp::query()->with('user:id,name')->whereIn('cart_id', $ids)->orderBy('id')->get()->groupBy('cart_id');
        $orders = Order::query()->whereIn('id', $carts->map(static fn (Cart $c): ?int => $c->recovered_order_id ?? $c->order_id)->filter())
            ->get(['id', 'number', 'status', 'grand_total'])->keyBy('id');

        $phones = [];
        foreach ($carts as $cart) {
            $phone = PhoneNumber::tryParse((string) ($cart->phone ?? $customers->get((int) $cart->customer_id)->phone ?? ''));
            $phones[$cart->id] = $phone;
        }
        $history = $this->history(
            collect($phones)->filter()->map(static fn (PhoneNumber $p): string => $p->e164())->unique()->values()->all(),
            $carts->pluck('customer_id')->filter()->unique()->values()->all(),
        );

        foreach ($carts as $cart) {
            $customer = $customers->get((int) $cart->customer_id);
            $phone = $phones[$cart->id];
            $address = $addresses->get((int) $cart->shipping_address_id);
            $lines = $items->get($cart->id, new EloquentCollection);
            $log = $followUps->get($cart->id, collect());
            $last = $log->last();
            $orderId = $cart->recovered_order_id ?? $cart->order_id;
            $order = $orderId === null ? null : $orders->get($orderId);

            $own = $history->filter(static fn (array $o): bool => ($phone !== null && $o['phone'] === $phone->e164())
                || ($cart->customer_id !== null && $o['customer_id'] === $cart->customer_id));

            $cart->setAttribute('customer_name', $customer?->name);
            $cart->setAttribute('phone_number', $phone);
            $cart->setAttribute('area', $address === null ? null : ($address->area ?: $address->district->name));
            $cart->setAttribute('line_preview', $lines->take(2)->map(static fn (CartItem $i): string => $i->variant->product->name)->filter()->values()->all());
            $cart->setAttribute('line_count', $lines->count());
            $cart->setAttribute('lines', $lines);
            $cart->setAttribute('follow_ups', $log);
            $cart->setAttribute('last_follow_up', $last);
            $cart->setAttribute('recovered_order', $order);
            $cart->setAttribute('unfinished_status', self::statusOf($cart, $last));
            $cart->setAttribute('history', [
                'orders' => $own->count(),
                'delivered' => $own->where('delivered', true)->count(),
                'returned' => $own->where('returned', true)->count(),
            ]);
        }
    }

    public static function statusOf(Cart $cart, ?CartFollowUp $last): UnfinishedStatus
    {
        return match (true) {
            $cart->converted_at !== null => UnfinishedStatus::Converted,
            $last === null => UnfinishedStatus::NotContacted,
            $last->outcome->drops() => UnfinishedStatus::Dropped,
            default => UnfinishedStatus::FollowUp,
        };
    }

    /**
     * Our own orders for these phones or customers (never cancelled ones) — the History
     * column. This is order history, not the risk score, and is shown as counts.
     *
     * @param  list<string>  $phones
     * @param  list<int>  $customerIds
     * @return Collection<int, array{phone: string, customer_id: int, delivered: bool, returned: bool}>
     */
    private function history(array $phones, array $customerIds): Collection
    {
        if ($phones === [] && $customerIds === []) {
            return collect();
        }

        return Order::query()
            ->where('status', '!=', OrderStatus::Cancelled->value)
            ->where(static fn (Builder $q) => $q->whereIn('shipping_phone', $phones)->orWhereIn('customer_id', $customerIds))
            ->get(['id', 'status', 'shipping_phone', 'customer_id'])
            ->map(static fn (Order $o): array => [
                'phone' => $o->shipping_phone,
                'customer_id' => $o->customer_id,
                'delivered' => in_array($o->status, [OrderStatus::Delivered, OrderStatus::Completed], true),
                'returned' => in_array($o->status, [OrderStatus::Returned, OrderStatus::PartiallyReturned], true),
            ]);
    }

    private static function followUps(QueryBuilder $q): void
    {
        $q->selectRaw('1')->from('cart_follow_ups')->whereColumn('cart_follow_ups.cart_id', 'carts.id');
    }

    private static function latestDrops(QueryBuilder $q): void
    {
        $q->selectRaw('1')->from('cart_follow_ups as latest')
            ->whereColumn('latest.cart_id', 'carts.id')
            ->whereIn('latest.outcome', FollowUpOutcome::dropping())
            ->whereRaw('latest.id = (select max(f2.id) from cart_follow_ups as f2 where f2.cart_id = carts.id)');
    }

    /** The cart's phone or customer placed a (not cancelled) order after the cart last changed. */
    private static function orderedSince(QueryBuilder $q): void
    {
        $q->selectRaw('1')->from('orders')
            ->where('orders.status', '!=', OrderStatus::Cancelled->value)
            ->whereColumn('orders.created_at', '>=', 'carts.updated_at')
            ->where(static fn (QueryBuilder $o) => $o->whereColumn('orders.shipping_phone', 'carts.phone')
                ->orWhereColumn('orders.customer_id', 'carts.customer_id'));
    }
}
