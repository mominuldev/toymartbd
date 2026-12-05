# Courier drivers

One section per provider. Each driver implements `App\Domain\Fulfilment\Contracts\CourierGateway`
and ships a `statusMap()` covering every documented provider status (rule 5). Booking runs in
queued jobs on the `courier` queue after commit (rule 4). See also `docs/api/shipments.md`.

<!-- Pathao section: added by the Pathao driver work (agent 2). -->

**Status meanings — owner confirmed 2026-11-13.** The mapping of every provider status onto our
`ShipmentStatus` (the Steadfast table below; `PathaoStatusMap::MAP` for Pathao) is kept exactly as
built, including the deliberate choices: `*_approval_pending` is not final (revenue waits for
`delivered`, rule 10), Steadfast `cancelled` is a courier return, and anything unrecognised goes to
`on_hold` for a human, never a guess.

**Rider.** Neither provider's official API carries the delivery rider's name or phone: Steadfast's
status responses and webhooks carry `delivery_status` only, and its `/trackings_by_invoice`
timeline has a `deliveryman_id` (an internal id, `null` in every published example) but no name or
number; Pathao's documented webhooks and `order/info` carry none either. Nothing is captured
automatically — staff record the rider on the shipment (`PATCH /shipments/{id}/rider`, see
`shipments.md`). Scraping the merchant portal for it is forbidden (rule 24a).

## Check connection (Settings › Couriers)

`POST /api/v1/admin/settings/couriers/{provider}/check` — one read-only call to the courier with the
**saved** credentials; it books nothing and never sets `verified` (rule 33a). Drivers opt in through
`App\Domain\Fulfilment\Contracts\ChecksConnection` (rule 5). Same permission as the credentials
(`settings.manage_integrations`), throttled to 6 a minute: Steadfast locks a key for an hour after ten
auth failures in five minutes.

| Driver | Call | Success |
|---|---|---|
| Steadfast | `GET /get_balance` | `connected` + `balance`, kept on `courier_providers.balance` / `balance_checked_at` |
| Pathao | token grant, then `GET /stores` | `connected` + `store_name` when `store_id` is one of the account's stores; `store_missing` / `store_not_found` otherwise; `sandbox: true` on the test server |
| Carrybee | `GET /api/v2/stores` | same as Pathao: `store_id` must be one of `data.stores[].id`; `sandbox: true` on `sandbox.carrybee.com` |

Other reasons: `no_credentials` (nothing is sent), `credentials_rejected` (401/403, or Pathao's token grant
refused — never retried), `unreachable` (timeout, 5xx, non-JSON), `unsupported`. Verified live against
Steadfast 2026-11-17 (balance ৳0); Pathao is covered by its real sandbox fixtures.

## Steadfast

**Status: fixture-only.** No merchant account exists and Steadfast has **no sandbox** (rule 33a).
The driver is built from Steadfast's published Postman collection
(<https://documenter.getpostman.com/view/26211192/2sAYJ1mhpk>), the official `steadfast-it`
Laravel package and a verbatim copy of its API guide — see
`docs/_research/agent3-appbyte-and-couriers.md` §6. It is tested only against the hand-authored,
unverified fixtures in `tests/Fixtures/Steadfast/` (each names its source). `courier_providers.verified`
stays `false`, and **production booking through Steadfast is refused** — by the driver itself
(`SteadfastGateway::bookingBlockedReason()`) as well as by the booking job.

| | |
|---|---|
| Driver | `app/Domain/Fulfilment/Drivers/Steadfast/SteadfastGateway.php` |
| Base URL | `https://portal.packzy.com/api/v1` (`STEADFAST_BASE_URL`; `portal.steadfast.com.bd` is dead) |
| Auth | `Api-Key` + `Secret-Key` headers on every call, from `courier_providers.credentials` (`api_key`, `secret_key`), encrypted |
| Location mapping | **None** — free-text address only (`requiresLocationMapping() = false`, §3.6) |
| Quote | **No price API.** Our stored rate card: zone base charge covers 1 kg, +`per_kg_charge` per started kg above (rule 32a — never Pathao's 2 kg). COD fee = `cod_fee_percent` × (COD − delivery charge) |
| Book | `POST /create_order` — `invoice` = our shipment ref (Steadfast enforces uniqueness, so a retry cannot double-book) |
| Bulk | `POST /create_order/bulk-order`, body `{"data": "<JSON-encoded array>"}`, ≤ 500 per request → chunked. Result is **submitted** only; ids are never taken from it (rule 24d) |
| Status | `GET /status_by_cid/{id}` |
| By invoice | `GET /trackings_by_invoice/{invoice}` (consignment id) + `GET /status_by_invoice/{invoice}` (status) — resolves a bulk-submitted shipment (`LooksUpByMerchantRef`) |
| Balance | `GET /get_balance` → `current_balance` (can be negative) |
| Fraud lookup | `GET /fraud_check/score/{phone}` (official). Called as soon as credentials are stored — `verified` gates booking only; with no credentials `CourierHistoryLookup::forPhone()` answers `connected: false` (rule 33b). Returns whole-percent `delivery_ratio` / `cancellation_ratio` (stored as 0–1 fractions), `total_reports` and a `volume_range` band — **no parcel counts** (they stay null). A 401/403 is `credentials_rejected`; a body without both ratios is `provider_error`, never zeros. The old `GET /fraud_check/{phone}` answers all-zero counts since 2026-09-27 and must not be called. Observed live 2026-11-17; Steadfast's own `score`/`level` were null (`scoring_disabled: true`) and live only in `raw` |
| Webhook | `Authorization: Bearer <webhook_secret>` (official package). `X-Signature` HMAC-SHA256 of the raw body is checked when present (third-party sources only). Only `notification_type = delivery_status` becomes an event — a trigger to re-query `status()`; the body's money fields are never trusted (rule 19) |

### Field handling

- `recipient_phone`: 11 national digits (`01XXXXXXXXX`) from our E.164; an invalid number is refused locally.
- `recipient_address`: our address line plus `(Landmark: …)` (rule 31). The older guide caps the address at
  250 characters; if the landmark would overflow it, the landmark moves to the head of `note`. An address
  line alone over 250 characters is refused rather than cut by the courier.
- `{ } ; < >` are replaced with spaces before sending (Steadfast does it anyway).
- `consignment_id` is an integer on the wire and a **string** everywhere in our code (§3.6).
  `tracking_code` is uppercase hex of **variable length** (8–15 seen) and is never length-validated.

### Errors

| Answer | Driver behaviour |
|---|---|
| Timeout / connection error, 5xx, 429, non-JSON or consignment-less 200 | **Thrown** (`SteadfastUnavailable`) — the job retries; the unique invoice makes it safe |
| 401 / 403 | Returned as a refusal and **not retried** — ten auth failures in five minutes lock the key for an hour |
| Other 4xx | Returned as a refusal with the provider's message |
| Bulk entry with an `error` | That invoice is left out of `refs`; the error (double-decoded JSON string) is reported |

### Status map

Every value in the guide's verbatim table, plus the return-progress values reported only by
`/status_with_return_status_by_cid` and the newer guide's `exceptional`. `in_transit` is **not** a
Steadfast value (it appears only in fabricated sources). Anything unrecognised → `on_hold` for a
human, never a guess. Source of truth in code: `SteadfastStatusMap::MAP`.

| Steadfast `delivery_status` | Steadfast's description | Our `ShipmentStatus` | Why |
|---|---|---|---|
| `in_review` | Order is placed and waiting to be reviewed | `booked` | Always the status at creation |
| `pending` | Not delivered or cancelled yet | `in_transit` | Steadfast reports no separate pickup state |
| `hold` | Consignment is held | `on_hold` | |
| `delivered_approval_pending` | Delivered, waiting for admin approval | `out_for_delivery` | Not final until Steadfast confirms; revenue waits for `delivered` (rule 10) |
| `partial_delivered_approval_pending` | Delivered partially, waiting for approval | `out_for_delivery` | As above |
| `cancelled_approval_pending` | Cancelled, waiting for approval | `on_hold` | Needs a human until confirmed |
| `unknown_approval_pending` | Unknown pending status; contact support | `on_hold` | |
| `delivered` | Delivered and balance added | `delivered` | |
| `partial_delivered` | Partially delivered and balance added | `partially_delivered` | |
| `cancelled` | Cancelled and balance updated | `returned` | A courier return (§4.4): the parcel was with Steadfast |
| `unknown` | Unknown status; contact support | `on_hold` | |
| `partial_delivered_return_processing` / `_rider_assigned` / `_received` | Return leg of a partial delivery | `partially_delivered` | |
| `cancelled_return_processing` / `_rider_assigned` / `_received` | Return leg of a cancellation | `returned` | |
| `exceptional` | Lost, damaged or off the normal path (newer guide only) | `on_hold` | Handled defensively |

**Owner decision (2026-11-13):** the owner approved this mapping. That covers Steadfast's
`cancelled` → `returned`, and the `*_approval_pending` statuses not counting as delivered
until Steadfast approves them.

`status_by_trackingcode` may answer `in review` with a space; case, spaces and hyphens are
normalised to underscores before lookup.

### Unverified until a merchant account exists

- The shape of a `create_order` validation error (our fixture guesses Laravel's 422 body; the driver does not depend on it).
- Whether `cod_amount` as a decimal string (`"1060.00"`) is accepted (the official example sends `"3010"`).
- Webhook `X-Signature`, `Idempotency-Key` and retry timing (third-party only); the 60-second status cache; rate limits.
- Return charge: Steadfast's own pages contradict each other (agent4 §3.3) — `return_charge` stays a placeholder.
- The first live run: `get_balance` to validate credentials, then a real `create_order` with `cod_amount: 0`, cancelled
  immediately (research §6.1). Only after that does `verified` flip.

## Carrybee

**Status: fixture-only, unverified.** Built from Carrybee's own *Developers' API v2.0* reference,
captured 2026-12-05 from the signed-in merchant portal into `docs/_research/carrybee-api.md` — an
official, key-authenticated API, never a portal login (rule 24a). No booking has gone through it;
the fixtures in `tests/Fixtures/Carrybee/` are hand-authored from the documented shapes (every file
is `documented.*`). Carrybee **has** a sandbox: re-capture the fixtures there before verifying.
The row is seeded `is_active = false`, `verified = false` (rule 33a).

| | |
|---|---|
| Driver | `app/Domain/Fulfilment/Drivers/Carrybee/CarrybeeGateway.php` |
| Base URL | sandbox `https://sandbox.carrybee.com`, live `https://developers.carrybee.com`, paths under `/api/v2`. Live only when the row says `settings.environment = production` **and** `CARRYBEE_SANDBOX=false` |
| Auth | `Client-ID`, `Client-Secret`, `Client-Context` headers on every call, from `courier_providers.credentials` (`client_id`, `client_secret`, `client_context`, plus `store_id`), encrypted. Issued per business and per environment; no env fallback |
| Location mapping | **Required** — `city_id` / `zone_id` / optional `area_id` from a human-mapped `courier_locations` row. Carrybee would geocode a bare address (and offers `/address-details`, `/area-suggestion`), but that is guessing a zone (rule 32): unmapped → refused |
| Location sync | `GET /cities` → `/cities/{id}/zones` → `/cities/{id}/zones/{id}/areas` (no flat list documented), paced by `CARRYBEE_SYNC_DELAY_MS` |
| Quote | **No price API** (the fee arrives only on the create response and `order.created`/`order.updated`). Our stored rate card, like Steadfast; COD fee = `cod_fee_percent` × COD. The seeded card is a **placeholder**, including its 1 kg step — Carrybee's tariff is not published |
| Book | `POST /orders` — `delivery_type` 1 (Normal), `product_type` 1 (Parcel), weight in **grams** (≤ 25,000), `collectable_amount` whole taka (≤ 100,000), phone as `01XXXXXXXXX`, address 10–200 chars with the landmark appended (or moved to `special_instruction` when it would not fit, rule 31) |
| Bulk | `POST /orders-bulk`, a bare JSON array → 202, no ids. **Submitted** only (rule 24d); all-or-nothing preflight. No size cap is documented, so no chunking |
| Status | `GET /orders/{consignment_id}/details` → `transfer_status`, `collected_amount`, `delivery_fee`, `updated_at` (ISO 8601) |
| By merchant ref | the same endpoint "accepts the Carrybee consignment ID or the merchant tracking ID" (`LooksUpByMerchantRef`) — resolves bulk-submitted and uncertain bookings |
| Webhook | `X-CB-Webhook-Integration-Header` carries the **shared secret** we set on both sides — not an HMAC (same class as Pathao, rule 24c), so every event is only a trigger to re-query `status()`. Every response is a **202** that echoes the header with the exact secret; it is echoed **only** to a request that presented it (a forged request's 401 carries nothing). `order.create-failed` and the integration check carry no consignment and are acknowledged and dropped |

### Status map

Every documented webhook event (`CarrybeeGateway::statusMap()`), normalised by `key()` so
`order.delivery-on-hold`, `Delivery On Hold` and `delivery_on_hold` read the same:

| Carrybee | Ours |
|---|---|
| `created`, `updated`, `pickup-requested`, `assigned-for-pickup` | `booked` |
| `picked` | `picked_up` |
| `at-the-sorting-hub`, `on-the-way-to-central-warehouse`, `at-central-warehouse`, `in-transit`, `received-at-last-mile-hub` | `in_transit` |
| `assigned-for-delivery` | `out_for_delivery` |
| `pickup-failed`, `delivery-on-hold`, `delivery-failed` | `on_hold` |
| `pickup-cancelled` | `cancelled` |
| `delivered`, `paid`, `exchange` | `delivered` |
| `partial-delivery` | `partially_delivered` |
| `returned`, `paid-return`, `returned-at-sorting`, `returned-in-transit`, `returned-to-merchant` | `returned` |

These mirror the owner-approved Pathao choices; **Carrybee's own meanings have not been confirmed
by the owner.** Anything else is refused with `CarrybeeException::unknownStatus`, never mapped by
resemblance.

### Unverified until the sandbox or a merchant account is used

- The `transfer_status` vocabulary of order details — the page shows only `"string"`. The map assumes it
  shares the webhook event names; an unknown value fails loudly.
- Whether `merchant_order_id` is unique-enforced (if not, a retried timeout could double-book; a 2xx we
  cannot read is already treated as uncertain and resolved by merchant ref, never re-posted).
- The integration check's event name, webhook retry timing, and rate limits; the bulk size cap.
- Whether the details endpoint's "merchant tracking ID" is our `merchant_order_id`.
- The real tariff and COD-fee basis (`cod_fee: 15` in the examples looks flat, not a percentage).
- Cancellation (`POST /orders/{id}/cancel`), reverse pickup and exchange are documented but not wired: the
  `CourierGateway` contract has no such operations yet.

## RedX

**Status: fixture-only, unverified.** Built from RedX's own public developer page
(https://redx.com.bd/developer-api/, OpenAPI `v1.0.0-beta`), captured 2026-12-05 into
`docs/_research/redx-api.md` — an official, token-authenticated API, never a portal login (rule
24a). No parcel has gone through it; the fixtures in `tests/Fixtures/Redx/` are hand-authored from
the documented samples (every file is `documented.*`). RedX **has** a sandbox: re-capture the
fixtures there before verifying. The row is seeded `is_active = false`, `verified = false`
(rule 33a).

| | |
|---|---|
| Driver | `app/Domain/Fulfilment/Drivers/Redx/RedxGateway.php` |
| Base URL | sandbox `https://sandbox.redx.com.bd`, live `https://openapi.redx.com.bd`, paths under `/v1.0.0-beta`. Live only when the row says `settings.environment = production` **and** `REDX_SANDBOX=false` |
| Auth | `API-ACCESS-TOKEN: Bearer <jwt>` on every call. `courier_providers.credentials` holds `api_token` (pasted with or without `Bearer `) and `store_id` (the numeric pickup store), encrypted. Separate tokens per environment, issued from the merchant panel's Developer APIs page |
| Location mapping | **Required** — RedX books by `delivery_area_id`. `GET /areas` is one flat list; each area becomes a zone-level `courier_locations` row under its division (`external_zone_id` = area id). `/areas?district_name=` / `?post_code=` are never used to pick an area (rule 32): unmapped → refused |
| Quote | **A real price API:** `GET /charge/charge_calculator` (delivery area, the pickup store's area — fetched from `/pickup/store/info/{id}` and cached a day — cash amount, weight in grams) → `deliveryCharge`, `codCharge` |
| Book | `POST /parcel` — phone `01XXXXXXXXX`, landmark appended to `customer_address` (rule 31), `cash_collection_amount` whole taka as a string, `parcel_weight` in grams, `value` = declared value, `pickup_store_id`, `merchant_invoice_id` = our order ref. Answer: `tracking_id` only (the charge arrives on parcel info) |
| Bulk | **None documented** — `supportsBulk() = false`, so bulk requests book parcel by parcel |
| Status | `GET /parcel/info/{tracking_id}` → `parcel.status`, `parcel.charge`, `parcel.delivery_type` |
| Check connection | `GET /pickup/stores`; the saved `store_id` must be one of them |
| Webhook | RedX signs nothing; its docs say credentials go "in the query parameters of the URL". Register `…/webhooks/couriers/redx?token=<webhook secret>`; `VerifiesWebhookQuery` compares the query in constant time, a header never counts. The token is never stored on the receipt, and the log/Sentry scrubber redacts `token=` in URLs. Every event is only a trigger to re-query `status()` (rules 19, 24c) |

### Status map

| RedX | Ours |
|---|---|
| `pickup-pending` | `booked` |
| `ready-for-delivery` ("Parcel received from merchants") | `picked_up` |
| `delivery-in-progress` | `out_for_delivery` |
| `delivered`, `paid` | `delivered` (`partially_delivered` when `delivery_type = partial-delivery`) |
| `agent-hold`, `agent-area-change` | `on_hold` |
| `agent-returning`, `returned` | `returned` |

**Not confirmed by the owner.** Anything else is refused with `RedxException::unknownStatus`.

### Unverified until the sandbox or a merchant account is used

- The full `parcel.status` vocabulary (only 9 values are on the page), the error body shape, and field lengths.
- The `parcel_weight` unit on create ("kg, g") — we send grams, as info and the calculator use.
- Whether `merchant_invoice_id` is unique-enforced (a 2xx we cannot read is treated as an uncertain booking and never re-posted; RedX documents no lookup by invoice, so it needs a human).
- Webhook retry timing and the expected response code.
- Cancellation (`PATCH /parcels` with `property_name = status`) and pickup-store creation are documented but not wired.
