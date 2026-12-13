# Unfinished orders (P10, 2026-12-13)

Checkouts that left a phone number (or belong to a signed-in customer) but were never placed, listed for
staff to **call**. Figma: B · 02b Unfinished orders `789:76264` (section `789:76263`, page 07). Admin:
Orders › Unfinished (`/admin/orders/unfinished`).

Nothing here messages a customer. The one automatic SMS reminder per cart is the separate abandoned-cart
recovery (`docs/api/cart-recovery.md`): consent-only, quiet hours respected. The two read the same
`carts` rows independently and never write to each other.

## Which carts are listed — `Ordering\Queries\UnfinishedOrders`

A cart is on the list when it is not merged, has items, has `carts.phone` **or** a `customer_id`, and
changed within `unfinished_orders.window_days` (7), and either:

- **open** — not converted, idle for at least `unfinished_orders.idle_minutes` (30), not expired, and no
  non-cancelled order was placed since the cart last changed by the same phone (`orders.shipping_phone`)
  or the same customer; or
- **converted** — the cart became an order (`converted_at`), and either staff created that order from
  it (`recovered_order_id`) or a call was logged on it.

Config `config/unfinished_orders.php` (`UNFINISHED_ORDERS_IDLE_MINUTES`, `UNFINISHED_ORDERS_WINDOW_DAYS`)
— **placeholders for the owner**.

Status, derived, never stored:

| status | when |
|---|---|
| `converted` | `converted_at` set |
| `not_contacted` | open, no call logged |
| `dropped` | open, latest call outcome is `not_interested` or `wrong_number` |
| `follow_up` | open, any other latest outcome |

## Endpoints (`orders.view` to read, `orders.update` to log a call)

| Method | Path | Notes |
|---|---|---|
| GET | `/api/v1/admin/unfinished-orders/summary` | counts per status, `open`, `open_value`, `oldest_not_contacted_at`, `recovered`, `recovered_placed`, `recovered_delivered`, `idle_minutes`, `window_days` |
| GET | `/api/v1/admin/unfinished-orders` | cursor, 25 a page. `filter[status]` (one of the four) and `filter[search]` (name, or phone digits — `017…` and `8801…` both work); any other filter is a 400 |
| GET | `/api/v1/admin/unfinished-orders/{cart}` | `{unfinished, lines, follow_ups}`; 404 when the cart is not on the list |
| POST | `/api/v1/admin/unfinished-orders/{cart}/follow-ups` | `{outcome, note?, callback_at?}` → 201 `CartFollowUp`; 409 when the cart is closed |

`outcome`: `no_answer`, `switched_off`, `call_back` (needs a future `callback_at`), `will_order`,
`not_interested`, `wrong_number`. `cart_follow_ups` is insert-only.

**Money (rule 1, rule 10).** `cart_value` is the cart's last server-priced `subtotal − discount_total`,
before delivery. A line's `price` in the detail is the variant's current price, shown for reference; the
order composer quotes the real order on the server. `recovered_placed` (non-cancelled orders) and
`recovered_delivered` (delivered/completed) are separate figures — never add them.

**PII (rule 20).** `phone` is always masked (`017****5678`); `phone_e164` is sent only with
`customers.view_pii`, and the admin's Call button needs it.

## Creating the order

"Create order" opens the composer at `/orders/new?cart_id={cart}`: still-sellable lines, the phone and
the name fill in, and the source is `phone`. `POST /orders` takes `source_cart_id`; `PlaceManualOrder`
locks the cart (`Cart\Actions\ClaimCartForStaffOrder`) in the same transaction and closes it
(`converted_at`, `recovered_order_id`), so the customer cannot check the same cart out again. A cart that
is already converted, merged or gone is a 409 `conflict` with a `source_cart_id` field error, and no
order is written.

## Not built

- The Figma "Reached" column (which checkout step the customer got to): carts do not record the step.
- Assigning a call to a staff member, and a reminder at `callback_at` — the time is stored and shown only.

Tests: `tests/Feature/Orders/UnfinishedOrdersTest.php`, `resources/js/admin/features/orders/unfinished.test.tsx`.
