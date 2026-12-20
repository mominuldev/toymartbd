# 01 — Commerce core and money path (independent audit, 2026-12-20)

Scope: `app/Domain/{Cart,Ordering,Payment,Pos,Inventory,Risk,Loyalty,Marketing}`, the storefront checkout / payment
controllers and webhooks, the admin POS / refund / order-workflow entry points, and their tests.
Method: read the code paths end to end and cross-checked them against CLAUDE.md's rules and
`docs/DATABASE-DESIGN.md`. **No tests were run** (another auditor owns the test run). No application file was changed.
"Verified" means I traced the code path line by line. "Suspected" means it is plausible from the code but I did not prove it.

---

## 1. Coverage checklist

### Read in full or close to it (all claims below rest on these)

| Area | Files |
|---|---|
| Checkout | `Ordering/Actions/PlaceOrder.php`, `PlaceManualOrder.php`, `Ordering/Checkout/CheckoutCustomers.php`, `Ordering/Services/CheckoutRules.php` (header), `Ordering/Services/OrderNumberGenerator.php`, `Http/Controllers/Api/V1/Storefront/CheckoutController.php`, `Http/Middleware/EnsureIdempotency.php`, `routes/api_v1_storefront.php` (checkout/payment lines), `routes/api_v1_webhooks.php` |
| Cart / pricing | `Cart/Actions/AddCartLine.php`, `Cart/Services/CartStock.php`, `Cart/DTOs/PriceBreakdown.php`, `Cart/Services/PricingPipeline.php` (grep), `Marketing/Services/PromotionEngine.php` (header only) |
| Inventory | `Inventory/Services/StockReservations.php`, `StockLevelLocks.php`, `StockLedger.php`, `Inventory/Actions/ReleaseStock.php`, `ConsumeReservedStock.php`, `RestockReturnedItems.php`, `ReceivePurchasedStock.php` (transaction body), `AdjustStock.php` (grep), stock_levels / order_items migrations |
| Order lifecycle | `Ordering/Enums/OrderStatus.php`, `OrderPaymentStatus.php` (transitions), `Ordering/Services/OrderStateMachine.php`, `OrderDispatcher.php`, `OrderPaymentStatusResolver.php`, `Ordering/Actions/CancelOrder.php`, `MarkOrderShipped.php`, `MarkOrderDelivered.php`, `BulkMarkOrdersShipped.php`, `EditOrder.php` (handle), `RecordReturnToOrigin.php`, `RecordCourierReturn.php`, `HoldOrderForPaymentReview.php`, `SyncOrderPaymentStatus.php`, `Order::reservedLines()` |
| Returns / refunds | `Ordering/Actions/Returns/InspectReturn.php`, `ApproveRefund.php`, `RejectRefund.php`, `PayRefund.php`, `Ordering/Services/ReturnQuantities.php`, `RefundCalculator.php`, `RequestReturn.php` (status guard) |
| Payment | `Payment/Services/PaymentTransitions.php`, `Payment/Enums/PaymentStatus.php`, `Payment/Actions/ReconcileOnlinePayment.php`, `InitiatePayment.php`, `VerifyPayment.php`, `CollectCodPayment.php`, `HandleSslcommerzNotification.php`, `HandlePaystationNotification.php` (receive), `HandleBkashCallback.php`, `Ordering/Actions/StartOnlinePayment.php`, `ExpireOnlinePayment.php`, `Ordering/Events/OrderCancelled.php` + its listener registrations |
| POS | `Pos/Actions/ChargeSale.php`, `CollectDue.php`, `Pos/Services/PosQuotes.php`, `PosDues.php` (queries), `Pos/DTOs/DiscountInput.php`, `Http/Requests/Admin/Pos/PosCartRequest.php` (discount rules) |
| Marketing | `Marketing/Services/CouponUsages.php`, `PromotionUsages.php`, `Marketing/Actions/ReverseOrderMarketingUsage.php`, `Marketing/Listeners/ReverseUsageOnOrderCancelled.php`, coupon/promotion usage migrations (unique keys) |
| Loyalty | `Loyalty/Actions/EarnPointsForOrder.php`, `ReversePointsForOrder.php`, loyalty_transactions migration (unique key) |
| Risk | `Risk/Services/OrderRiskAssessor.php`, `Risk/Listeners/WarmCourierFraudCheck.php`, `Risk/Actions/SaveBdCourierAccount.php` |
| Money | `app/Support/Money.php` (of / normalise / percentage / rounding) |
| Tests (grep / headers only) | `tests/Feature/Checkout/CheckoutConcurrencyTest.php`, `tests/Support/ForkRace.php`, list of concurrency tests, `tests/Feature/Ordering/CancelOrderTest.php` (grep), `.github/workflows/ci.yml` (mysql group) |

### Checked by targeted grep across the whole scope (not read file-by-file)
- `DB::transaction` outside `Actions/` (rule 3): only guard checks (`transactionLevel() === 0`) plus one Catalog backfill, which is outside this scope.
- `DB::transaction` in the same file as a provider call (rule 4): only `PayRefund`, `InitiatePayment`, `VerifyPayment` and `ReconcileOnlinePayment`. In all four the call happens **before** the transaction. No violation.
- Float use in the money path: none in persisted money. Float appears only in risk percentages, display averages and SQLite `SUM` normalisation (`PosDues::money`, `DrawerTotals`).
- Writes that update or delete `stock_movements` (rule 8): none found. `cost_price_snapshot` is guarded by the `OrderItem` model hook (rule 7). No order deletes (rule 12).
- Auto-cancel from risk (rules 23/24b): no path. `CancelOrder` is reached only from the admin controller, `TransitionOrder` and `ExpireOnlinePayment`.
- Classes used only by tests: see §3.

### Not reviewed (no claim is made about these)
- Gateway driver bodies: `BkashGateway` (479 lines), `SslcommerzGateway` (521), `PaystationGateway` (357), `BkashTokenStore`, the `*Credentials` classes and `SslcommerzSignature` (only its call site was read).
- `PromotionEngine` body, `CouponEvaluator`, `FreeDeliveryPromotions`, `FlashSaleLookup`, `ProductScope`, `Allocator`.
- Risk: `RiskScorer`, `BdCourierClient`, `CourierFraudCheck`, `PhoneHistoryReader`, `RiskSettings`.
- Inventory: `TransferStock`, `ApproveStockAdjustment`, `ReconcileStockLevels`, `Replenishment`, `StockOverview`, `InventoryValuationReport`, `StockAlerts`, `BranchMode`.
- POS: `TenderPlanner`, `PosDueCollections` (plan), `PosCustomers`, held sales, session open/close, `DrawerTotals`.
- Cart: `MergeGuestCart`, `PruneExpiredCarts`, `CartResolver`, `CartPricing`.
- Loyalty queries/settings, Marketing ad spend, all Ordering `Queries/*`, `UnfinishedOrders`, `OrderComposerLookups`.
- Most HTTP Resources and FormRequests in scope, apart from the ones named above.
- Test bodies, apart from the files named above.

---

## 2. Findings

| ID | Sev | Status | Title |
|---|---|---|---|
| C-1 | HIGH | verified | Money taken online on an order that is never delivered has no refund path |
| C-2 | MEDIUM | verified | A customer return of a branch POS sale is restocked at the default warehouse |
| C-3 | MEDIUM | verified | `due_total` / POS open due are wrong once a POS due sale is partly returned |
| C-4 | MEDIUM | verified | PayStation IPN is unauthenticated and the webhook group has no throttle |
| C-5 | LOW | verified | Coupon/promotion usage reversal runs synchronously after commit with no retry |
| C-6 | LOW | verified | `VerifyPayment` and `ReserveStock` are dead production code; `VerifyPayment` bypasses the flag-for-review path |
| C-7 | LOW | suspected | The stock lock order relies on the optimizer picking the `(variant_id, location_id)` index |
| C-8 | LOW | theoretical | The order-number counter row serialises every checkout and POS sale for the transaction's tail |
| C-9 | LOW | verified | Cross-domain direct writes (rule 2) in the money path |
| C-10 | LOW | verified | There are no tests for the gaps above |

### C-1 HIGH (verified): Money taken online on an order that is never delivered has no refund path

**Where:**
- `app/Domain/Ordering/Actions/CancelOrder.php:27` — the docblock says "Money already taken online is not refunded here — `OrderCancelled::$paidTotal` > 0 flags it for the refund flow."
- `app/Domain/Ordering/Events/OrderCancelled.php:29` — `public string $paidTotal`
- `app/Domain/Ordering/Actions/Returns/RequestReturn.php:62` — `if (! in_array($locked->status, [OrderStatus::Delivered, OrderStatus::PartiallyReturned], true))`
- `app/Domain/Ordering/Actions/Returns/InspectReturn.php:184` — the **only** `Refund::query()->create` in `app/`

**Evidence:**
- `paidTotal` is read by nothing. `grep -rn paidTotal app` finds only the event and the comment.
- The three `OrderCancelled` listeners (`AppServiceProvider.php:148,150`, `NotificationServiceProvider.php:81`) handle marketing usage, credit notes and notifications. None of them handles a refund.
- A refund row can only come from `InspectReturn`, and a return can only be opened on an order that was delivered or partially returned.

**Paths that strand captured money:**
1. Staff cancel a `pending`, `confirmed` or `processing` order that was already paid by bKash, SSLCommerz or PayStation (`CancelOrder` allows this; `isCancellable()` ignores payment status).
2. A prepaid order is shipped and then comes back to origin: `RecordCourierReturn` / `RecordReturnToOrigin` → `returned`. It cancels only *open* payments, so the paid one stays paid.
3. Payment lands after the order closed: `PaymentTransitions` refuses paid-after-close, and `HoldOrderForPaymentReview:41` only writes a staff note on a cancelled order. The payment row stays `expired` or `cancelled`, so even `ReturnQuantities::captured()` does not see it.

**Root cause:** The refund aggregate is coupled to the goods-return workflow. "Refund owed because the order was cancelled or failed" was deferred ("Phase 5") and never built.

**Impact:**
- Customers who paid online and whose order is cancelled, out of stock or RTO'd are owed money, and the system has no record or workflow for it. Staff must refund outside the system.
- Finance's ledger shows the cash in, but no refund-out row is ever written. The cash position and payment status drift from reality: the order stays `payment_status = paid` while `status = cancelled`.
- `tests/Feature/Ordering/CancelOrderTest.php` only covers `paidTotal === '0.00'`.

**Fix:**
- Add an Ordering Action `OpenCancellationRefund`. Listening to `OrderCancelled` (when `paidTotal > 0`), to a return-to-origin of a paid order, and to `PaymentFlaggedForReview` with reason `paid_after_close`, it creates a `requested` refund for the captured amount (`refund_items` empty, `type = full`). The existing Approve → Pay → `RefundPaid` → ledger flow then applies unchanged.
- Cover the late-paid case either by treating a payment flagged `paid_after_close` as captured for refund purposes, or by writing a dedicated "unapplied receipt" row.
- **Needs owner approval** (new business flow and new refund origin). The API change is additive.

### C-2 MEDIUM (verified): A customer return of a branch POS sale is restocked at the default warehouse

**Where:**
- `app/Domain/Inventory/Actions/RestockReturnedItems.php:57` — `return DB::transaction(fn (): array => $this->ledger->record($movements));`, with no location, so `StockLedger::record` falls back to `StockLocation::defaultId()` (`StockLedger.php:46`).
- `app/Domain/Ordering/Actions/Returns/InspectReturn.php:126` calls it without a location.

**Evidence:**
- `ChargeSale.php:153,217` sells and consumes stock at `$session->location_id`.
- POS orders end `delivered`, so `RequestReturn` accepts them.
- Neither `orders` nor `order_items` stores the stock location: `PlaceOrder` and `EditOrder` also hardcode `StockLocation::defaultId()`.

**Root cause:** An order's stock location is implicit (always "default") except in POS, and the return path never learned about POS.

**Impact:**
- With multi-branch on, every POS return inflates the warehouse's `on_hand` and leaves the branch short. Branch stock counts, transfers and reorder suggestions all go wrong.
- The Σ movements = on_hand invariant still holds per location, so the nightly reconciliation will **not** catch it.

**Fix:** Persist `orders.stock_location_id` (expand-and-contract; backfill POS orders from `channel_reference` / `pos_sessions.location_id`). Pass it through `ReleaseStock`, `ConsumeReservedStock`, `RestockReturnedItems` and `RestockCourierReturn`. This changes no business logic or API, but it is a schema change.

### C-3 MEDIUM (verified): `due_total` / POS open due are wrong once a POS due sale is partly returned

**Where:**
- `app/Domain/Ordering/Actions/SyncOrderPaymentStatus.php:37`: `'due_total' => $order->grand_total->minus($derived->paid)->plus($derived->refunded)`
- `app/Domain/Pos/Services/PosDues.php:140-146`: open due counts only `status = delivered`.
- `InspectReturn::moveOrder` moves the order to `partially_returned` or `returned`.

**Evidence and impact:**
1. **A partial return drops the remaining due.** Take a POS sale of ৳1,000 with ৳600 on due. If the customer returns one ৳200 item, the order becomes `partially_returned` and disappears from `PosDues::open()`. The ৳400 still owed for the kept goods can no longer be collected through `CollectDue`, and the customer's due limit frees up.
2. **A refund makes the order look like it owes money.** On a fully paid order, a refund raises `due_total` by the refund amount. Example: COD ৳1,000 paid, one item returned, ৳300 refunded → `due_total = 300`. This follows DATABASE-DESIGN §7.4 literally, but "due" no longer means "the customer owes us". The consumers that read `due_total` as "amount to collect" are `OrderMessageData::cod_amount`, `EloquentShippableOrders::codAmount` and `BookingQueueReadModel`. They are safe today only because a refund happens after delivery.

**Root cause:** Due is derived from `grand_total`, which a return never reduces, and the open-due query uses status as a proxy for "still owes".

**Fix:**
- Compute the open due as `grand_total − returned goods value − paid + refunded`, with a clamp.
- Or select open-due orders by `due_total > 0` over `{delivered, partially_returned}` and reduce `due_total` at inspection by the returned goods value when nothing was captured.
- **Needs owner approval:** it changes the §7.4 formula and the POS due rule 33c.

### C-4 MEDIUM (verified): PayStation IPN is unauthenticated and the webhook group has no throttle

**Where:**
- `bootstrap/app.php:49-52`: the webhooks group uses `api` middleware only. The storefront and admin groups have `throttle:*`.
- `routes/api_v1_webhooks.php:36`
- `HandlePaystationNotification::receive`: the event id is `webhook:{invoice}:{trx_id}`, where `trx_id` comes from the body.

**Evidence:**
- For a known invoice (`{order number}-P{payment id}`; order numbers are sequential `TMB-YY-NNNNN`), every distinct `trx_id` value inserts a new `webhook_receipts` row and queues `ProcessPaystationReceipt`, which makes an outbound call to PayStation.
- The money is safe: only the re-query moves money, which honours rule 19. The cost is write amplification, queue flooding and burning the merchant's PayStation API quota.

**Fix:**
- Add a `throttle:webhooks` limiter (per IP and per provider) to the group.
- For PayStation, key the receipt on the invoice plus a time bucket, as the browser return already does, instead of the body's `trx_id`.
- This changes no business logic.

### C-5 LOW (verified): Coupon/promotion usage reversal runs synchronously after commit with no retry

**Where:**
- `Marketing/Listeners/ReverseUsageOnOrderCancelled.php` is not `ShouldQueue`.
- `ReverseOrderMarketingUsage` retries 3 times, inside the request.

**Impact:** If it still fails (lock wait or deadlock under flash-sale load), the cancel has already committed and the request returns 500. Flash units, budget and per-phone counts stay consumed for good, and nothing re-drives the reversal.

**Fix:** Make it a queued listener (`afterCommit`, `tries`, backoff). The work is already idempotent: usages are deleted per order. No business change.

### C-6 LOW (verified): `VerifyPayment` and `ReserveStock` are dead production code; `VerifyPayment` bypasses the flag-for-review path

**Evidence:**
- `grep -rlw VerifyPayment app routes` finds 0 users (one test). It applies a gateway answer directly, so an amount mismatch **throws** `PaymentAmountMismatch` instead of flagging the payment as `ReconcileOnlinePayment` does. Anyone who wires it up later reintroduces a rule-19 handling gap.
- `ReserveStock` is used only by 7 tests. `PlaceOrder` and `ChargeSale` call `StockReservations` directly.

**Fix:** Delete both, or make `VerifyPayment` a thin alias of `ReconcileOnlinePayment`. No business change.

### C-7 LOW (suspected): The stock lock order relies on the optimizer picking the `(variant_id, location_id)` index

**Where:**
- `StockLevelLocks.php:55-60`: `where location_id = ? and variant_id in (…) order by variant_id for update`
- Indexes on `stock_levels`: `unique(variant_id, location_id)` and the FK index `(location_id)`.

**Risk:** If MySQL chooses the `location_id` FK index (for example, once a branch holds a large share of the rows), rows are locked in primary-key order, and `ORDER BY` is applied afterwards by filesort. Level rows are created lazily, so PK order is not variant order. Rule 9 would then silently stop holding.

**Evidence that it holds today:** the MySQL fork-race tests pass on the current data shape (`CheckoutConcurrencyTest`, `FlashSaleConcurrencyTest`, `PosDueRaceTest`, `StockTransferConcurrencyTest`; CI `--group=mysql`).

**Fix:** `FORCE INDEX` on the unique key, or add a `(location_id, variant_id)` index so both access paths are variant-ordered.

### C-8 LOW (theoretical, not measured): The order-number counter row serialises every checkout and POS sale for the transaction's tail

**Where:** `OrderNumberGenerator::next()` takes `FOR UPDATE` on the single year row at `PlaceOrder` step 5 and `ChargeSale` step 6. The lock is held until commit: order items, payment, coupon and promotion locks, timeline.

**Estimate:** Throughput is bounded at about 1 / (tail duration). At an assumed 10–20 ms that is roughly 50–100 orders per second. This is ample for the business today, but it is the first global bottleneck.

**Fix (only if growth demands it):** Take the number as the last statement before commit, or use a gap-tolerant scheme. **Needs owner approval** if gap-free numbering matters (invoices).

### C-9 LOW (verified): Cross-domain direct writes (rule 2) in the money path

**Evidence:**
- `Ordering/Actions/RecordReturnToOrigin.php` calls Fulfilment's `MarkShipmentReturned` directly.
- `Inventory/Actions/ReceivePurchasedStock.php:103` updates `product_variants.cost_price` (Catalog) with a branch-specific weighted average. With several branches, the last receipt anywhere overwrites the global fallback cost used for cost snapshots at branches whose `avg_cost` is 0.

**Fix:**
- Either justify these writes in the deptrac config and docs, or move them to events.
- Stop overwriting the global `cost_price` from a branch receipt, or document it.

### C-10 LOW (verified): There are no tests for the gaps above

Missing tests:
- cancel or RTO of a paid online order
- return of a POS sale at a non-default branch
- partial return of a POS due sale
- a coupon `usage_limit_total` race. Only flash-sale and promotion races are forked; `CouponUsages::record` has no fork-race test.

### What held up under scrutiny (checked, no finding)
- **Checkout overselling:** all-or-nothing reservation under ordered `FOR UPDATE`, with a 10-way MySQL fork test.
- **Duplicate checkout:** cart row lock plus `cart_id` exists check, `Idempotency-Key` with an atomic lock, and fingerprinting.
- **Server-side pricing:** the client total is compared, never used (`PriceChanged`).
- **POS manual discount:** capped server-side and rejected over the cap, never clamped (33d). Negative values are blocked by the `MONEY` regex.
- **POS due limit:** re-checked under the customer row lock with a locking read (33c).
- **Refund over-payment:** prevented at approval by `ReturnQuantities::refundable()`, which counts every non-rejected refund. The cumulative `RefundCalculator` is exact to the poisha.
- **Payment transitions:** row-locked, idempotent, and refuse paid-on-mismatch or paid-after-close.
- **SSLCommerz:** signature checked before any parse or write.
- **bKash and PayStation:** treated only as triggers to re-query.
- **Loyalty:** idempotency keys are unique in the DB.
- **Coupon per-phone limits:** re-checked under the coupon row lock.

---

## 3. Reuse and duplication opportunities

1. **The three webhook handlers** (`HandleSslcommerzNotification`, `HandlePaystationNotification`, `HandleBkashCallback`) each carry an identical `KEPT_HEADERS`, `field()`, `finish()`, `storable()` and the insertOrIgnore-then-read receipt idiom. Extract a `WebhookReceipts` service (`record(provider, eventId, payload, headers, source)`, `finish()`), roughly 120 lines saved, so the receipt contract is enforced in one place.
2. **`ChargeSale::invalid()` and `CollectDue::invalid()`** are identical, and the same error-list → `ValidationException` shape appears in POS quotes. Move it to one `FieldErrors::toValidationException()`.
3. **The `Bulk{Confirm,MarkPacked,MarkShipped,MarkDelivered}Orders` Actions** are near-identical loops (sort ids, per-order try/catch, `BulkOrderOutcome`). Use a single `BulkOrderRunner` that takes a closure.
4. **`InspectReturn::shippingRefunded()`** duplicates half of `ReturnQuantities::shippingClaimed()`.
5. **`PosDues::money()` and `DrawerTotals`** each normalise SQL `SUM` results (float, int or string) into `Money`. Add `Money::fromAggregate(mixed)`.
6. **The "open order stock location"** (`StockLocation::defaultId()` in `PlaceOrder`, `EditOrder`, `ReleaseStock`, `ConsumeReservedStock`, `StockLedger`) should come from the order (see C-2), not be re-derived in five places.
7. **The coupon and promotion usage services** share `countFor()`, `assertInTransaction()` and the reverse loop shape. A small shared trait or base is warranted. Do not build a generic "usage" framework.

## 4. Scores (out of 10)

| Dimension | Score | Evidence |
|---|---|---|
| Code quality | 8 | Strict types, readonly Actions, enums for every status, bcmath `Money`, no floats in persisted money, transaction guards in every writer service. Long docblocks restate the docs (drift risk). `EditOrder` (327 lines) and `PayRefund` (216) are on the large side. |
| Reusability | 6 | The core primitives are shared well (`StockLevelLocks`, `PaymentTransitions`, `PricingPipeline` reused by POS and edit, `OrderDispatcher`). Peripheral code is copy-pasted (webhook handlers, bulk actions, validation helpers). |
| Maintainability | 7 | Domain boundaries are mostly enforced and invariants are asserted in code. Two implicit assumptions (default stock location; status used as a proxy for due) and the dead classes will bite as branches and refunds grow. |
| Business-logic correctness | 6 | The checkout, stock and payment state machines are strong and concurrency-aware. The refund lifecycle is incomplete for non-delivered paid orders (C-1, HIGH), and the POS multi-branch return and due semantics are wrong (C-2, C-3). |
| Testing of this scope | 7 | There are real MySQL fork-race tests for checkout, flash sale, POS due and transfers, plus role matrices. Gaps: paid-order cancel/RTO, POS returns, coupon total-limit race. The concurrency suite runs only in the CI `mysql` group, not in the default local `php artisan test`. |
