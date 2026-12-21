# 06 — Follow-up review of the code the first audit did not read (Batch 9, 2026-12-21)

Scope: everything AUDIT §3 and `01-commerce-core.md` §1 listed as "not reviewed" — payment gateway drivers,
the promotion/coupon engines and cart, the risk scorer and BD Courier client, stock transfers and
adjustments, POS held sales and drawers, the ~297 API Resources, the Inbox drivers, the Reporting query
bodies, and the storefront repository's ISR and e2e (`toymartbd-storefront` at `059f88d`).

Method: four read-only reviewers, one per area, each reading the bodies in full against CLAUDE.md's
numbered rules; the Resources by a systematic grep sweep (described below). **No application file was
changed for these findings and no test was run for them.** "Verified" means the code path was traced line
by line; "suspected" means plausible from the code but not proven (no test, timing or provider call made).
Items already in reports 01–05 are cited by ID, not repeated.

No finding met the bar for an in-batch fix (CRITICAL money/security with a tiny obvious fix), so none was
fixed here. FU-P1 (HIGH) is the first candidate for the next batch; FU-X1 and FU-P2/P3 next.

---

## Summary — 36 findings: 1 HIGH, 10 MEDIUM, 25 LOW

| ID | Sev | Status | Title |
|---|---|---|---|
| FU-P1 | HIGH | verified (code path); bKash timing suspected — **fixed 2026-12-21** (branch `phase-10/review-b7-b8-b9`) | A bKash refund whose outcome is unknown is returned as `failed`, so staff can pay it again |
| FU-P2 | MEDIUM | verified — **fixed 2026-12-21**  | The expiry sweeper treats "provider unreachable" as "unpaid"; a captured bKash payment it closes is never re-checked |
| FU-P3 | MEDIUM | verified — **fixed 2026-12-21**  | Refunds of POS counter tenders (bKash, Nagad, Card) can never be paid |
| FU-X1 | MEDIUM | verified (not exercised) — **fixed 2026-12-21**  | Live chat links a customer by a typed phone; auto-answers then disclose that customer's order (rule 22 reduced to "phone only") |
| FU-Q1 | MEDIUM | verified — **fixed 2026-12-21**  | Marketing ROI counts RTO (never-delivered) coupon orders as delivered, at full grand total |
| FU-Q2 | MEDIUM | verified — **fixed 2026-12-21**  | The coupon/promotion usage report calls `grand_total` "revenue" and disagrees with Marketing ROI on "delivered" |
| FU-Q3 | MEDIUM | verified — **fixed 2026-12-21**  | For ranges over 92 days, today's finance figures freeze at their 01:00 Dhaka value |
| FU-Q4 | MEDIUM | verified — **fixed 2026-12-21**  | The shared POS walk-in customer is treated as one real customer in customer analytics |
| FU-Q5 | MEDIUM | verified — **fixed 2026-12-21**  | Four different definitions of "new customer" (extends A-6) |
| FU-Q6 | MEDIUM | suspected (scale) — **fixed 2026-12-21**  | Customer analytics and the customer list aggregate every order and customer per request |
| FU-Q7 | MEDIUM | suspected (scale) — **fixed 2026-12-21**  | Product analytics loads every active product and stock level per request |
| FU-S1 | LOW (MEDIUM if refunds are paid from the till) | suspected | Drawer expected cash ignores cash paid out (refunds) — needs an owner answer — **fixed 2026-12-21** (owner: refunds are never paid from the till)  |
| FU-P4 | LOW | verified — **fixed 2026-12-21** | The refund cap ignores refunds still `processing` |
| FU-P5 | LOW | suspected | Lock lifetimes shorter than the worst-case work they guard (bKash callback, token) — **fixed 2026-12-21** |
| FU-P6 | LOW | verified | SSLCommerz `risk_level` is stored but never acted on — **fixed 2026-12-21** |
| FU-P7 | LOW | suspected | The SSLCommerz signature check does not require `tran_id`/`status`/`val_id` to be signed — **fixed 2026-12-21** |
| FU-P8 | LOW | verified | The bKash query accepts an answer without `merchantInvoice` — **fixed 2026-12-21** |
| FU-R1 | LOW | verified | BD Courier base URL is any https host — the saved key and phones can be sent elsewhere — **fixed 2026-12-21** |
| FU-R2 | LOW | suspected | An empty BD Courier `data` container is stored as a real answer and shows as zeros — **fixed 2026-12-21** |
| FU-M1 | LOW | verified gap, suspected race | A first-order-only coupon is never re-checked under a lock — **fixed 2026-12-21** |
| FU-M2 | LOW | suspected | Signing in takes over another customer's open cart if its token is presented — **fixed 2026-12-21** |
| FU-M3 | LOW | verified | Merging a guest cart ignores `Cart::MAX_LINES` — **fixed 2026-12-21** |
| FU-I1 | LOW | verified (timing) | The reserved-drift check reads two unsynchronised snapshots and can raise false alerts — **fixed 2026-12-21** |
| FU-I2 | LOW | suspected | Deactivating a location races a transfer into it — **fixed 2026-12-21** |
| FU-S2 | LOW | theoretical | Every anonymous POS sale locks the single walk-in customer row — **fixed 2026-12-21** |
| FU-A1 | LOW | verified | POS resources return the full customer phone to any `pos.use` holder, bypassing `customers.view_pii` — **fixed 2026-12-21** |
| FU-A2 | LOW | verified | Purchase and receipt quotes return cost figures without `catalog.view_cost` — **fixed 2026-12-21** |
| FU-A3 | LOW | verified (cost) | The audit log shows cost, capital and refund amounts to `audit.view` — **fixed 2026-12-21** |
| FU-A4 | LOW | verified | Tracking-event detail returns Meta CAPI `ph`/`em` — unsalted SHA-256, reversible for BD numbers — **fixed 2026-12-21** |
| FU-X2 | LOW | verified — **fixed 2026-12-21**  | The staff AI draft for a live-chat thread includes the unverified-linked customer's orders |
| FU-X3 | LOW | suspected | An inbox send can go twice when the provider accepts it and the client times out — **fixed 2026-12-21** |
| FU-Q8 | LOW | verified | The visitor funnel shows returned-undelivered orders as "in progress" forever — **fixed 2026-12-21** |
| FU-Q9 | LOW | verified | Sales "delivered value / AOV" is `grand_total` of a cohort that includes returned orders — **fixed 2026-12-21** |
| FU-W1 | LOW | verified | Revalidation tags drift between the two repos (`seo-settings` never sent) and no test checks them — **fixed 2026-12-21** |
| FU-W2 | LOW | verified | Replying to or moderating a review purges the whole storefront (A-3 residue) — **fixed 2026-12-21** |
| FU-W3 | LOW / INFO | verified | Product, category, brand and blog term pages render per request (extends F-21) — **fixed 2026-12-21** |

---

## Payment gateways (FU-P)

### FU-P1 HIGH: bKash refund with an unknown outcome becomes `failed`, so it can be paid twice — fixed 2026-12-21 (PROGRESS, combined branch)
- **Where:** `app/Domain/Payment/Gateways/Bkash/BkashGateway.php:237-249`, `:296-316`; `app/Domain/Ordering/Actions/Returns/PayRefund.php:75, 96-101, 144-148`.
- **Evidence:** a timeout, 5xx, unreadable answer, or a 2xx without `refundTransactionStatus: Completed` goes to `refundByStatus()`, which returns `RefundStatus::Failed` both when the status call itself fails (`'refund_status_checked' => false`) and when the status list does not yet show the refund. `PayRefund` accepts `Failed` as payable again, and each retry posts a new refund. This contradicts PayRefund's own contract ("never `failed` (staff could pay it again)") and the SSLCommerz driver's `refundOutcomeUnknown()`, which stays `processing`. bKash does not implement `ChecksRefundStatus`, so nothing polls it later.
- **Impact:** if bKash processed the first request but its status API lagged or was down, a staff retry refunds the customer twice (bounded by bKash's `maxRefundableAmount`). The lost refund never reaches the ledger. C-1's new refund flow (Batch 9) sends more refunds down this path.
- **Fix:** return `Processing` with `review => outcome_unknown` for every unknown outcome; keep `Failed` for a definite error code. Implement `ChecksRefundStatus` (`/refund/payment/status`) so `PollRefundStatus` settles it. Test: timeout + empty status list → `processing`, and PayRefund refuses to pay again.

### FU-P2 MEDIUM: the sweeper expires on "unreachable"; a captured bKash payment it closes is never found — fixed 2026-12-21 (PROGRESS, combined branch)
- **Where:** `app/Domain/Ordering/Actions/ExpireOnlinePayment.php:55-86`; `BkashGateway::verify` (`:182-195`); `HandleBkashCallback.php:149-166`.
- **Evidence:** step 1 stops only on `Paid` or `FLAGGED`; an "unchanged" answer because the provider was down falls through to `Expired` + `CancelOrder`. bKash has no IPN and nothing re-queries terminal payments, so `paid_after_close` can never fire for bKash. A sandbox↔live switch while attempts are open does the same (other mode's keys → `credentials_rejected`); for SSLCommerz such a switch makes later IPNs fail the signature.
- **Impact:** money taken, order cancelled, nobody flagged — and C-1's refund flow cannot see it, because the payment never shows as captured.
- **Fix:** do not expire when the re-query was unreachable/malformed/rejected — retry next sweep, flag for review after a ceiling. Optionally re-query bKash attempts closed in the last 7 days daily. Store the mode on the payment and query with that mode's keys.

### FU-P3 MEDIUM: POS counter-tender refunds (bKash, Nagad, Card) cannot be paid — fixed 2026-12-21 (PROGRESS, combined branch)
- **Where:** `PayRefund.php:85, 112, 159-162`; `app/Domain/Pos/Enums/CounterTender.php:25-33`; `AppServiceProvider.php:107-116`; `BkashGateway.php:225-226`.
- **Evidence:** `isManual()` covers only `Cod` and `Cash`. A counter bKash tender refunds through `BkashGateway::refund` → `Failed 'not_refundable_online'` every time; Nagad and Card make `registry->for()` throw `UnsupportedPaymentMethod`, caught as `Processing/outcome_unknown` with no reference — stuck for good.
- **Impact:** returns of POS sales paid by wallet or card can never be recorded as paid: no `RefundPaid`, no ledger cash-out.
- **Fix:** `isManual()` true for any payment that is not an online gateway attempt (`Nagad`, `Card`, and `Bkash` when `! BkashGateway::isOnlinePayment()`). Tests for each.

### FU-P4 LOW: refund cap ignores in-flight refunds
`PayRefund.php:175-187` — `assertWithinCaptured` sums only `Completed` refunds; an SSLCommerz refund is `processing` for days while another may be sent. Fix: count `Processing` (and `Failed` with `outcome_unknown`) in `paidOut`.

### FU-P5 LOW (suspected): lock lifetimes shorter than the guarded work — fixed 2026-12-21 (PROGRESS, combined branch)
`HandleBkashCallback.php:128` (90 s) can hold a token fetch (≤ 35 s wait + 2 × 30 s) plus query/execute/query at 30 s each; `BkashTokenStore.php:50` (40 s) can hold 60 s of HTTP. A lapsed callback lock lets a second callback close the attempt `Failed` while the first execute captures (→ FU-P2). Fix: TTL ≥ sum of timeouts, or shorter timeouts; re-query once after a refused execute.

### FU-P6 LOW: SSLCommerz `risk_level` ignored — fixed 2026-12-21 (PROGRESS, combined branch)
`SslcommerzGateway.php:58-61` keeps it; nothing reads it. A VALID transaction with `risk_level = 1` (SSLCommerz: hold the service) is marked paid. Fix: apply the payment, then `flagForReview($payment, 'gateway_risk')` (holds, never cancels — rule 24b).

### FU-P7 LOW (suspected): signed-field set not enforced — fixed 2026-12-21 (PROGRESS, combined branch)
`SslcommerzSignature.php:27-36` covers only the fields the post's own `verify_key` names. Money is safe (re-query + `tran_id` match); defence in depth is not. Fix: reject unless `verify_key` includes `tran_id`, `val_id`, `status`, `amount`.

### FU-P8 LOW: bKash query accepts a missing invoice — fixed 2026-12-21 (PROGRESS, combined branch)
`BkashGateway.php:200-204`: `if ($theirs !== null && … && $theirs !== $ours)` — the docblock (`:39-42`) says the invoice must come back. `paymentId` must still match. Fix: require it once bKash's shape is confirmed, or correct the docblock.

**Held up:** rule 19 everywhere (money moves only on the re-query; exact `Money` amount; currency mismatch flagged; `paid_after_close` flagged); SSLCommerz signature before any parse/write with `hash_equals`; rule 4 (every gateway and BD Courier call outside a transaction); rule 20 (`#[SensitiveParameter]`, redacted `__debugInfo`, exception-class-only logs, encrypted token cache, hints ≤ last 4); live keys never from env, a mode switch clears `verified`; no floats (strict regex → `Money`; PayStation refuses non-whole taka); bKash token single-flight with a refresh budget; bKash callback replay-safe.

## Risk and BD Courier (FU-R)

### FU-R1 LOW: BD Courier base URL is not restricted — fixed 2026-12-21 (PROGRESS, combined branch)
`SaveBdCourierAccountRequest.php` / `TestBdCourierAccountRequest.php` (`'base_url' => ['url:https']`), `BdCourierAccount.php:82-93`, `BdCourierClient.php:64-66`, `FraudCheckAccountPolicy.php:25` (`risk.manage_rules`, Manager by default). `test()` without `api_key` sends the **saved** key to a caller-supplied host; saving such a host sends the key and every looked-up phone there (audited only as `changed: [base_url]`). Also an SSRF primitive towards internal https hosts. Fix: allow only BD Courier's host (config) or refuse private ranges like the other SSRF guards; require `api_key` when `base_url` changes; audit old/new host.

### FU-R2 LOW (suspected): an empty answer becomes zeros — fixed 2026-12-21 (PROGRESS, combined branch)
`BdCourierClient.php:120-196`: any array at `courierData`, `data.courierData` or `data` is a recognised answer, so `{"data":{}}` yields six couriers at 0 parcels, stored and cached 24 h — against rule 24e's "never zeros". (The documented "Phone number not found" case is handled.) Fix: no courier entries and not the documented not-found error → `FraudCheckUnavailable('unrecognised answer')`.

**Held up:** rules 23/24b (no cancel path in `app/Domain/Risk`; holds only from `OrderRiskAssessor`); rule 24 (BD Courier and courier data separate from `internal_score`, fallback labelled `fallback_from`); rule 24e (24 h stored answers; failures not stored, `connected: false` plus a reason; fallback only when the owner's switch is on; the board reads stored answers only); rule 33b (first order above the threshold held whatever the score; history read before the order row is written); rule 30 (013–019 regex, E.164); scoring capped per factor and at 100.

## Marketing and cart (FU-M)

### FU-M1 LOW: first-order-only coupon not re-checked under a lock — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Domain/Marketing/Services/CouponEvaluator.php:110`, `CouponUsages.php:37-45`, `PlaceOrder.php:103/128/197`. `first_order_only && hasOrdered($phone)` runs only during pricing (plain read); `CouponUsages::record()` re-checks limits under the coupon lock but not first-order. Two overlapping checkouts (or checkout + POS) on one phone can both redeem it when `usage_limit_per_customer` is null. Fix: re-check `hasOrdered` (excluding the order being written) after the coupon lock; fork-race test.

### FU-M2 LOW (suspected): sign-in takes over another customer's open cart — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Domain/Cart/Actions/MergeGuestCart.php:36, 46-49`: the guest cart is found by token alone (no `whereNull('customer_id')`) and re-owned. If the storefront keeps the cart cookie after customer A logs out, B signing in gets A's cart (lines, coupon, attribution). No money effect. The storefront's logout behaviour was not checked. Fix: treat a token whose cart has another `customer_id` as unknown.

### FU-M3 LOW: merge ignores `Cart::MAX_LINES` — fixed 2026-12-21 (PROGRESS, combined branch)
`MergeGuestCart.php:57-71` moves guest lines with no line count; `AddCartLine.php:43` enforces 50. A merged cart can reach ~100 lines. Fix: cap at `MAX_LINES` (customer's lines first).

**Held up:** `Allocator` (largest remainder, never more than a line's base, clamps); `PromotionEngine` (every discount capped at the line's remaining amount; budget and `max_discount` via `Allocator::cap`; non-stackable stops the chain only when it matches; flash allotment and per-order limit; BXGY percent ≤ 100); `CouponEvaluator` (excludes lines of `allows_coupons=false` promotions, caps fixed coupons, personal coupons refused to others); `PriceBreakdown` self-check; time windows `starts_at ≤ now < ends_at` in UTC from Dhaka inputs; usage re-checks under ordered locks; `CartResolver`, `PruneExpiredCarts`; no floats.

## Inventory (FU-I)

### FU-I1 LOW: false reserved-drift alerts — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Domain/Inventory/Actions/ReconcileStockLevels.php:45-47, 142, 145`: `reservedDrift()` reads `OpenOrderReservations::quantities()` and `stock_levels.reserved` in two autocommit statements. A checkout/ship/cancel committing between them raises a false `ReservedDrift`, mails managers, and stays open until acknowledged. Fix: both reads in one consistent snapshot, or re-read drifted rows `FOR SHARE` before alerting.

### FU-I2 LOW (suspected): deactivating a location races a transfer into it — fixed 2026-12-21 (PROGRESS, combined branch)
`UpdateStockLocation.php:50-53`, `TransferStock.php:61-66`, `StoreStockTransferRequest.php:32-38`: "is it active" is checked only in the FormRequest; `TransferStock` neither locks nor re-checks the location; `UpdateStockLocation`'s "holds stock" check is a plain read. Units can land at an inactive location and vanish from the overview and pickers. Purchase receipts probably share the pattern (not checked). Fix: lock both location rows `FOR SHARE` (ascending id) and re-check `is_active` inside `TransferStock`.

**Held up:** `TransferStock` (one ordered lock pass over both locations, only `on_hand − reserved` movable, `transfer_out` + `transfer_in` through `StockLedger`, destination average blended at source cost); adjustments (row lock → `AdjustmentAlreadyDecided`, no self-approval, never below reserved); `ReconcileStockLevels` writes only alerts; valuation (bcmath, `avg_cost` else `cost_price`, "as at" replay flags estimated rows); `BranchMode` lock order; no `DB::transaction` outside `Actions/`. The C-2 fix (`SaleLocation`) was read in passing with no finding.

## POS (FU-S)

### FU-S1 LOW (MEDIUM if refunds are paid from the till; suspected): expected cash ignores cash paid out — fixed 2026-12-21 (owner answer, PROGRESS, combined branch)
`app/Domain/Pos/Queries/DrawerTotals.php:32-70`, `CloseRegisterSession.php:39`: expected cash = float + Σ paid cash payments; refunds paid in cash carry no session link and there is no paid-out record. Handing cash back over the counter shows as a shortage at close. **Needs an owner answer:** either "refunds are never paid from the till" (say so in the UI) or drawer paid-outs (refund linked to `pos_session_id`) that DrawerTotals subtracts.

### FU-S2 LOW (theoretical): walk-in row lock serialises anonymous sales — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Domain/Pos/Services/PosCustomers.php:57` locks the single walk-in customer `FOR UPDATE` for every sale without a phone, across all branches, to commit. Same class as C-8. Fix: a plain read — the walk-in row is never due-checked.

**Held up:** ChargeSale (session lock first; re-price inside the transaction, `PriceChanged` on a differing total; reserve then consume at the branch; per-drawer idempotency); rule 33c (due writes no payment; permission, phone and real name; limit re-checked under the customer lock with a locking read); rule 33d (cap after promotions and coupon, refused never clamped, spread over lines); TenderPlanner (change only from cash; non-cash tenders ≤ total; Σ payments + due = total); due collections FIFO = lock order; held sales store no prices and no reservation, resume/discard once under a row lock, own cashier or `pos.manage`. Notes: holds parked at close cannot be resumed and the close does not warn; `TransferStock::absorbCost` truncates to 4 dp where `nextAverage` rounds (sub-poisha).

## API Resources (FU-A)

**Method.** 297 files under `app/Http/Resources` (249 Admin, 45 Storefront, 3 shared; ~15 are helpers). Four sweeps: money (`cost|profit|margin|cogs|stock_value|valuation` — 51 files, every hit read and its gate traced to the route's FormRequest/policy), PII (`phone|email|address|shipping_phone|landmark` keys plus raw reads — 37 files, each checked for `customers.view_pii` or masking, mapped to the default roles in `Role::permissions()` and to custom roles under rule 20b), credentials (`token|secret|api_key|password|credential` outside `_set`/`_hint`/`_source` — 17 hits, plus every `hint()` implementation), passthrough (`response()->json($model)`, `return Model::query()…`, `->toArray()`, `parent::toArray`, `whenLoaded`). ~230 resources were covered by the greps only.

| Sweep | Files / hits | Fine | Findings |
|---|---|---|---|
| Money | 51 | 48 | 3 (FU-A2 ×2, FU-A3) |
| PII | 37 | 33 | 4 POS resources (FU-A1) |
| Credentials | 17 | 17 | 0 |
| Passthrough | 0 models returned without a Resource; 2 `->toArray()` on DTOs | — | non-Resource arrays are S-3 / S-10 |

### FU-A1 LOW: POS resources return the full phone to any `pos.use` holder — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Http/Resources/Admin/Pos/PosCustomerMatchResource.php:33`, `PosDueQuoteResource.php:34`, `PosDueCollectionResource.php:43`, `PosHeldSaleResource.php:48`; route `GET /pos/customers/search` (`PosController.php:148-160`, `can('viewAny', PosSession)`). `'phone' => PhoneNumber::tryParse($customer->phone)?->national()`; a 2-character name fragment, or an empty `q`, returns the 8 most recent POS customers. Default `pos.use` roles already hold `view_pii`, so nothing leaks today; a "cashier" role created under rule 20b with `pos.use` only can harvest names and full numbers. Fix: mask unless `customers.view_pii` (as `InboxVisitor`/`InboxContact` do); keep the exact-number lookup unmasked.

### FU-A2 LOW: purchase and receipt quotes return costs without `catalog.view_cost` — fixed 2026-12-21 (PROGRESS, combined branch)
`PurchaseQuoteResource.php:45` (`last_unit_cost`), `ReceiptQuoteResource.php:35-53` (`unit_cost`, `landed_unit_cost`, `avg_cost_before/after`); routes `PurchaseController::quote` (`purchasing.create`), `PurchaseReceiptController::quote` (`purchasing.receive`). The stored PO/receipt resources gate the same figures with `$this->when($viewCost, …)`. A custom purchasing role without cost permission sees supplier prices and moving-average cost — and, holding no `revealsMoney()` permission, escapes the 2FA rule (20a). Fix: gate with `InventoryVariantPart::canViewCost()`.

### FU-A3 LOW: the audit log shows money to `audit.view` — fixed 2026-12-21 (PROGRESS, combined branch)
`Resources/Admin/AuditEntry.php:96-124` emits raw `before`/`after`; `AuditAction::CostChanged` stores `cost_price` (`VariantMatrix.php:336-337`); `AuditSensitivePolicy.php:20-22`; `audit.view` is not in `revealsMoney()` (`Permission.php:166-175`). Today only accountant and manager hold `audit.view`, both money-entitled. Fix: drop money fields from `changes()` without the matching permission, or add `audit.view` to `revealsMoney()`.

### FU-A4 LOW: tracking-event detail returns reversible phone/email hashes — fixed 2026-12-21 (PROGRESS, combined branch)
`Resources/Admin/TrackingEventDetailResource.php:39` (`scrub()` drops only `access_token`/`api_secret`); `Tracking/Support/SentPayloadScrubber.php:19-23` redacts `phone`/`email` but not Meta's `ph`/`em` (`MetaConversionsApiDestination.php:233-234`, unsalted SHA-256 of the digits); policy `settings.view`. The BD mobile space (~7×10⁸) is brute-forced in seconds, so a `settings.view` holder without `view_pii` recovers purchasers' phones for 90 days of events. Fix: redact `ph`, `em`, `fn`, `ln`, `external_id` before storage (keep a "present" flag), or show them only with `customers.view_pii`.

**Held up:** admin `OrderResource` masks phone/alt phone/address without `viewPii` and shows `cost_price_snapshot` only with `catalog.view_cost`; list, customer, review, cart-recovery, loyalty and analytics resources always mask; risk resources use `RiskProfilePresenter::phone`; rules 24/24e (score and courier data separate, timestamped; the Orders list reads stored data). Cost and profit gated everywhere else (catalog, inventory, purchasing, reports, dashboard). Credentials: set/hint/source only, hints ≤ `••••` + last 4; payment gateway secret `value` always null; 2FA secret only to its owner before confirmation; recovery codes shown once; audit log masks IP and User-Agent. Storefront: `StorefrontOrderResource` public branch (rule 22) — first name, masked phone, no street/landmark/postcode/email/payment URL; no storefront resource exposes cost, risk or internal notes. Observations (not findings): the storefront returns the exact `available` count per variant (a product decision); no `Model::preventLazyLoading` and only 2 files use `whenLoaded` (performance).

## Inbox (FU-X)

### FU-X1 MEDIUM: a typed phone links a live-chat visitor to a customer, and auto-answers then disclose that customer's order — fixed 2026-12-21 (PROGRESS, combined branch)
- **Where:** `app/Domain/Inbox/Actions/IdentifyLiveChatVisitor.php:35,45`; `IngestInboundMessage.php:101-102` (via `ReceiveLiveChatMessage.php:44`); `Services/SavedReplyRenderer.php:88-102`; `Actions/AnswerWithSavedReply.php:69-99`; `AutoReplySettings.php:45,55` (`live_chat` on by default).
- **Evidence:** `$locked->customer_id = Customer::findByPhone($phoneE164)?->id;` then `$conversation->customer_id = $locked->customer_id;`. The docblock says the match is "never proof for an order lookup", yet the renderer fills `order_number`, `order_status` and `tracking_link` from `Order::where('customer_id', $conversation->customer_id)` with no verified check, and the free saved-reply answer auto-sends on live chat when every blank is filled (`docs/_design/10-inbox-free-replies.md:148` documents those blanks).
- **Impact:** an anonymous visitor who knows a victim's phone identifies with it, asks "where is my order", and receives the order number — then the public tracking page (order number + the phone they already know) shows items, area and first name. Automatic, no staff involved; needs only the natural "order status" saved reply. Rule 22 is reduced to "phone only".
- **Fix:** treat a typed-phone match as a suggestion (`customer_link = unverified`, `customer_id` null until staff link it or the provider proves the phone, as WhatsApp does); or have `SavedReplyRenderer` leave order blanks unfilled for an unverified link so the reply never auto-sends. Test: live chat + another customer's phone + order-status saved reply → no auto answer.

### FU-X2 LOW: the staff AI draft includes an unverified-linked customer's orders — fixed 2026-12-21
`Http/Controllers/Api/V1/Admin/Ai/AiInboxDraftController.php:31-36` → `Domain/Ai/Inbox/InboxReplyContext.php:81-86`: `includeOrders` needs only `customers.view` and `customer_id !== null` (contrast `AutoReplyWriter.php:43`, WhatsApp only). A "Use draft" click on a social-engineering chat sends a stranger the victim's order status, courier, district and COD amount. Fix: same root as FU-X1; until then `includeOrders = false` for an unverified link.

### FU-X3 LOW (suspected): duplicate sends after a post-send timeout — fixed 2026-12-21 (PROGRESS, combined branch)
`Inbox/Jobs/SendInboxMessage.php:193-224`; `Drivers/WhatsAppCloudDriver.php:121-129` (Messenger and Instagram the same): a `ConnectionException` after the POST was sent is retried (`tries` 3) with the row still `queued`. Fix: claim the row atomically (`queued → sending`), and on a post-send timeout mark it `unknown` rather than retrying blindly.

**Held up:** webhook signature on raw bytes before any parse or write, `hash_equals`, no app secret → 401; GET handshake `hash_equals`; parsers check `object`; replay protection by UNIQUE (channel, sha256) receipt + UNIQUE (channel, provider_message_id); tokens stored encrypted, audited as changed/cleared only, Bearer header only, secrets scrubbed from errors and Sentry; rule 4 (provider calls before transactions, sends `afterCommit`); rule 39 (Messenger sends only UTILITY templates and only for order updates; retargeting excludes Messenger; `HUMAN_AGENT` only for staff replies); Inbox logs carry ids and codes only. Already reported: inbox webhook unthrottled (S-5), `getMessage()` in one log (S-9).

## Reporting (FU-Q)

### FU-Q1 MEDIUM: Marketing ROI counts RTO coupon orders as delivered — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Domain/Reporting/Queries/Marketing/MarketingAnalytics.php:301,325-326`: `SUM(CASE WHEN orders.status IN ({$delivered}) THEN orders.grand_total …)` with `Profitability::DELIVERED_STATUSES`, which includes `returned`, and **no `delivered_at` check**; a courier return goes Shipped → Returned with `delivered_at` null. A coupon order refused at the door counts in `delivered_count` and `delivered_value` at full grand total (a fully returned delivered order too), and the list is sorted by that value (`:354`). Fix: add `orders.delivered_at IS NOT NULL`; report net revenue via `Profitability::lineFigures` or `order_financials.revenue − refund_amount`.

### FU-Q2 MEDIUM: usage report "revenue" is `grand_total`, and "delivered" differs from FU-Q1 — fixed 2026-12-21 (PROGRESS, combined branch)
`app/Domain/Ordering/Queries/MarketingUsageReport.php:74-79`: `delivered_revenue = SUM(CASE WHEN o.status IN ('delivered','completed') THEN o.grand_total …)` — includes delivery, not net of refunds or returns (rule 10: revenue comes from the ledger), and leaves out `partially_returned`, while FU-Q1 counts returned and RTO. One coupon shows two "delivered" figures on two screens. Fix: read `order_financials` (`revenue − refund_amount`), or rename to "delivered order value"; one cohort (`delivered_at` not null) for both.

### FU-Q3 MEDIUM: ranges over 92 days freeze today's finance figures at 01:00 — fixed 2026-12-21 (PROGRESS, combined branch)
`Finance/Reports/DailyTotals.php:72-84`; `Console/Commands/Finance/RollupDailyFinanceCommand.php:64-65`; `Finance/Services/DailySummaryRollup.php:50-64`: the nightly rollup writes a row for **today**, so `lastSummarisedDate()` is today and `split()` returns `[$period, null]` — today's later ledger entries are never read. `tests/Feature/Reports/ProfitAndLossReportTest.php:259-262` encodes this. P&L, dashboard and sales analytics on long ranges show today as of 01:00 while `source: summaries` reads as complete; the class doc (`DailyTotals.php:14-16`) says today comes from the ledger. Fix: cap the rolled-up part at yesterday in `split()`, or stop rolling up today; test a ledger entry written today after the rollup.

### FU-Q4 MEDIUM: the POS walk-in customer counts as one real customer — fixed 2026-12-21 (PROGRESS, combined branch)
`Pos/Services/PosCustomers.php:29,42` (every POS sale without a phone uses the one `+8801000000000` row); nothing in `app/Domain/Reporting` excludes it. `CustomerAnalytics::topCustomers()` (`:271-293`), `segments()` (`:82-107`), `repeatPurchase()` (`:155-166`), `Sales/PlacedOrders::repeatPurchase()` (`:200-226`) and `Dashboard/PlacedOrders::scan()` (`:74`) all include it: "Walk-in customer" tops Top customers, lands in VIP, counts as returning, and collapses every anonymous counter buyer to 1. Fix: keep its money in revenue totals, exclude it from customer metrics (a flag or shared scope).

### FU-Q5 MEDIUM: four definitions of "new customer" (extends A-6) — fixed 2026-12-21 (PROGRESS, combined branch)
`Dashboard/PlacedOrders.php:116-122` (first `placed_at`, cancelled included); `Sales/PlacedOrders.php:210-219` (non-cancelled `placed_at` before the range); `Customers/CustomerAnalytics.php:176-190,307-314` (`MIN(created_at)` of non-cancelled, range on `created_at`); `Marketing/MarketingAnalytics.php:303-312` (non-cancelled `placed_at` with id tie-break). A customer whose first order was cancelled is "returning" on the dashboard and "new" elsewhere. Fix: one `customers.first_order_at` projection (first non-cancelled `placed_at`) used by every report.

### FU-Q6 MEDIUM (suspected, scale): customer analytics aggregate everything per request — fixed 2026-12-21 (PROGRESS, combined branch)
`CustomerAnalytics.php:71-79` (`lifetimeValues()` one row per customer via `->get()`), `:85-90` (`segments()` loads every customer row into PHP), `:176-184,213-216,307-314` (`firstOrders()` `GROUP BY customer_id` over all orders, twice); `CustomerDirectory.php:52-58,88` joins `CustomerLedgerValues::subquery()` (`orders ⋈ order_financials GROUP BY customer_id`, unfiltered) on every list page and again for the tiles. Fix: store `lifetime_value` and `first_order_at` on `customers`, maintained by the projector or aggregate listener; segment in SQL.

### FU-Q7 MEDIUM (suspected, scale): product analytics loads the catalogue per request — fixed 2026-12-21 (PROGRESS, combined branch)
`Products/ProductAnalytics.php:244-266` (streams all `stock_levels` ⋈ variants), `:269-281` (all active products via `->get()`), `:89-98` (figures for each); the side cards keep 10 rows (`:152-153`). Cost grows with the catalogue, not the range (A-2's 100k products). Fix: compute "running out" / "not selling" in SQL with `ORDER BY … LIMIT`, or reuse the listing projection.

### FU-Q8 LOW: visitor funnel "in progress" never drains RTOs — fixed 2026-12-21 (PROGRESS, combined branch)
`Visitors/VisitorAnalytics.php:211-214`: `in_progress` = `delivered_at IS NULL AND status != 'cancelled'`, so `returned` without delivery counts forever. Fix: `whereIn('orders.status', ProfitAndLoss::OPEN_STATUSES)`.

### FU-Q9 LOW: Sales "delivered value / AOV" is order value of a cohort that includes returns — fixed 2026-12-21 (PROGRESS, combined branch)
`Sales/SalesAnalytics.php:122-145,178-182`: cohort `DELIVERED_STATUSES` (includes `returned`, `partially_returned`), value `SUM(grand_total)` — includes delivery, not net of returns, beside the correct ledger revenue. Fix: label it "order value of delivered orders", or net it with `lineFigures`.

**Held up:** rule 10 (recognised revenue from the ledger; placed value labelled as demand; dashboard cash = `cod_received` cash movements, labelled so; LTV from `order_financials`); rule 11 (every query through `DateRange::utcBounds()`, `DhakaDate` or the bucketer; no `DATE()`; `whereDate` only on DATE columns; weeks Saturday–Friday); rule 7 (COGS = `cost_price_snapshot` × delivered units via `Profitability::lineFigures`); returns net `max(returned share, completed refunds)`; RTO excluded from delivered-line cohorts by `delivered_at` (except FU-Q1/Q8); division by zero → null; bcmath `Money`; usage tables unique per (deal, order); recommendation funnel "not measured" before tracking began; phones masked; CSV formula-injection guard; D-1/D-3 fixes in place. Not done: no Reporting query was run on MySQL (one correlated `NOT EXISTS` inside `SUM()` at `MarketingAnalytics.php:327` unverified there); no timings (FU-Q6/Q7 are estimates).

## Storefront (FU-W) — `toymartbd-storefront` at `059f88d`

### FU-W1 LOW: revalidation tags drift between repos, untested — fixed 2026-12-21 (PROGRESS, combined branch)
`toymartbd-storefront/lib/seo/fetch.ts:35,62` tags `['seo','seo-settings']` and `lib/live-chat/proxy.ts:36` `live-chat-config`; Laravel sends neither (`SearchConsoleController.php:45-51`, `SearchConsoleSettings` save dispatches nothing). Laravel sends `redirects`, which no `cached()` call uses. `e2e/isr-revalidate.spec.ts` tests only `brands` / `brand:{slug}`. A new Google verification code reaches pages only after up to 1 h, so "Verify" right after saving fails (live chat's 60 s TTL is harmless). Fix: dispatch `seo-settings` from `SearchConsoleSettings::save`; publish the tag vocabulary (`docs/api/revalidation.md`) as JSON in `shared/contract/`, with a storefront test that every `cached()` tag is listed and a Laravel test that every dispatched tag is.

### FU-W2 LOW: a review reply purges the whole storefront (A-3 residue) — fixed 2026-12-21 (PROGRESS, combined branch)
`Domain/Catalog/Reviews/Actions/ReplyToReview.php:32`, `ModerateReview.php:48` → `Content/Listeners/RevalidateProductPages.php:19` sends `products` + `product:{slug}`; `products` is on every listing, the home blocks (`lib/content/home.ts:15`), every blog post (`lib/blog/fetch.ts:16`) and every product page (`lib/product/fetch.ts:13`). Fix: a reply sends only `product:{slug}`; moderation sends `products` only when the card rating/count changes; drop `products` from `blogPostTags` unless the post embeds product cards.

### FU-W3 LOW / INFO: selling pages render per request (extends F-21) — fixed 2026-12-21 (PROGRESS, combined branch)
`toymartbd-storefront/app/[locale]/products/[slug]/page.tsx:53,91` (reads `searchParams`, `new Date()` cutoff), `categories/[slug]/page.tsx:67`, `brands/[slug]/page.tsx:63`, `blog/{author,category,tag}/[slug]/page.tsx`. Reading `searchParams` makes them dynamic; only the API calls stay tag-cached. Home and static pages are correctly static. Cost/latency, not correctness. Fix: as F-21; optionally move `?variant=`/`?reviews=` handling into client islands.

**Held up:** revalidation endpoint (POST only; HMAC-SHA256 over `timestamp.rawBody` with `timingSafeEqual` before parsing; ±300 s skew; 503 without a secret; 1–50 tags; same tag pattern as Laravel); A-3 fixed on the Laravel side (stock sends only `product:{slug}`, merged through `RevalidationBuffer`); every other tag name matches; rule 28 (`lib/api.ts` `server-only`, `lib/env.ts` refuses `NEXT_PUBLIC_` secrets, no client component imports the API client); rule 1 (every money figure from the API); rule 35 (hreflang with `x-default` → Bangla, no `bn` prefix); rule 25d (events route same-origin, allowlist, never accepts `purchased`); checkout `Idempotency-Key` per render; gateway returns forward untouched and re-read the order.

**E2E coverage:** the no-JS golden path in both locales (home → category → product → cart → COD checkout → confirmation → tracking); checkout price change, field errors, foreign confirmation refused, empty cart, coupon; tracking with a wrong phone (rule 22); payment failure → retry → receipt; ISR (cached page without an API call, unsigned/forged revalidation refused, `brand:{slug}` purge); SEO (head, JSON-LD, hreflang, noindex, redirects, robots, sitemap); bundle secret grep, CSP, axe, keyboard, performance budgets; Bangla layout, account, wishlist, recommendations, live chat, consent, maintenance, flash sale, search. **Gaps:** everything runs against a hand-written mock (`e2e/mock-api.mjs`, 1,412 lines), not Laravel — with F-7 (stale `schema.ts`) contract drift cannot be caught; revalidation e2e covers only `brands`; no e2e for blog/guides pages, `/cart/restore/[token]`, the PayStation return, a reused `Idempotency-Key`, or draft-mode preview depth.
