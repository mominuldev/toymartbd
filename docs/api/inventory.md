# Admin inventory API

`/api/v1/admin/inventory/*` — the stock overview, append-only ledger and adjustments
(06-admin-feature-checklist §2.7; Figma B · 14 Inventory `241:39494`, B · 15 Stock movement
ledger `241:39993`). Reads need `inventory.view`; cost and value figures additionally
`catalog.view_cost`; adjustments need `inventory.adjust`. Filters are an explicit allowlist:
an unlisted filter, a `sort`, or a bad value is a 400 `bad-request`. The full schema is in
`openapi.json`.

| Endpoint | Purpose |
|---|---|
| `GET /inventory/summary?filter[location_id]=` | Stat cards, location cards, tab counts for one location (default location when omitted) |
| `GET /inventory/stock?filter[location_id,state,search,product_id,variant_id]=` | One row per variant at the location, cursor-paginated |
| `GET /inventory/stock/export?format=csv\|xlsx&filter[…]=` | The same list as a file: every row, same filters and order (`inventory.view`; cost columns with `catalog.view_cost`) |
| `POST /inventory/replenishment/quote` | The bulk bar's plan for selected variants: need, order quantity, what each other location can send (`inventory.view`, read-only) |
| `GET /inventory/low-stock-count` | The Inventory nav badge: `{location_id, count}` low-stock variants at the default location |
| `GET /inventory/movements` | The append-only ledger |
| `GET /inventory/movements/reconciliation` | Opening / in / out / closing and the ledger-vs-levels check |
| `POST /inventory/adjustments` | A stock adjustment (`Idempotency-Key` required) |

## Stock states

On `available = on_hand − reserved` at the location, computed by `StockOverview` — the admin
never derives a state.

| State (`filter[state]`, row `state`) | Rule |
|---|---|
| `out` | `available ≤ 0` |
| `low` | `0 < available ≤ reorder_point` |
| `overstock` | `reorder_quantity > 0` **and** `available > reorder_point + 2 × reorder_quantity` |
| `idle` (tab only) | `on_hand > 0` and no movement at the location for 90 days |

**Overstock is an owner decision pending** (DATABASE-DESIGN §3.2, 2026-11-18): there is no
max-stock column, so the rule reuses the two planning figures already on `stock_levels` —
more than two full reorders above the reorder point. A variant without a reorder quantity is
never overstock. The summary's `counts.overstock` uses the same rule.

## Incoming stock

Each stock row carries `incoming` — units on open purchase orders (`ordered` or
`partially_received`) delivering to **this** location that have not been received yet — and
`incoming_expected`, the earliest `expected_date` among them (Y-m-d, null when none is set).
Admin product variants carry the same figure across all locations as `stock.incoming`.

It is computed on read from `purchase_items` (`App\Domain\Purchasing\Services\IncomingStock`),
not stored (DATABASE-DESIGN §3.2). It is never part of `on_hand`, `available`, the stock
state, replenishment `need`, a transfer suggestion, or anything a customer can buy. Drafts,
cancelled and closed-short POs contribute nothing. Its one use beyond display is the
purchase-order suggestion: `order_quantity` is net of it (below, owner decision 2026-11-29).

## Other branches and transfers

Each stock row carries `elsewhere`: one entry per other active location, default first, with
`code`, `on_hand` and `available` (zeros where the location holds no level row).

Replenishment figures (`App\Domain\Inventory\Services\Replenishment`, 2026-11-28 — the
Inventory premium redesign, Figma section `687:55210`), all on `available = on_hand − reserved`:

| Field | Rule |
|---|---|
| `need` | Units that bring a `low` or `out` row back above its reorder point: up to `reorder_point + reorder_quantity` when a reorder quantity is set, else up to `reorder_point + 1`. 0 when the row is not short. |
| spare (at a source) | `max(0, available − that location's own reorder_point)` — a suggestion never leaves the source short. |
| `transfer_from` | For a short row, the other location with the most spare (location order on a tie): `{location_id, code, available, quantity}` with `quantity = min(need, spare)`; `null` when the row is not short or nobody has spare. |
| `order_quantity` | Units a **new** purchase order should bring in, net of `incoming` at this location (owner decision 2026-11-29): 0 when `incoming > 0` and `incoming ≥ need`; otherwise `max(0, max(need, reorder_quantity) − incoming)`. With nothing on order it is `max(need, reorder_quantity)` as before; 0 when nothing is set. |
| `covered_by_incoming` | `true` when a purchase order would be suggested but for the units already on order — the admin shows "N already on order" instead of Create PO (the row menu keeps Create purchase order for a deliberate extra order, unprefilled, with that hint). |

Examples (reorder point 12, reorder quantity 10, available 6 → need 16): nothing on order → 16;
10 on order → 6; 16 or more on order → 0 and `covered_by_incoming`.

**Why transfers ignore incoming.** A unit on a PO is not on the shelf: it cannot be packed for
an order waiting now, and suppliers deliver late or short. `need`, `transfer_from` and the
quote's source lines therefore stay on `available`, so a covered row still gets its transfer
suggestion when a branch has spare. Only the purchase order — which would otherwise duplicate
stock already coming — nets it off. A healthy row with something on order also suggests 0
(no reorder batch on top of an open PO).

The AI restock forecast (`/ai/restock`) already subtracted open PO units, store-wide
(`suggested_order = … − in_stock − open PO units`); it is unchanged.

Inventory reads incoming through its own `Inventory\Contracts\IncomingPurchases`, which
Purchasing's `IncomingStock` implements (bound in `AppServiceProvider`) — Inventory may not
import Purchasing (deptrac).

These are suggestions, never reservations: `TransferStock` re-checks availability at the
source against the locked rows (rule 9), so a stale suggestion is a 422 there.

### `POST /inventory/replenishment/quote`

Body `{location_id?: int, variant_ids: int[1..100]}` (`location_id` defaults to the default
location; ids distinct). Response `InventoryReplenishmentQuote`:

- `lines[]` — per variant, in the order sent: `variant_id, sku, on_hand, reserved, available,
  reorder_point, reorder_quantity, state, need, incoming, order_quantity,
  covered_by_incoming` (`incoming` and `covered_by_incoming` added 2026-11-29; `order_quantity`
  is net of incoming, as on the stock row).
- `short` — how many selected variants have `need > 0`.
- `sources[]` — every other active location, best first (most short variants covered in
  full, then most units, then location order): `location_id, code, name, name_bn, units,
  covers, covers_all, lines[] {variant_id, available, spare, quantity}`.
- `suggested_source_id` — the first source with `covers_all` ("Chattogram has stock for all
  selected"), or `null`.

**Bulk actions reuse the existing write endpoints** — there is no parallel bulk path:

- *Transfer the selection*: send a source's lines with `quantity > 0` as
  `POST /inventory/transfers` (`from_location_id` = the source, `to_location_id` = the quote's
  `location_id`; up to 100 lines, `Idempotency-Key`, `inventory.transfer`).
- *Create a purchase order for the selection*: `POST /purchases` with each line's
  `order_quantity` > 0 — lines open POs already cover are left out, and the bar says how many
  (draft PO, up to 200 lines, `purchasing.create`); the supplier and unit
  costs come from the PO form, with `POST /purchases/quote` adding `last_unit_cost` per
  supplier — only with `catalog.view_cost` (audit FU-A2).

**Cost in the purchasing previews (audit FU-A2, 2026-12-21).** The two quotes gate cost exactly as
the saved PO and receipt do, with `InventoryVariantPart::canViewCost` (`catalog.view_cost`), and
carry `cost_visible`. `POST /purchases/quote` (`purchasing.create`) always returns the totals of the
unit costs the user typed; `lines[].last_unit_cost` — the supplier's last price — is null without
the permission. `POST /purchases/{id}/receipts/quote` (`purchasing.receive`) always echoes the
extra costs typed (`freight`, `labour_cost`, `customs_duty`, `other_cost`, `landed_total`) and the
units; `goods_value`, `payable_amount` and each line's `unit_cost`, `line_value`,
`allocated_cost`, `landed_unit_cost`, `avg_cost_before`, `avg_cost_after` are null without it, and
the receive drawer says those are hidden. Every default role holding either permission also holds
`catalog.view_cost`; this guards custom roles (rule 20b), which would otherwise see supplier prices
and average cost while escaping the money 2FA rule (20a).

### `GET /inventory/stock/export`

The stock list's filters and allowlist (`location_id`, `state`, `search`, `product_id`,
`variant_id`; anything else, or a `sort`, is a 400) plus `format=csv` (default) or `xlsx`.
Columns: `sku, product_name, product_name_bn, variant_name, location_code, on_hand,
reserved, available, reorder_point, reorder_quantity, state, incoming, need, order_quantity,
transfer_from, transfer_quantity`, then `unit_cost, value` with `catalog.view_cost`, then
`available_<code>` for each other active location. CSV is UTF-8 with a BOM (Bangla opens in
Excel); `order_quantity` is net of `incoming` as on the list; text cells are guarded against formula injection (`Spreadsheet`). File name
`stock-<location code>-<Dhaka date>.<format>`. Needs `inventory.view` (`StockPolicy::export`),
the same as the list — no new permission.

## Nav badge

`GET /inventory/low-stock-count` is one COUNT with the Low stock tab's rule, cached per
location (at most 5 minutes) and dropped whenever a stock level changes
(`StockLevelChanged` → `ForgetLowStockCount`) or reorder levels are set.

## Purchasing › supplier payments

| Endpoint | Purpose |
|---|---|
| `GET /suppliers/{supplier}/payments` | Payments, newest first, cursor-paginated (`finance.view`). Each carries `reversal` (null, or `{id, amount, reversed_on, reason, reversed_by, created_at}`) |
| `POST /suppliers/{supplier}/payments` | Record a payment (`finance.record_supplier_payments`, `Idempotency-Key`) |
| `POST /suppliers/{supplier}/payments/{payment}/reverse` | Reverse a mistaken payment (`finance.record_supplier_payments`, `Idempotency-Key`) |

**Reversing a payment** takes `{ "reason": "…" }` (required, 3–500 characters) and returns the
payment (201) with its `reversal`. The payment row is never edited or deleted (rule 8):
the server writes a reversal dated today (Dhaka) for the full amount and, after commit, the
mirror ledger entry — `supplier_payment`, direction `in`, cash, not revenue, source
`supplier_payment_reversal`. The original keeps its own day; the P&L never moves. The PO it
paid against gets its `paid_amount` / `due_amount` back, and the supplier's `balance.paid`
drops by the amount. Errors: 403 `forbidden` without the permission; 404 when the payment
belongs to another supplier; 409 `conflict` when it has already been reversed (once only; a
reversal cannot itself be reversed); 422 without a reason. Audited as
`supplier_payment_reversed` (activity log, area Finance).
