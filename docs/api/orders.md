# Orders, payments and customers — backend contract (Phase 4 batch 4)

P4-ORD-01, P4-ORD-03, P4-ORD-09, P4-ORD-10, P4-PAY-01, plus the read side of P4-ORD-04/05.
Schema: `DATABASE-DESIGN.md` §3.3–3.5 (as-built notes there). Code: `app/Domain/Ordering`,
`app/Domain/Payment`, `app/Domain/Customer`.

## Order number

`TMB-YY-NNNNN` — two-digit **Dhaka** year, per-year counter padded to five digits (it grows
past 99,999). `OrderNumberGenerator::next()` locks the year's row in `order_number_sequences`
`FOR UPDATE` inside the caller's transaction, so a rolled-back checkout returns its number.

## State machines (P4-ORD-03)

Three status columns, each with its own guarded table (the tables live on the enums; tests
try every `(from, to)` pair). Every allowed move writes one `order_events` row and emits one
domain event (after commit). Any other move — including to the same state, i.e. a race —
throws `InvalidOrderTransition` (409 `conflict`). A save that changes a status column without
going through `OrderTransitions` throws.

### `status`

| from | allowed to | event emitted on entering the target |
|---|---|---|
| pending | confirmed, on_hold, cancelled | |
| on_hold | pending, confirmed, cancelled | → pending `OrderReleasedFromHold` |
| confirmed | processing, ready_to_ship, shipped, on_hold, cancelled | → on_hold `OrderPutOnHold` · → confirmed `OrderConfirmed` |
| processing | ready_to_ship, shipped, on_hold, cancelled | → processing `OrderProcessingStarted` |
| ready_to_ship | shipped, on_hold, cancelled | → ready_to_ship `OrderReadyToShip` (stamps `packed_at`) |
| shipped | delivered, returned, partially_returned | → shipped `OrderShipped` |
| delivered | completed, returned, partially_returned | → delivered `OrderDelivered` |
| partially_returned | returned, completed | → partially_returned `OrderPartiallyReturned` · → returned `OrderReturned` |
| completed · cancelled · returned | — (terminal) | → completed `OrderCompleted` · → cancelled `OrderCancelled` |

All of them extend `OrderStatusChanged` and implement `OrderStatusTransition` (listen to the
interface for "any transition"). Payloads are ids and status strings only.

Cancellation is pre-shipment only; after dispatch the way back is a return. A risky order is
put **on hold**, never auto-cancelled (rules 23, 24b). Customer-visible timeline rows: every
status except pending, on_hold, processing, ready_to_ship.

### `payment_status`

| from | allowed to |
|---|---|
| unpaid | pending, partially_paid, paid, failed |
| pending | unpaid, partially_paid, paid, failed |
| failed | unpaid, pending, partially_paid, paid |
| partially_paid | paid, partially_refunded, refunded |
| paid | partially_refunded, refunded |
| partially_refunded | refunded |
| refunded | — |

Derived, never set by hand: `SyncOrderPaymentStatus` re-computes it (and `paid_total`,
`refunded_total`, `due_total` per DATABASE-DESIGN §7 invariant 4 — returned goods reduce the due
first, a cancelled or never-delivered returned order owes nothing, never negative) from the order's
payments, completed refunds and inspected returns whenever a `PaymentStatusChanged` arrives, a return
is inspected, an order is cancelled or comes back to origin, and applies the result through the table above.
COD before collection is `unpaid`; an online payment at the gateway is `pending`.

### `fulfillment_status`

unfulfilled → partially_fulfilled | fulfilled · partially_fulfilled → fulfilled | returned ·
fulfilled → returned · returned terminal.

### Which Action moves what

| Move | Action | Side effects in the same transaction |
|---|---|---|
| confirm, hold, release, processing, ready_to_ship, completed | `TransitionOrder` | none |
| cancel | `CancelOrder` | release reservation (Inventory `ReleaseStock`), cancel open payments |
| shipped (manual, P5) | `MarkOrderShipped` / `BulkMarkOrdersShipped` — `POST /admin/orders/{order}/ship`, `/orders/bulk/ship` | consume reservation (Inventory `ConsumeReservedStock`: `sale_out`), `quantity_shipped`, fulfilment → fulfilled; courier name + tracking ref on the event `meta`; no ledger row |
| delivered (manual, P5) | `MarkOrderDelivered` / `BulkMarkOrdersDelivered` — `POST /admin/orders/{order}/deliver`, `/orders/bulk/deliver` | pending COD payment → paid (`CollectCodPayment`), order payment_status re-derived; ledger via Finance's `OrderDelivered` listener (recognised, not cash) |
| returned — failed delivery, back at the shop (manual) | `RecordReturnToOrigin` — `POST /admin/orders/{order}/return-to-origin` `{reason, note?, return_charge?}` | shipped only (a delivered order coming back is a customer return). With a courier shipment that holds the parcel: Fulfilment `MarkShipmentReturned` → `ApplyCourierStatus` (source `manual`) → shipment `returned` + provider return charge → `ShipmentReturned` → `RecordCourierReturn` + Finance `courier_return_charge`. Without one (shipped outside the system): `RecordCourierReturn` directly — `courier_return_in` at the cost snapshot, open COD cancelled, fulfilment + order `returned`; no ledger row unless staff typed the courier's `return_charge` (> 0) — then Finance books one `courier_return_charge` (out, recognised, cash, source `order_courier_return` = order id), exactly as a courier return's. Timeline meta: `courier_return`, `manual`, `failed_delivery_reason`, `entered_return_charge` (when typed); the note is the description |
| shipped | courier booking (Phase 6, §4.2) | consume stock (`sale_out`), ledger |
| delivered / returned | Fulfilment (Phase 6, §4.3–4.4) | COD collection, ledger, restock |

Manual fulfilment routes need orders.update + shipments.book and an `Idempotency-Key`; a move
the state machine refuses is a 409 `conflict`, a line whose `on_hand` no longer covers it a 409
`insufficient-stock`. Bulk variants answer 200 with one result per id (`done` / `conflict` /
`not_found`). `available_actions` on the order includes `ship` / `deliver` / `return_to_origin`
when allowed (`return_to_origin` only on a shipped order). Return to origin `reason` is one of
`customer_refused`, `customer_unreachable`, `wrong_address`, `customer_cancelled`, `damaged`,
`other` (422 otherwise); the note is ≤ 500 characters. Admin timeline rows carry
`failed_delivery_reason` (null except on a hand-recorded return).

**Courier's return charge (owner decision 2026-11-29).** `return_charge` is optional: a decimal
string `^\d{1,4}(\.\d{1,2})?$`, 0–5000.00 (`RecordReturnToOrigin::RETURN_CHARGE_MAX`; 422 on
`return_charge` otherwise — a JSON number, a comma, three decimals, a sign). The server decides
what it means (rule 1):

| Order has… | Typed charge | Result |
|---|---|---|
| no courier shipment holding the parcel (shipped outside the system) | > 0 | one `courier_return_charge` ledger row, source `order_courier_return` (the order id), booked after commit by Finance's `RecordManualReturnChargeInLedger` on `ManualReturnChargeEntered` |
| same | 0 or absent | no ledger row |
| a courier shipment whose rate card sets a return charge | any value, 0 included | **422** on `return_charge` ("the rate card already sets it"); nothing moves. Send it without the field and the rate card's charge is booked as before |
| a courier shipment whose rate card return charge is 0 | any value | it becomes the shipment's `return_charge` (and `total_cost`) and is booked through `ShipmentReturned` like any courier return |

A typed charge never overrides a rate-card charge: the rate card is what the courier bills
against and what a settlement reconciles to, so a hand-typed figure would silently drift from
it — fix the rate card instead. The timeline row's `meta.entered_return_charge` (and the
`entered_return_charge` on the admin timeline) keeps what was typed; the row's `user_id` is who.
The same `Idempotency-Key` replays the first answer; the ledger key (one charge per order or
shipment) makes a replayed event book nothing more. The order detail's `accepts_return_charge`
says whether the dialog should offer the field (return to origin allowed, and no rate card sets
the charge).

## Cancel (P4-ORD-09)

`CancelOrder::handle(Order, CancellationReason, ?note, ?userId)`. Reasons:
`customer_request · customer_unreachable · fake_order · duplicate_order · out_of_stock ·
pricing_error · address_unserviceable · payment_failed · other` (other needs a note).
Stored in `orders.cancel_reason` / `cancel_note` and on the event row's `meta`.

**Hooks for other domains** — `OrderCancelled` (after commit) carries `orderId`,
`customerId`, `from`, `reason`, `note`, `couponCode`, `paidTotal`:
- Marketing: reverse the `coupon_usages` row for `orderId` and decrement `used_count`.
- Risk: `customer_risk_profiles.cancelled_count++` for the order's phone (load the order).
- Finance/refunds: `paidTotal > 0` means money was taken online and is owed back.

## Payments (P4-PAY-01)

- `PaymentGateway` contract: `method()`, `initiate(Payment, PaymentContext)`, `verify(Payment)`,
  `refund(Payment, Money, reason)`. Drivers never write to the DB and are called **outside** any
  transaction (rule 4); their `GatewayResult` is then applied by `PaymentTransitions::apply()`.
- `PaymentGatewayRegistry` (AppServiceProvider): `cod` → `CashOnDeliveryGateway`. A new gateway
  is a driver class + one `register()` line (rule 5).
- `payments.status`: pending → initiated → authorised → paid, any open state → failed |
  cancelled | expired, and pending → paid directly. Terminal states never reopen; a retry is a
  new row. Same status = idempotent no-op (webhook replay). `paid` is refused unless the
  reported amount equals the payment's (rule 19, `PaymentAmountMismatch`).
- COD: opened `pending`; `initiate` is a no-op (no redirect); `CollectCodPayment` (courier
  collected) applies `pending → paid` through the same `apply()` an online verification uses.
- Actions: `InitiatePayment`, `ReconcileOnlinePayment` (re-query after a verified webhook or
  callback; an amount mismatch is flagged for review), `CollectCodPayment`. `refunds` / `refund_items` tables exist; the refund flow is Phase 5.

## Customer aggregates (P4-ORD-10)

`customers.orders_count` (non-cancelled orders), `delivered_orders_count` (delivered,
completed, partially_returned), `total_spent` (Σ grand_total − refunded_total over those),
`avg_order_value` (total_spent ÷ delivered count, half away from zero), `first_order_at` /
`last_order_at` (placed_at over all orders). A full recomputation every time, by the queued
listener `RefreshAggregatesOnOrderChange` (queue `reports`) on `OrderPlaced` and every
transition. Repair: `php artisan toymart:customers:rebuild-aggregates [--chunk=500]`.

## Admin API (read side)

Both need `orders.view`; every role without it gets 403 (role-matrix tests).

### `GET /api/v1/admin/orders`

Cursor-paginated (25), newest first. `meta.counts` = `{all, pending, on_hold, …}` under every
filter **except** `status` (the board's tabs). Rows show the customer name and a **masked**
phone only.

| Param | Values |
|---|---|
| `filter[status]` `filter[payment_status]` `filter[fulfillment_status]` | enum values above |
| `filter[source]` | web, admin, phone, facebook, whatsapp |
| `filter[risk_level]` | low, medium, high |
| `filter[payment_method]` | cod, sslcommerz, bkash, nagad, card, bank_transfer, cash |
| `filter[customer_id]` | id |
| `filter[placed_from]` `filter[placed_to]` | Y-m-d **Dhaka** dates, inclusive |
| `filter[search]` | order-number prefix, last 4+ phone digits, or name |
| `sort` | `created_at`, `grand_total` (± `-`), default `-created_at` |

Unlisted filter/sort or a bad value → 400 `bad-request`.

### `GET /api/v1/admin/orders/{order}`

Customer, shipping snapshot, totals, items, payments, timeline, risk. **PII masking** (rule 20):
without `customers.view_pii`, phones are `017****5678` and `address`, `landmark`, `postcode` are
`null` (`pii_masked: true`). `items[].cost_price_snapshot` only with `catalog.view_cost`.

## PlaceOrder as built (batch 5, P4-ORD-02)

`App\Domain\Ordering\Actions\PlaceOrder::handle(CheckoutData): Order`. The storefront contract
(request, `StorefrontOrder`, errors) is `docs/api/checkout.md`. `OrderFixtures::place()`
(tests/Feature/Ordering/Support) stays as a test-only shortcut for admin-side tests that need an
order without a cart.

```
POST /storefront/checkout  (Idempotency-Key required — `idempotent` middleware, rule 17)
outside the transaction (CheckoutRequest):
  validate the form; PhoneNumber::parse → E.164 (rule 30); district/upazila consistency
  (upazila may be null only for a city_option district)
BEGIN (PlaceOrder — the only DB::transaction)
  1. CartResolver::lock(token) — FOR UPDATE on the cart; a cart that already has an order
     → CartNotFound (404). A second checkout of the same cart waits here, then finds it ordered.
  2. PricingPipeline::price(PricingInput) — lines, the cart's coupon, district/upazila, phone
     and the phone's existing customer id (so per-phone coupon limits apply now).
     not isCheckoutReady() → CheckoutNotReady (422, per-field errors: cart / items.<id> /
       coupon / upazila_id or district_id)
     grandTotal ≠ expected_total → PriceChanged (409 price-changed). Never silently re-priced.
  3. StockReservations::reserve(lines, default location) — FOR UPDATE, ascending variant_id,
     all-or-nothing; InsufficientStock (409) lists every short line
  4. CheckoutCustomers::findOrCreate (by E.164 phone; createOrFirst for the first-order race;
     a soft-deleted customer is restored; an existing name is never overwritten) + address():
     reuse an identical address-book row, else add one (default shipping/billing if first)
  5. OrderRiskAssessor::assess(RiskInput) — computed before the INSERT so the row is written
     once (risk_score, risk_level, risk_flags {signals, hold_reasons, computed_at})
  6. OrderNumberGenerator::next(); INSERT orders (status pending; money columns from the
     breakdown; grand_total = subtotal − discount_total + shipping_charge + tax_total (§7.3);
     due_total = grand_total; address snapshot incl. landmark + geography ids and names;
     cart_id, utm/ip/user_agent, placed_at)
  7. OrderItemSnapshots::build → INSERT order_items with every snapshot and
     cost_price_snapshot = StockValuation::costBasis(stock_levels.avg_cost, variant.cost_price),
     written once (rule 7). recommendation_source = null: cart lines do not carry a placement
     yet (recommendation attribution adds it).
  8. PaymentTransitions::open(order, cod, grand_total)
  9. CouponUsages::record(...) — re-checks total and per-phone limits under the coupon lock;
     CouponRejected → 422 on `coupon`
 10. OrderTransitions::placed(order) → order_events "placed" + OrderPlaced (after commit)
 11. hold reasons present → verification_status pending and
     OrderTransitions::transition(order, on_hold, meta {reasons}) — never cancel (rule 24b)
COMMIT
after commit:
 12. MarkCartConverted::handle(cart_id, order_id) — the token stops resolving as a cart but
     still opens GET /storefront/orders/{number} for 30 days
 13. (P4-PAY-02) InitiatePayment for an online method — driver HTTP, never inside the
     transaction (rule 4). COD: nothing to call; unpaid until CollectCodPayment at delivery.
 14. listeners on OrderPlaced (notifications, order_financials, customer aggregates, search)
```

### Launch risk rule (rule 33b) — `App\Domain\Risk\Services\OrderRiskAssessor`

Our own order history only (no courier data yet). Signal `first_order` (weight 10) when the phone
has no earlier order (as the customer's phone or as a shipping phone). Hold reasons:

- `first_order_above_threshold` — first order with grand total ≥
  `config('risk.first_order_hold_threshold')`, default ৳3,000 (**owner confirmed 2026-11-13**, as
  are the §5.2 weights and the 40 / 70 level thresholds; env `RISK_FIRST_ORDER_HOLD_THRESHOLD`);
- `cod_advance_required` — the delivery quote asks for a COD advance, which staff arrange by phone;
- `high_risk_score` — score ≥ 70 (unreachable with today's single signal; ready for more);
- `watchlist` / `blacklisted` — staff put the phone on a list: **every** order from it is held
  (owner confirmed 2026-11-13 for the watch list).

The customer still sees `stage: placed`; risk is never shown to them.

**Verification queue (owner decision 2026-11-13).** `POST /risk/orders/{order}/verify` moves a held
order **on_hold → confirmed** (not back to `pending`): the verification call is the confirmation
call. It goes through the same `OrderTransitions` path as any confirm — `confirmed_at` stamped,
timeline row, `OrderConfirmed` after commit, so the customer's "order confirmed" message is sent.
Needs `risk.verify` **and** `orders.confirm`. A held order is never cancelled by the score (rules
23, 24b); `POST /risk/orders/{order}/reject` is the person's cancel.
