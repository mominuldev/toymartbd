# 02 — Database, data model and ledger domains

**Auditor:** independent review #2 of 5 (database and data model; Finance, Purchasing, Invoicing ledger correctness).
**Date:** 2026-12-20. **Branch:** `phase-10/deep-surfaces` @ `daf390ee`.
**Mode:** read-only on application code, migrations and the `toymartbd` dev database. Nothing in the repository was changed except this report and its schema snapshot.

Earlier audits and docs were not trusted. Every claim below is labelled **Verified** (I ran something or read the exact code path and quote it) or **Suspected** (it follows from reading the code, but I did not reproduce it).

---

## 0. What I actually ran (measured), and what I did not

| # | What | Result |
|---|---|---|
| M-1 | Created throwaway DB `toymartbd_audit_fresh` (utf8mb4_0900_ai_ci) on the local server — **MySQL 9.3.0**, not the 8.4 that CI and production use — and ran `php artisan migrate --force` on it. | **All 232 migrations ran with no error.** 170 tables. The migrate steps took 308 s in total on this machine (load from other agents; the figure shows only that a full replay is slow, not its production speed). **The DB is left in place, as the brief asked.** |
| M-2 | `mysqldump --no-data` of the fresh DB → `docs/audits/full-review-2026-12/02-database-fresh-schema.sql` (4,290 lines, AUTO_INCREMENT values removed). Same dump of the dev DB `toymartbd` (read-only, `--single-transaction`), then `diff`. | The schemas are **identical except one column comment** (`saved_replies.owner_user_id`). That migration was edited after the dev DB had applied it (commit `8d47f120`). See D-14. |
| M-3 | Reflection over every Eloquent model (`new $class()->getTable()`, `getCasts()`), compared with `information_schema`. | 147 models, 146 distinct tables. 24 tables have no model, and all 24 are legitimate (framework, pivot or sequence tables). No model points at a table that does not exist. `webhook_receipts` is owned by **two** models in two domains (D-19). There are 55 status/type/source-like string columns without an enum cast (D-22). |
| M-4 | `information_schema` sweeps: decimal precision, floats, int "money" columns, collations, engines, CHECK constraints, FK delete rules, `*_id` columns without an FK, indexes on the hot tables. | Results are quoted in §3 and §5. |
| M-5 | **Ledger probe** (`scratchpad/scripts/rollup_probe.php`), run inside a transaction that was **rolled back**. Through the real `Ledger` it wrote what `ExpenseEntries::approval` + `::payment` and `RecordRefundApproved` + `RecordRefundPaid` write, then compared `DailySummaryRollup::row()` with `LedgerTotals::recognisedByDay()`. | Rollup `rent = 20000.00` against the recognised ledger figure `rent = 10000.00`. Rollup `refund = 1000.00` against the ledger's `500.00`. **The long-range P&L double-counts these costs** — D-1. The rollback was verified: 0 probe rows remain. |
| M-6 | Seeded the throwaway DB (`db:seed`, then `PerformanceVolumeSeeder`: 5,000 products, 20,000 customers, 50,000 orders), then timed the finance invariant, receivables, rollup and projector, and ran `EXPLAIN` on the hot queries. | §6. |
| M-7 | `git log` on `database/migrations`. | 5 commits modified applied migrations (D-13, D-14). Migration filenames run up to `2026_12_30_…`, but the newest was committed on **2026-12-20** (D-15). |

**Not done:**
- `php artisan test` was not run (another auditor owns it).
- The two concurrency races (D-2, D-8) were not reproduced.
- Nothing was tested on MySQL **8.4**. Every MySQL result here is from 9.3.
- Production data was not inspected. There is no production DB on this machine.

---

## 1. Coverage checklist

| Area | Files | Status |
|---|---|---|
| `database/migrations` | 232 | All indexed by table and operation (`create`/`table`/data writes). ~60 hot or data-bearing ones read in full: orders, order_items, financial_transactions, stock_*, invoices ×4, credit_notes, payments, webhook_receipts, payment_gateways, courier provider rows, every data migration and every `orders` ALTER. The rest were checked through the generated schema (M-2), not line by line. |
| `database/seeders` | 29 + `Demo/` (5) | `DatabaseSeeder`, `PerformanceVolumeSeeder` and `DeliverySeeder::PROVIDERS` read. The demo seeders were executed (M-6), not read line by line. |
| `database/factories` | 23 | Listed only. Not reviewed for realism. |
| `app/Models` (+ Builders, Enums, Exceptions) | `User`, `Setting`, `SystemHeartbeat`, `AuditSensitive` | `AuditSensitive` read (`#[Table]`, insert-only builder). |
| Domain models | 147 Eloquent classes | All reflected (M-3). Every append-only guard was listed by grep. Models read in full: Finance (all), FinancialTransaction, Order, OrderItem, Invoice, CreditNote, ShortLink, Customer (partial). |
| `app/Domain/Finance` | ~95 files | Ledger writer, DTO, enum, every `LedgerEntry` call site (19), Receivables, OrderLedgerSources, OrderFinancialsProjector, FinanceInvariant, DailySummaryRollup, DailyTotals, SummaryTotals, PnlLayout, ExpenseEntries, MarkExpensePaid, RecordCodReceived, RecognizeOrderRevenue, RecordGatewayFees, every Listener. `ProfitAndLoss`, `Profitability`, `OrderProfitBreakdown` and `SettlementMatcher` were **only skimmed**. |
| `app/Domain/Purchasing` | ~45 files | ReceivePurchase, RecordSupplierPayment, BookThirdPartyLandedCosts. The services (`PurchaseQuoter`, `ReceiptCalculator`, `LandedCostApportioner`) were **not** reviewed line by line. |
| `app/Domain/Invoicing` | ~35 files | Invoice and credit-note schema and uniqueness, `OrderEditDelta`, the number generators (via the earlier LOAD audit, re-checked against the schema). The PDF and branding services are **not reviewed**. |
| `docs/DATABASE-DESIGN.md` | 737 lines | §3.7, §6 and §7 checked against the code. Every table was grepped against the doc (D-20). |

---

## 2. Findings

Severity is judged by data correctness first, then scale. File:line references are to `daf390ee`.

| ID | Sev | Where | Evidence | Root cause | Impact | Fix | Status |
|---|---|---|---|---|---|---|---|
| **D-1** | **CRITICAL** (finance truth) | `Finance/Services/DailySummaryRollup.php:61-75`; `Finance/Reports/SummaryTotals.php:21-22,51-66`; `Finance/Services/ExpenseEntries.php:49-62`; `Finance/Listeners/Refunds/RecordRefundPaid.php:30-40` | M-5: a rent expense approved unpaid and then paid gives rollup `rent=20000.00` against the recognised ledger figure `10000.00`. A paid refund gives `refund=1000.00` against `500.00`. SummaryTotals' own docblock states the assumption "every entry of a P&L type is a recognised one". `ExpenseEntries::payment()` (type = the category's P&L type, `isRecognisedRevenue: false`) and `RecordRefundPaid` (type `refund`, not recognised) both break it. | The per-type rollup columns sum the entries **without** filtering `is_recognised_revenue`. Cash-only "payment" entries reuse the P&L type of the cost they settle. | A P&L for a range longer than 92 days (`DailyTotals::LONG_RANGE_DAYS`) reads the rollup. It **overstates** every expense that was paid after approval, and every paid refund, by 100 %. The same period gives a different P&L at ≤92 days than at >92 days. `net_profit` in the rollup is right, so the statement fails to reconcile. | Make the type columns recognised-only: `SUM(CASE WHEN is_recognised_revenue THEN amount END)` per type, or add `->where('is_recognised_revenue', true)` to the type-column query and keep the cash totals separate. Then `toymart:finance:rollup --from=<first ledger date>`. Add a test with a paid-later expense and a paid refund over a 93-day range. | **Verified** (M-5) |
| **D-2** | **HIGH** | `Finance/Services/EloquentLedger.php:47-52`, `OrderFinancialsProjector.php:52-58,160-179` | `refresh()` recomputes `order_financials` with a plain (non-locking) SELECT over the ledger, then `upsert`s the result. On delivery, `RecognizeOrderRevenue` (OrderDelivered) and `RecordCourierCodFee` (ShipmentDelivered) are both queued on `critical`, so two workers can run them at the same moment for one order. | A read-compute-write on a projection with no lock. Under REPEATABLE READ each transaction computes from a snapshot that lacks the other's uncommitted rows, and the last upsert wins. | `order_financials` silently drifts from the ledger. Rule-level invariant §7.2 then fails at 01:30 (`toymart:finance:verify`), with no visible cause. Order-level profit is wrong until someone runs `--rebuild`. | Serialise per order: inside `refresh()`, `SELECT id FROM orders WHERE id IN (…) ORDER BY id FOR UPDATE` before computing. Or make the projection refresh an after-commit, per-order `ShouldBeUnique` job. | Suspected (code path read; race not reproduced) |
| **D-3** | **HIGH** | `routes/console.php:55-59`; `RollupDailyFinanceCommand.php:28-30` | The nightly rollup rebuilds only yesterday and today. Many ledger rows are **back-dated**: expenses post on `expense_date` (approved later), `cod_received` on the remittance date, gateway fees on delivery day, supplier payments on `paid_at`, voids and refunds on their own dates. | The rollup assumes the ledger only appends for "now". | Every row in `daily_financial_summaries` older than yesterday goes stale as soon as a back-dated entry lands. The long-range P&L (D-1 path) and `cod_receivable_closing` are then wrong, with no alert. | Roll up a rolling window (e.g. the last 45 days) nightly. Or record the dirty Dhaka dates (`min(occurred_on)` of each ledger batch, in a `finance_dirty_dates` table or a cache set) and rebuild those. Extend `finance:verify` to compare a sample of summary rows with the ledger. | Verified (code) |
| **D-4** | **HIGH** | `Finance/Actions/RecordGatewayFees.php:15-24`; `Payment/Actions/*` (no ledger writes) | Grep for `isCashMovement: true` in M-4: no online-gateway capture (SSLCommerz, bKash, Paystation) is ever booked as cash. The docblock says the fee "is netted from a settlement we do not book yet". Refund **payouts** for the same orders are booked as cash out (`RecordRefundPaid`). | Online settlement was deferred. | `cash_in`/`net_cash` in the summaries and the cash figures on the dashboard (`LedgerFigures.php:84`) leave out every prepaid order's money but include its refunds, so cash is understated. Rule 10's "cash on remittance" has no remittance path for gateways. | Add a `gateway_settlement` source (one per settlement statement line, like `courier_settlement_item`) writing `type=pos_receipt`-like cash-in (or a new `GatewayReceived` type, cash, not revenue). Until then, label the cash figures "excludes online-gateway receipts". | Verified (code) |
| D-5 | MEDIUM | `Finance/Listeners/Settlement/BookCourierSettlement.php:56-62`, `RecordCourierCharge.php:47-56`, `RecordCourierCodFee.php` | The settlement writes `courier_charge`/`courier_cod_fee` under the **same key** (`shipment`, id) that booking and delivery use: "whichever comes first wins". | The idempotency key is meant for replays, but it is used here to pick between two different amounts. | When the quoted charge at booking differs from what the courier actually netted, the actual is dropped. The P&L carries the estimate. Booking-time entries are also flagged `is_cash_movement = true` on the **booking** date, but the courier nets the cash at remittance, so the dated cash flow is off. | On settlement, write `courier_charge_adjustment` (a new source `courier_settlement_item`, type `courier_charge`, in or out by the delta). Book the booking-time charge as non-cash and move the cash leg to settlement. | Verified (code) |
| D-6 | MEDIUM | `Finance/Services/Receivables.php:126-132` | COD receivables count only orders where `orders.payment_method = 'cod'` (a string compare; the column is "PaymentMethod of the **first** payment", with no enum cast). | The receivable is derived from a denormalised first-payment column. | An order with a manually recorded bKash **advance** (the `delivery.cod_advance` rule, "arranged by phone") whose first payment is bKash drops out of receivables, even though the courier still collects the balance. A COD order with an advance keeps the full revenue as receivable, because the advance is never booked as cash (D-4). | Compute "collectable" from the order's COD payment rows (pending, then paid via `CollectCodPayment`), not from `orders.payment_method`, and subtract non-COD payments. Cast `orders.payment_method` to `PaymentMethod`. | Suspected (depends on how staff record advances) |
| D-7 | MEDIUM | `Finance/Services/ExpenseEntries.php:69-82` | `void()` rebuilds the reversing entry from the expense's **current** category (`resolvedLedgerType()`, `isRecognised()`), not from the entry it reverses. | The reversal is re-derived instead of mirrored. | If an admin changes a category's `ledger_type` or `capitalised` flag between approval and void, the void posts to a different type or recognition flag. Per-type P&L lines then never net to zero. | Read the original `(expense, id)` ledger row and mirror its `type`/`is_recognised_revenue`/`is_cash_movement` with the direction flipped. | Suspected |
| **D-8** | MEDIUM | `Finance/Services/EloquentLedger.php:36-40,64-72` | On a unique violation the batch is "re-filtered once" by a **non-locking** SELECT. Inside a caller's `DB::transaction` (e.g. `RecognizeOrderRevenue`), REPEATABLE READ returns the same snapshot, so the winner's row stays invisible and the retry INSERT fails again. | A snapshot read is used to observe a concurrent commit. | A failed job attempt and a retry, not corruption (the unique key holds). Noise in Horizon, and a wasted transaction on the `critical` queue. | Use `insertOrIgnore` (MySQL `INSERT IGNORE` on the unique key) for the batch, then read back which keys are ours. Or make the re-check `lockForUpdate()`/`sharedLock()`. | Suspected |
| D-9 | MEDIUM | `Finance/Listeners/Purchasing/BookThirdPartyLandedCosts.php:50-53` | Idempotency is `expenses.description LIKE 'GRN-… · %'`. The description is editable (`UpdateExpense`) and has no index. | There is no structured link between an expense and the receipt it came from. | A replayed event after an edit creates a second capitalised expense, i.e. double cash out. The LIKE scans `expenses`. | Add `expenses.source_type`/`source_id` (nullable, UNIQUE together) or `purchase_receipt_id` (UNIQUE), and key on it. | Verified (code) |
| D-10 | MEDIUM (scale) | `FinanceInvariant.php:28-31`; `OrderFinancialsProjector::computeMany(null)` | `drift()` loads every `order_financials` row and computes every order's row in PHP memory, over 13 grouped queries (one per mapped source). | Whole-table work is done in one pass. | It grows linearly with orders, in memory. See M-6 timings in §6. | Chunk by order-id range (e.g. 5,000 ids per pass), or compare in SQL with a `GROUP BY` over `financial_transactions` joined to `order_financials`. | Measured (§6) |
| D-11 | MEDIUM (scale) | `financial_transactions` has no `order_id`; `OrderLedgerSources::MAP` (13 sources); `Receivables::receivedByOrder` | Every per-order read (projection, receivables, breakdown) runs 13 queries, each joining `financial_transactions` to a source table to find the order. | Polymorphic source with no denormalised owner. | Per-order reads cost O(sources). Joins across `refunds`, `shipments` and `expenses` grow with them. | **Additive:** a nullable `order_id` (indexed) on `financial_transactions`, filled by the writer from `OrderLedgerSources` at insert, and backfilled once. The ledger stays append-only. `order_id` is written once, at insert. | Verified (code) |
| D-12 | MEDIUM | `0001…` → `2026_12_30…`: 13 data migrations | Reference data lives in migrations: payment gateways (`2026_11_20_600000`, `2026_12_11`, `2026_12_17`), courier providers (`2026_12_26_100000/200000`, which read `DeliverySeeder::PROVIDERS`), the default stock location, system media folders, and six notification-template migrations that call **live app services** (`SyncDefaultTemplates`, `TemplateMeasurer`, `TemplateVersions`, `BuildPageLayoutFromContent`). | Data and schema are mixed. Migrations depend on code that keeps changing. | (a) Any schema dump/squash **drops this data on fresh installs** (§4). (b) A later change to those services can break a fresh `migrate` years from now. (c) Reference data has two sources of truth (migration + seeder for providers and media folders). | Move all reference rows into idempotent seeders (`ReferenceDataSeeder`: gateways, providers, default location, system folders, templates). Leave the old migrations untouched. See §4. | Verified |
| D-13 | MEDIUM | `2026_12_15_100000_rename_brand_in_notification_templates.php:62-66`; `2026_12_02_200400_update_birthday_reminder_templates.php:24-33` | The rebrand commit `86056049` ran a blind search/replace over **applied** migrations. The rename regex `/Toy Mart BD/u` became `/Smart Junior/u` (a no-op). `'Toy Mart BD'` is now only partly caught by `/Toy Mart(?=…)/`, which turns it into **"Smart Junior BD"**. The birthday migration's "replace if unchanged" baseline now says "Smart Junior", so rows still holding the old "Toy Mart BD" default no longer match. | Global find/replace touched history. | On any environment that has **not yet** run these two migrations (staging, a restored backup, production if templates were seeded earlier), customers get "Smart Junior BD" and the stale birthday copy. Dev is unaffected (already applied). | Restore the original patterns in those two files (`git show 86056049^:<path>`). History stays truthful, and a fresh install still ends on "Smart Junior" because `SyncDefaultTemplates` seeds the new copy. Add a CI guard: `git diff --name-status origin/main -- database/migrations | grep '^M'` fails the build. | Verified (git) |
| D-14 | LOW | `2026_12_21_100000_create_saved_replies_table.php:24`; `2026_12_16_200000_create_recommendation_events_table.php` | M-2: dev and fresh schemas differ by one column comment. Commits `8d47f120` and `2e4f8d75` edited applied migrations (a comment, an index name). | Applied migrations were edited. | Environments disagree on the schema. The index rename is harmless only because the old name never applied anywhere (it was too long for MySQL). | The same CI guard as D-13. Comment fixes go in a new migration. | Verified |
| **D-15** | MEDIUM | `database/migrations/2026_12_21_*` … `2026_12_30_100000_*` (27 files) | `2026_12_30_100000_add_labour_cost_to_purchase_receipts_table.php` was committed on 2026-12-20. Filenames run up to 10 days ahead of their commit dates. | Timestamps were hand-picked to sort after earlier work. | A migration made today with `make:migration` (`2026_12_20_…`) sorts **before** 27 already-applied ones. In production it runs last; on a fresh install it runs earlier. If it touches a table created on `2026_12_21+` (saved_replies, inbox_*, guest_wishlists, short_links, fraud_check_*), fresh installs break. | Policy: new migrations take `max(existing timestamp) + 1` until real time passes `2026_12_30`. Add a CI check that new migration filenames sort after the newest one on `main`. | Verified |
| D-16 | MEDIUM | `financial_transactions` indexes | `financial_transactions_occurred_on_type_index (occurred_on,type)` is a strict left prefix of `ft_report_cover_idx (occurred_on,is_recognised_revenue,is_cash_movement,type,direction,amount)`. | The covering index was added later; the old one was not dropped. | Every ledger insert maintains 6 B-trees (PK + 5). One of them is redundant. | Expand-and-contract: confirm with `EXPLAIN` that queries using `(occurred_on,type)` pick the covering index, then drop `occurred_on_type_index` in a new migration. | Verified |
| D-17 | LOW | `tracking_events` | `tracking_events_event_id_index (event_id)` is a left prefix of `tracking_events_idempotent UNIQUE (event_id,event_name,source)`. | Redundant index. | Insert cost on a high-volume table. | Drop it in a new migration. | Verified |
| D-18 | MEDIUM (growth) | `routes/console.php` (full `Schedule::` list read) | No retention or pruning for: `tracking_events`, `recommendation_events` (one row per **impression**), `notification_logs`, `activity_log` (`clean_after_days=365` is configured but `activitylog:clean` is not scheduled), `webhook_receipts` (full JSON payload + headers), `courier_tracking_events`, `ai_requests`, `customer_otps`, `personal_access_tokens` (`sanctum:prune-expired` not scheduled), `failed_jobs`, `system_heartbeats`, `monitoring_alerts`, `live_chat_sessions`. Only `inbox_webhook_receipts`, `short_links`, order tracking contexts, carts, guest wishlists and inbox media are pruned. | Unbounded-growth tables have no retention policy. | Disk and index growth. `webhook_receipts` keeps courier/gateway payloads (names, phones, addresses) indefinitely, against the spirit of rule 20. | Per table: decide a retention (e.g. impressions 180 d → aggregate into a daily table; webhook payloads 90 d; OTPs 7 d; heartbeats 30 d), add `MassPrunable` + `model:prune`, and schedule `activitylog:clean` and `sanctum:prune-expired`. Ledgers, order events and stock movements stay forever (partition by year when they pass ~50 M rows). | Verified |
| D-19 | LOW | `Payment/Models/WebhookReceipt.php`, `Fulfilment/Models/CourierWebhookReceipt.php` | Both models map to `webhook_receipts` (M-3). | Two domains share a table. | Cross-domain coupling. One domain's retention or index change affects the other. Rule 2 says cross-domain writes go through events. | Keep one table, but own it in a `Support`/`Integration` module, or split it into `payment_webhook_receipts`/`courier_webhook_receipts` (expand-and-contract). | Verified |
| D-20 | MEDIUM (maintainability) | `docs/DATABASE-DESIGN.md` | 32 domain tables (41 counting framework ones) never appear in the doc, among them `stock_transfers`, `stock_transfer_items`, `inventory_alerts`, `order_notes`, `product_imports`, `report_schedules`, `retargeting_*`, `saved_replies*`, `inbox_posts/comments/broadcasts/follow_ups/…`, `messenger_templates`, `monitoring_alerts`, `system_heartbeats`, `ad_spends`, `ai_*`, `notification_template_versions`, `order_tracking_contexts`, `video_lengths`. §6's planned `stock_levels ((on_hand - reserved))` index was never built. "As built" paragraphs are appended to sections rather than folded in. | The doc is not regenerated from the schema. | The "Schema, transactions, invariants" doc CLAUDE.md points to is not the source of truth. | Make the committed schema snapshot (§4) the shape authority, and keep DATABASE-DESIGN for invariants and reasoning, with one line per table linking to its migration. | Verified |
| D-21 | LOW | Whole schema | `information_schema.check_constraints` = **0**. Ledger `amount ≥ 0`, `direction ∈ {in,out}`, `stock_levels.reserved ≥ 0` and `quantity > 0` are enforced only in PHP (`LedgerEntry` constructor and models). Append-only is enforced only through Eloquent events: a `DB::table()->update()` would bypass it (grep found **no** such write today). The `audit_sensitive` migration documents a `GRANT SELECT, INSERT`, but no grant script exists. | Database-level guards are missing. | A future raw query or console fix can corrupt a ledger with nothing stopping it. | Add MySQL CHECK constraints in a new migration (MySQL only; SQLite tests unaffected via a driver guard), and ship the documented `GRANT` for `financial_transactions`, `stock_movements`, `order_events` and `audit_sensitive` in the deploy runbook. | Verified |
| D-22 | LOW | 55 string columns (M-3) | Examples: `orders.payment_method` (compared as the literal `'cod'` in `Receivables.php:130` and `RecordCodReceived.php:39`), `pos_sales.discount_reason` (rule 33d's `DiscountReason` enum exists, but the column is not cast), `order_items.recommendation_source`, `purchase_receipts.costs_payment_method`, `invoices.payment_method`, and many `*_reason` and `source` columns. | Casts were not applied consistently. | Invalid values can be written, and string literals are duplicated. | Cast to the existing enums. Where no enum exists, add one, or document the column as free text. | Verified |
| D-23 | LOW | missing FKs (M-4 list) | No FK on `coupon_usages.customer_id`, `promotion_usages.customer_id`, `carts.customer_id`/`order_id`/`recovered_order_id`, `automation_sends.customer_id`/`coupon_id`, `notification_preferences.customer_id`, `customers.user_id`, `shipments.courier_location_id` (no index either), `invoices.order_event_id`, `slug_history.user_id`, `expenses.shipment_id` (doc: "no FK yet"), `retargeting_sends.cart_id`, `inbox_unanswered_questions.last_message_id`. Deliberate and acceptable: `orders.cart_id` (doc), the polymorphic `*_type/_id` pairs, and analytics tables. | FKs were added inconsistently. | Orphans are possible. `shipments.courier_location_id` is unindexed. | Add the FKs with `nullOnDelete` in new migrations, after an orphan check query on production. | Verified |
| D-24 | LOW | `orders` | No index for `cancelled_at`, `returned_at` (each is counted per Dhaka day by `DailySummaryRollup`), or `verification_status` (the verification queue). `customers.created_at` (new-customers count) is not indexed either. | — | Full scans in the nightly rollup and the verification queue as tables grow (§6 EXPLAIN). | See §5. | Measured (§6) |
| D-25 | LOW | `recommendation_events` | `RecommendationFunnel.php:35` runs `MIN(occurred_at) WHERE event IN (…)`, and `:43-47` runs a range on `occurred_at` alone. The only index is `(placement, occurred_at)`. | — | Full scan of the largest analytics table on every funnel report. | Index `(occurred_at)`, or `(event, occurred_at)`. Better: store "first measured" once in settings. | Verified (code) |
| D-26 | LOW | `2026_12_02_200300_add_coupon_id_to_automation_sends_table.php:27` | A schema migration also runs `DELETE … WHERE automation='birthday'`. `down()` cannot restore the rows. | Data and schema are mixed in one migration. | An irreversible data loss hidden in an "add column" migration. Documented as dev-only. | Policy: destructive data changes go in a separately named migration, with the reason in its name. | Verified |
| D-27 | INFO | 8 migrations | `down()` is a no-op for 7 data migrations and the media backfill. That is acceptable, because data migrations are forward-only. | — | Rolling back past them leaves data behind. | Document "forward-only" in each docblock (most already do). | Verified |
| D-29 | LOW (dev env) | `composer.json:49` (`laravel/telescope` in require-dev, auto-discovered); no `config/telescope.php`; no `telescope_entries` migration | `storage/logs/laravel.log` is **1.2 GB**, full of `Table 'toymartbd.telescope_entries' doesn't exist`. A long artisan command (the volume seeder) ran out of memory in Monolog (M-6). | Telescope is enabled by default but was never installed. | Disk fills up locally, long commands die, and real errors are buried. | Either `php artisan telescope:install` + migrate (dev only), or add `laravel/telescope` to `extra.laravel.dont-discover` and set `TELESCOPE_ENABLED=false` in `.env.example`. | Verified |
| D-28 | INFO | `.github/workflows/ci.yml:110-130` | The SQLite Pest job is commented out ("run it locally before every push"). Only `--group=mysql` runs in CI. | — | The two "asserted on every build" invariants (CLAUDE.md, Working practice) are **not** asserted on every build. Cross-reference for the testing auditor. | Re-enable it, or run the invariant tests in the MySQL job. | Verified |

**Verified correct** (checked, so the next reviewer can skip them):
- Every money column is `DECIMAL(14,2)`, apart from the documented 4-dp unit costs (`cost_price_snapshot`, `avg_cost`, `unit_cost`, `landed_unit_cost`, `avg_cost_before/after`) and non-money ratios.
- There are no FLOAT/DOUBLE columns.
- Every table and every column is `utf8mb4_0900_ai_ci`, and every table is InnoDB (rule 34). `short_links.code` uses a lower-case alphabet, so the case-insensitive collation is safe.
- No `deleted_at` on `orders` (rule 12). `Order`, `OrderItem` and `Payment` throw on delete.
- Append-only guards exist on 24 models, including `FinancialTransaction`, `StockMovement`, `OrderEvent`, `Invoice`, `CreditNote`, `LoyaltyTransaction`, `CapitalEntry`, `SupplierPayment` and `PosSale`.
- No `update`/`delete` on `financial_transactions` or `stock_movements` anywhere in `app/` or `database/seeders`.
- Every `LedgerEntry` dates through `DhakaDate` or `LedgerEntry::dhakaDateOf`, and `EloquentLedger` normalises `occurred_on` to Asia/Dhaka (rule 11). `DailySummaryRollup` buckets order counts with `DhakaDate::utcBounds()`.
- The revenue/cash split (rule 10) is respected per entry: revenue is recognised non-cash, `cod_received`/`pos_receipt` are cash and not revenue. D-1 and D-4 are aggregation and coverage gaps, not wrongly flagged entries.
- Invoices: "one original per order" is enforced with a virtual-column UNIQUE `(type, original_order_key)` that works on MySQL and SQLite. Credit notes are idempotent on UNIQUE `(source_type, source_id)`.
- Purchase receiving locks the PO before stock levels, ascending variant ids (rule 9), and writes no ledger row (by design).

---

## 3. Schema inventory

### 3.1 Totals (fresh install, M-1/M-2)
- **170 tables**, from 232 migrations: 3 framework, **165** `create`, **67** ALTER (`Schema::table`) migrations across **38** tables, and **13** migrations that write data.
- 147 Eloquent models. Tables with no model (all expected): `activity_log`, `cache`, `cache_locks`, `failed_jobs`, `jobs`, `job_batches`, `migrations`, `password_reset_tokens`, `sessions`, `personal_access_tokens`, `permissions`, `roles`, `model_has_permissions`, `model_has_roles`, `role_has_permissions`, `barcode_sequences`, `invoice_number_sequences`, `order_number_sequences`, `shipment_number_sequences`, `blog_post_tag`, `category_product`, `variant_attribute_values`, `cms_block_media`, `report_schedule_recipients`.
- Soft deletes only on `products`, `categories` and `customers`. Unique keys stay global (e.g. `customers.phone`), and the code reads with `withTrashed()` where needed. Checked.
- FK `ON DELETE CASCADE` hangs off: `products` (variants, images, relations, category links, wishlists, copurchases), `customers` (addresses, children, **message consents**, wishlist), `refunds`→`refund_items`, `order_returns`→items, and the content/inbox parents. Product hard-delete is in practice blocked by `stock_movements.variant_id RESTRICT`. The cascade from customers to consents erases the consent trail on a hard delete (customers are soft-deleted, so this is latent).

### 3.2 ALTER-chain inventory (tables changed after their CREATE)

| ALTERs | Table | CREATE | ALTER migrations |
|---|---|---|---|
| 4 | `inbox_conversations` | 2026_12_07_400000 | 2026_12_18_100000, 2026_12_22_200000, 2026_12_23_300200, 2026_12_23_300300 |
| 4 | `invoices` | 2026_11_30_400100 | 2026_12_02_100000 (+virtual column, 2 UNIQUE), 2026_12_02_100100 (drop UNIQUE, add index), 2026_12_03_300100, 2026_12_03_600000 |
| 3 | `product_images` | 2026_11_12_110400 | 2026_11_13_100000, 2026_11_13_100100, 2026_11_17_100200 (+ backfill 2026_11_17_100300) |
| 3 | `products` | 2026_11_12_110000 | 2026_11_16_400000, 400100, 400200 |
| 3 | `users` | 0001_01_01_000000 | 2026_11_11_100000, 2026_12_05_100000, 2026_12_10_100000 |
| 2 | `categories` | 2026_11_12_100000 | 2026_12_13_100000, 2026_12_13_100100 |
| 2 | `coupons` | 2026_11_15_100000 | 2026_11_28_500600, 2026_12_02_200200 |
| 2 | `daily_financial_summaries` | 2026_11_20_300400 | 2026_12_06_310200, 2026_12_07_710300 (one column per new `LedgerEntryType` — see note) |
| 2 | `orders` | 2026_11_15_200300 | 2026_11_30_100000 (index), 2026_12_07_710900 (`manual_discount`) |
| 2 | `pos_held_sales` | 2026_12_07_710200 | 2026_12_07_710700, 710800 |
| 2 | `pos_sales` | 2026_12_07_710100 | 2026_12_07_710400, 711000 |
| 2 | `purchase_receipts` | 2026_11_20_100300 | 2026_11_20_100700, 2026_12_30_100000 |
| 2 | `refunds` | 2026_11_15_200800 | 2026_11_20_500200, 2026_12_25_300000 |
| 2 | `saved_replies` | 2026_12_21_100000 | 2026_12_21_100200, 2026_12_23_100200 |
| 2 | `stock_locations` | 2026_11_14_200000 | 2026_11_18_100040, 2026_12_06_300000 |
| 1 each | `automation_sends`, `capital_holders`, `cart_items`, `carts`, `courier_providers`, `credit_notes`, `customer_message_consents`, `customers`, `expense_categories`, `financial_transactions`, `inbox_messages`, `inbox_posts`, `notification_logs`, `notification_templates`, `payments`, `promotions`, `purchases`, `report_schedule_runs`, `saved_reply_messages`, `seo_meta`, `shipments`, `stock_adjustment_items`, `stock_adjustments` | | |

The chains are short. The deepest is 4, and no column is added and later dropped or retyped. Folding them is a readability win, not a correctness fix. There are **no conflicting or redundant definitions** in the final schema apart from D-16/D-17. `invoices_type_order_unique` is created and later dropped, and the dump shows it absent.

**Coupling note:** `DailySummaryRollup::row()` spreads `...$byType` over **every** `LedgerEntryType` case into the upsert. A new enum case without a matching `daily_financial_summaries` column makes the nightly rollup throw "unknown column". The two ALTERs above exist for exactly that reason. Add a test asserting that every `LedgerEntryType` value is a column, or keep the type totals in a narrow child table (`summary_date, type, amount`), which needs no migration per type.

### 3.3 Data-bearing migrations (must survive any consolidation)

| Migration | Writes | On a fresh DB | Where it should live |
|---|---|---|---|
| 2026_11_12_620300, 2026_11_28_500500, 2026_11_28_600100, 2026_11_30_400400, 2026_12_02_200400, 2026_12_15_100000 | notification templates (via `SyncDefaultTemplates` and friends) | inserts the defaults | `ReferenceDataSeeder` → `SyncDefaultTemplates` (already idempotent) |
| 2026_11_14_200000 | default `stock_locations` row `main` | inserts | seeder |
| 2026_11_17_100000 | system `media_folders` | inserts (MediaFoldersSeeder also does) | seeder only |
| 2026_11_20_600000, 2026_12_11_100000, 2026_12_17_100000 | `payment_gateways` rows (sslcommerz, paystation, bkash) | inserts | seeder |
| 2026_12_26_100000, 2026_12_26_200000 | `courier_providers` rows (carrybee, redx) from `DeliverySeeder::PROVIDERS` | inserts | `DeliverySeeder` (already the source) |
| 2026_11_17_100300 | media backfill for product images | no-op (empty) | stays as history only |
| 2026_12_07_720000 | page layouts from `cms_pages.content` | no-op (empty) | stays as history only |
| 2026_12_02_200300 | deletes birthday `automation_sends` | no-op | stays as history only |
| 2026_11_12_110000 | FULLTEXT index only when the driver is MySQL | — | the schema dump captures it for MySQL; SQLite runs the migration as today |

### 3.4 Expand-and-contract and lock review
- Both `orders` ALTERs (an index; `ADD COLUMN manual_discount … AFTER promotion_discount`) are online on MySQL 8.0.29+/8.4: secondary index builds are INPLACE with LOCK=NONE, and ADD COLUMN at any position is INSTANT. Neither blocks `orders` writes. Laravel issues no `ALGORITHM=` clause, though, so a future ALTER that MySQL cannot do INSTANT/INPLACE (a type change, a PK change, `->change()`) would silently fall back to COPY. **Recommendation:** for `orders`, `order_items`, `financial_transactions` and `stock_movements`, write ALTERs as `DB::statement('ALTER TABLE … , ALGORITHM=INSTANT')` (or `INPLACE, LOCK=NONE`), so MySQL refuses rather than copies.
- No migration renames or drops a populated column, and none uses `->change()`. The only destructive data step is D-26.
- Irreversible (no-op `down()`): the 8 listed in D-27.

---

## 4. Database consolidation plan

### 4.1 The owner's goal, restated
Fresh installs should get the **final** table shapes without replaying 67 ALTERs, but applied history must stay intact and no migration may be deleted or rewritten (CLAUDE.md rule; this brief's rules).

### 4.2 Options

| Option | How | Keeps history? | Deletes migrations? | Fresh install = full history? | Verdict |
|---|---|---|---|---|---|
| A. `php artisan schema:dump` (no `--prune`) | Writes `database/schema/mysql-schema.sql` (DDL plus the `migrations` table rows). On a **fresh** DB, `migrate` loads the dump first and then runs only migrations not listed in it. Existing DBs ignore the dump, because their `migrations` table is not empty. | Yes. Every migration file stays and still runs on existing DBs. | No (only `--prune` deletes, and it is forbidden here). | Yes for **schema**. **No for data**: the 13 data migrations are marked as run without running, so gateways, providers, templates, the default location and the system folders would be missing (§3.3). | **Recommended**, together with step 2 below. |
| B. Hand-written canonical `CREATE` file | A `docs/schema/canonical.sql`, generated from a fresh DB, used only as documentation. | Yes | No | Only as documentation. It is never executed, so it drifts unless generated. | Useful as **documentation** (the dump in A already is this). On its own it does not change installs. |
| C. Squash: replace the 232 files with new CREATE migrations | Delete old files, write ~165 canonical creates. | **No**: every existing DB has 232 rows in `migrations` that no longer match files. | **Yes** | — | **Rejected.** It violates "do not delete or rewrite applied migrations" and breaks `migrate:status`/rollback on every existing DB. |
| D. Edit the CREATE migrations in place to fold the ALTERs, and make the ALTERs no-ops guarded by `hasColumn` | — | Technically | No, but **rewrites** applied migrations | Yes | **Rejected.** It rewrites applied migrations (forbidden), and it is exactly the class of edit that caused D-13/D-14. |

### 4.3 Recommended procedure (Option A + reference-data seeder)

1. **Move reference data out of migrations (code change, no schema change).** Create `database/seeders/ReferenceDataSeeder.php`, idempotent through `updateOrInsert`/`insertOrIgnore` keyed on `code`/`system_key`. It calls `SyncDefaultTemplates`, `DeliverySeeder` (providers), `MediaFoldersSeeder`, and new `PaymentGatewaysSeeder` and `StockLocationsSeeder`. `DatabaseSeeder` calls it first. The deploy pipeline already runs "the roles seeder, the full reference seed only on a fresh install" (`ci.yml:312`): make it run `ReferenceDataSeeder` on **every** deploy, since it is idempotent. **Do not edit or delete the old data migrations**: on existing DBs they already ran, and on fresh DBs the dump marks them as run while the seeder supplies the rows.
2. **Freeze the migration-timestamp problem first (D-15)**, so the dump's migration list and the files agree. Wait until the real date passes `2026_12_30`, or name the next migration after the newest one.
3. **Generate the dump** from a fresh MySQL **8.4** (CI's version, not the local 9.3):
   ```bash
   mysql -e "CREATE DATABASE toymartbd_schema CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci"
   DB_DATABASE=toymartbd_schema php artisan migrate --force
   DB_DATABASE=toymartbd_schema php artisan schema:dump        # NO --prune
   git add database/schema/mysql-schema.sql
   ```
   The dump includes the 232 `migrations` rows (batch 1), so every existing file is "already run" for a fresh DB.
4. **Prove equivalence in CI** (new job, MySQL 8.4 service), so it is enforced on every build and never claimed:
   ```bash
   # A: full history
   DB_DATABASE=eq_history php artisan migrate --force --path=database/migrations --realpath   # schema file ignored: see note
   # B: from the dump
   DB_DATABASE=eq_dump    php artisan migrate --force                                         # loads mysql-schema.sql
   for db in eq_history eq_dump; do
     mysqldump --no-data --skip-comments --skip-dump-date $db | sed 's/ AUTO_INCREMENT=[0-9]*//' > $db.sql
     mysql -N -e "SELECT table_name,column_name,ordinal_position,column_type,is_nullable,column_default,extra,collation_name,column_comment FROM information_schema.columns WHERE table_schema='$db' ORDER BY 1,3" > $db.cols
     mysql -N -e "SELECT table_name,index_name,non_unique,seq_in_index,column_name,sub_part,index_type FROM information_schema.statistics WHERE table_schema='$db' ORDER BY 1,2,4" > $db.idx
     mysql -N -e "SELECT table_name,constraint_name,referenced_table_name,update_rule,delete_rule FROM information_schema.referential_constraints WHERE constraint_schema='$db' ORDER BY 1,2" > $db.fk
   done
   diff eq_history.sql eq_dump.sql && diff eq_history.cols eq_dump.cols && diff eq_history.idx eq_dump.idx && diff eq_history.fk eq_dump.fk
   php artisan db:seed --class=ReferenceDataSeeder --database=… && <row-count check of gateways/providers/templates against eq_history>
   ```
   Note: `migrate` loads the schema file only when the `migrations` table is empty **and** the file exists. For leg A, either run it in a checkout without `database/schema/`, or temporarily move the file away. M-2 in this audit is the same `mysqldump` diff, run once by hand (fresh vs dev): identical apart from D-14.
5. **Re-dump policy.** Regenerate `mysql-schema.sql` at each phase gate, not per PR. Migrations newer than the dump keep running after it on fresh installs. Add a test that fails when the dump is older than N migrations, or when step 4's diff is non-empty.
6. **SQLite test runs.** Laravel picks `database/schema/{connection}-schema.sql` by the connection name. Tests use the `sqlite` connection, so with no `sqlite-schema.sql` they **keep replaying all 232 migrations**, exactly as today. This is the safe default: the MySQL-only branches (FULLTEXT in `create_products_table`, the virtual column) are exercised as they are now. Optionally, `php artisan schema:dump --database=sqlite` (from a migrated SQLite file) would speed up `RefreshDatabase`. Do it only after step 1, because the test suite also relies on rows that data migrations insert (the default location, payment gateways, templates). Check with `grep -rn "where('code', 'sslcommerz')" tests` before switching.
7. **Documentation.** Treat `database/schema/mysql-schema.sql` (and, until it exists, `docs/audits/full-review-2026-12/02-database-fresh-schema.sql`) as the canonical **shape**. Trim DATABASE-DESIGN.md §3 to invariants, reasoning and a table index, which fixes D-20 without a second copy of every column.

### 4.4 What stays separate
- Data migrations stay as history and are never folded into DDL (§3.3).
- Destructive data steps (D-26) never go into a dump.
- Backfills for new expand-and-contract changes (e.g. D-11's `order_id` on the ledger) ship as their own migration, plus an artisan command for large tables (chunked, resumable), never inside the schema migration.

---

## 5. Index recommendations (each tied to a query that exists today)

| Table | Add / drop | Serves | Evidence |
|---|---|---|---|
| `financial_transactions` | **drop** `financial_transactions_occurred_on_type_index` | — (prefix of `ft_report_cover_idx`) | D-16 |
| `financial_transactions` | add `order_id` + index `(order_id, type)` (D-11, additive) | projection, receivables, breakdown per order | `OrderLedgerSources`, `Receivables` |
| `tracking_events` | **drop** `tracking_events_event_id_index` | — (prefix of the UNIQUE) | D-17 |
| `orders` | `(cancelled_at)`, `(returned_at)` | `DailySummaryRollup::row` counts | §6 EXPLAIN |
| `orders` | `(verification_status, created_at)` (low priority) | verification queue once pending orders are rare | §6 EXPLAIN |
| `customers` | `(created_at)` | `new_customers` per Dhaka day; customer analytics | §6 EXPLAIN |
| `recommendation_events` | `(occurred_at)` or `(event, occurred_at)` | `RecommendationFunnel` | D-25 |
| `shipments` | `(courier_location_id)` + FK | courier location remap / mapping screen | D-23 |
| `notification_logs` | `(created_at)` **only together with** a prune job | retention (D-18) | — |
| `stock_levels` | none: the doc's `((on_hand - reserved))` functional index is unneeded until a low-stock query filters on it; remove it from DATABASE-DESIGN §6 | — | D-20 |

Indexes checked and correct: `orders (status,created_at)`, `(customer_id,created_at)`, `(shipping_phone)`, `(placed_at,status)`, `(delivered_at)`. `order_items (order_id)`, `(variant_id,created_at)`. `stock_movements (variant_id,created_at)`, `(reference_type,reference_id)`. `inbox_messages (conversation_id,id)`, `(channel,provider_message_id) U`. `payments (order_id)`, `(status,expires_at)`. `loyalty_transactions (customer_id,id)`.

---

## 6. Measurements at volume (M-6)

**Setup (measured).** `toymartbd_audit_fresh` was seeded with `db:seed` (reference + demo, 8 min 30 s in total with the next step), then `PerformanceVolumeSeeder`. The volume seeder **crashed part-way, out of memory** (512 MB, inside Monolog while formatting an exception). The cause traced in `storage/logs/laravel.log` is Telescope (a dev dependency, auto-discovered, no `config/telescope.php`, `telescope_entries` never migrated): it tries to write `telescope_entries`, which does not exist, logs the failure on every request and command, and buffers entries in memory during long commands. That log is **1.2 GB** (D-29). Rows that landed: orders 50,136 · order_items 150,316 · financial_transactions 123,297 · order_financials 30,054 · customers 20,044 · daily_financial_summaries 363. The seeder bulk-inserts and states that the invariants do not hold afterwards, so the drift count below is an artefact, not a finding. Timings were taken with `TELESCOPE_ENABLED=false`, on MySQL 9.3, on a loaded laptop (other agents running).

| Operation | Time | Peak memory | Notes |
|---|---|---|---|
| `FinanceInvariant::drift()` (all orders) | 1.05 s | **+133 MB** | ≈ 4.4 KB per order-financials row in PHP. **Estimate:** linear, so ~4 GB at 1 M orders (D-10). |
| `OrderFinancialsProjector::computeMany(null)` | 0.67 s | +6 MB | 13 grouped queries |
| `Receivables::total(today)` | 0.20 s | +5 MB | `EXPLAIN`: **full table scan** of `financial_transactions` (119 k rows est.), plus a PK lookup per row into `orders` |
| `Receivables::summary()` | 0.29 s | +6 MB | |
| `DailySummaryRollup::row(one day)` | 0.26 s | +6 MB | It calls `Receivables::total()` (a full ledger scan) **per day** |
| `php artisan toymart:finance:rollup` over 30 days | 4.49 s wall | — | ≈ 0.15 s/day at 123 k ledger rows. **Estimate:** a yearly rebuild at 5 M ledger rows is O(days × ledger) ≈ tens of minutes. Compute the closing receivable cumulatively instead of per day. |
| `Projector::refresh([one order])` (rolled back) | 0.01 s | — | Cheap per order. D-2 is about correctness, not cost. |

**`EXPLAIN FORMAT=TREE` (measured on this data):**
- `orders` count on `cancelled_at` / `returned_at` (rollup) → **Table scan on orders** (49 k rows). The same for `customers.created_at` → table scan (20 k). This backs the §5 indexes.
- Ledger one-day group-by (rollup) → **covering index lookup on `ft_report_cover_idx`**. Good, and it shows that `occurred_on_type_index` is unused for this query (D-16).
- Receivables collectable → table scan on `financial_transactions` with a temporary table. The `(source_type, …)` unique index is not chosen, because `source_type='order'` is most of the table. Fixing D-11 (`order_id`) or adding `(type, source_type, occurred_on)` would make it index-driven.
- Verification queue (`verification_status='pending' ORDER BY created_at DESC LIMIT 25`) → reverse scan of `orders_created_at_index` with a filter. This is fine while pending orders are common, but degrades to a long scan when they are rare. `(verification_status, created_at)` is a low-priority add.
- `recommendation_events` funnel → table scan. The table is empty here, so the plan is trivially a scan. The D-25 conclusion rests on the index list, not on a measurement.

**Not measured:** write throughput and lock contention under concurrent ledger writes (D-2, D-8). The earlier `docs/audits/LOAD-AND-CONCURRENCY.md` measured checkout and counter races, not the projection.

---

## 7. Scores

| Dimension | Score | Evidence |
|---|---|---|
| **Database design** | **7.5 / 10** | Strong: money discipline is 100 % `DECIMAL(14,2)`. The ledger is append-only and idempotent, with an explicit revenue/cash split. Dhaka dating is centralised. Collation is uniform. Invoice uniqueness uses a portable virtual column. Snapshots on `orders` and `order_items` are complete. Weak: the projection and rollup layers built on the ledger are not as safe as the ledger itself (D-1, D-2, D-3). Online-gateway cash has no ledger path (D-4). There are no DB-level guards (D-21). FKs and enum casts are inconsistent (D-22, D-23). |
| **Scalability (data side)** | **6 / 10** | The hot-path indexes are right, and the earlier lock-order work shows (§2, verified correct). Against: the invariant and projection do whole-table work in PHP memory (D-10, §6). Per-order ledger reads take 13 queries (D-11). There is no retention on 12+ unbounded tables (D-18). The nightly rollup cannot see back-dated rows (D-3). These are cheap to fix now and expensive at 1 M orders. |
| **Maintainability** | **6 / 10** | Per-file migrations are disciplined (one concern each, docblocks explain why), and the ALTER chains are short. Against: applied migrations were edited three times, once with a customer-visible regression (D-13, D-14). Filenames are future-dated (D-15). Reference data is split across migrations and seeders, with migrations calling live services (D-12). About 41 tables are undocumented in the design doc (D-20). The CI test job is off (D-28). |

---

## 8. Priority order for the refactoring plan

1. **D-1** (rollup double count): small fix, finance-critical, then a rebuild.
2. **D-2** (projection lock) and **D-3** (rollup window/dirty dates).
3. **D-13 / D-14 / D-15**: restore the rebranded migrations, add the CI guard against editing applied migrations, fix the timestamp policy. **Before** any consolidation.
4. **D-12 → §4**: `ReferenceDataSeeder`, then `schema:dump` (no prune), then the equivalence CI job.
5. **D-4 / D-5 / D-6**: ledger coverage (gateway cash, courier actuals, COD with advance). Needs an owner decision on settlement booking.
6. **D-18**: retention, by table.
7. Indexes (§5), FKs (D-23), enum casts (D-22), CHECK constraints (D-21): low risk, batchable.
