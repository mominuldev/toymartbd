# Smart Junior — full codebase audit (consolidated)

**Date:** 2026-12-20 · **Branch:** `phase-10/deep-surfaces` @ `daf390ee` · **Method:** 5 independent read-only auditors, each with its own scope, then consolidated here. No application code, migration or dev-database row was changed.

Detailed evidence (file:line, quoted code, reproduction steps) lives in the per-area reports. This document merges duplicates, ranks everything, and scores the system.

| Report | Scope |
|---|---|
| [01-commerce-core.md](01-commerce-core.md) | Cart, Ordering, Payment, POS, Inventory, Risk, Loyalty, Marketing |
| [02-database.md](02-database.md) + [02-database-fresh-schema.sql](02-database-fresh-schema.sql) | 232 migrations, models, seeders; Finance, Purchasing, Invoicing; consolidation plan |
| [03-security-api.md](03-security-api.md) | app/Http, Policies, routes, config, Staff, dependency audit |
| [04-architecture-scalability.md](04-architecture-scalability.md) | Remaining 12 domains, queues, scheduler, caching, integrations, infra |
| [05-frontend-tests-tooling.md](05-frontend-tests-tooling.md) | Admin SPA, packages, storefront repo, test suite, full toolchain run |

---

## 1. Executive summary

The codebase is a well-bounded Laravel modular monolith with unusually strong discipline on the money path: overselling, lock ordering, checkout idempotency, server-side pricing, webhook verification order, write-once cost snapshots and append-only ledgers all held up under an adversarial read. Authorization is complete and machine-checked across all 594 admin routes. 6,343 PHP tests pass.

The problems are concentrated in four places:

1. **Financial reporting built on top of the ledger is wrong in ways the owner would act on.** The nightly finance rollup double-counts every expense paid after approval and every paid refund for any P&L range over 92 days (D-1, reproduced). Online-gateway money is never booked as cash while refunds of it are (D-4). The per-order profit projection can drift under concurrent jobs (D-2), and back-dated entries leave older days stale (D-3).
2. **Production runtime configuration.** Redis `retry_after` (90 s) is shorter than job timeouts, so long jobs run twice and long imports abort themselves (A-1). Nothing prunes the fast-growing tables (A-4/D-18). One Redis with `noeviction` holds both cache and queue (A-12).
3. **Scale ceilings that tests cannot see,** because every performance number so far was measured on SQLite with ~5k products: the listing query aggregates all variants and stock 10× per request (A-2), and every stock change purges the entire storefront cache (A-3). Retargeting silently stops at 20,000 rows (A-5).
4. **Safety nets that are switched off or missing.** The full Pest suite and the rule-21 role-matrix gate are commented out of CI (F-1, owner's request per the CI comment). `composer audit` reports 1 critical and 11 high advisories (S-1). ESLint has no config (F-4). The admin ships as one 6.16 MB script (F-2).

There is also one business-flow gap: **money paid online on an order that is never delivered has no refund path** (C-1).

None of these require an architectural rewrite. The architecture is sound; the fixes are configuration, targeted query/projection work, and turning safety nets back on.

## 2. Architecture assessment

**Strengths (verified):**
- `Domain/` never imports `Http/`; deptrac reports 0 violations. Actions own transactions (one stray `DB::transaction` in a one-off backfill service, A-17).
- Queued listeners run after commit; no provider HTTP call inside a transaction (rule 4 verified in the money path).
- Courier and payment providers are drivers behind interfaces (rule 5 holds). Webhook intake is idempotent.
- Rule 1 holds in both frontends: no client-side money maths; admin money is formatted from decimal strings.
- Zero `any`, zero hex colours in the admin; storefront API token stays server-side (rule 28).

**Weaknesses:**
- 89 of 198 controllers query Eloquent directly; read models and PDF renderers sit in `app/Http` (S, API design).
- Three pagination styles, three query-parsing styles, mixed response envelopes (03 §API).
- deptrac leaves 10,121 dependencies uncovered, so `Console`, `Jobs`, `Policies` may be unlayered (F-24).
- Admin: 200 cross-feature internal imports across 62 feature pairs, against the stated convention (F-10).
- Reporting is shaped by the SQLite test DB: rows streamed into PHP to group by Dhaka day; two `PlacedOrders` classes disagree on cancelled orders (A-6).
- Single VPS with media, sitemaps and backups on local disk — a horizontal-scaling blocker (A-9).

## 3. Coverage checklist

| Area | Reviewed | Not reviewed (honest gaps) |
|---|---|---|
| Commerce core (01) | Checkout, cart, orders, cancel/return/refund, payments + webhooks, POS sale/due/discount, stock reserve/commit/release, risk hold, loyalty, coupons/promotions entry points | Gateway driver bodies, `PromotionEngine`, `CouponEvaluator`, risk scorer, BD Courier client, `TransferStock`, POS tender planning and held sales, cart merge/prune, test bodies |
| Database (02) | All 232 migrations, all models, seeders, factories; Finance, Purchasing, Invoicing; fresh install on MySQL 9.3; volume probe at ~50k orders | MySQL **8.4** specifically (local server is 9.3); volume beyond ~50k orders (seed OOM'd via Telescope) |
| Security/API (03) | All 594 admin routes (script + 23 by hand), Requests, Middleware, Policies, Providers, routes, config, Staff, `composer audit`, `npm audit` | Most of the ~290 API Resources, `FormRequestProductRowWriter`, `SettingsReplyShopFacts`; CVE exploitability not exercised |
| Architecture (04) | 12 domains, Support, Console + 34 schedules, Providers, queue/horizon/cache config, ops/provision, 25 largest files | Inbox driver internals, `SearchConsoleClient`, `LaunchChecks` internals, most Reporting query bodies, storefront ISR (inferred from API side) |
| Frontend/tests (05) | Admin SPA (687 files, grep + largest files), packages, storefront (lighter pass), test suite structure, full toolchain | Playwright e2e (admin + storefront), storefront build, MySQL Pest group, load harness |

Nothing listed under "not reviewed" is marked complete. These are the follow-up pass in the plan (Batch 9).

## 4. Measured toolchain results (2026-12-20)

| Check | Result |
|---|---|
| `php artisan test --parallel` | 6,343 passed · 1 failed (`SentryWiringTest:39`, local Vite dev server changes the CSP — environment, F-6) · 16 skipped (MySQL group) · 14 min |
| Pint · PHPStan L6 · deptrac | pass · pass · 0 violations (10,121 uncovered) |
| Admin typecheck · i18n lint | clean |
| Admin Vitest | 1,013/1,013 idle; 28 timeouts under CPU contention (flaky, F-5) |
| Admin build | passes; single 6.16 MB / 1.44 MB gzip chunk |
| `npm run lint` | **fails** — no ESLint config (F-4) |
| Storefront typecheck · unit | clean · 938/938 (working tree had 10 uncommitted files) |
| `sync:storefront --check` | **fails** — storefront `schema.ts` 658 lines stale (F-7) |
| `composer audit` / `npm audit --omit=dev` | 79 advisories (1 critical, 11 high) / 0 |
| Fresh install (232 migrations, MySQL 9.3) | clean, 170 tables; matches dev DB except one column comment (an applied migration was edited) |
| Not run | Playwright e2e, storefront build, MySQL Pest group, load harness |

Node v26.5.0 started fine; the CLAUDE.md "Local toolchain" warning is stale.

## 5. Findings (deduplicated, ranked)

IDs refer to the detailed reports. **Approval** = the fix changes business logic, an API contract, or a prior owner decision.

### CRITICAL

| ID | Finding | Where | Impact | Fix | Approval |
|---|---|---|---|---|---|
| D-1 | Nightly finance rollup's per-type columns include cash-only payment entries → P&L for ranges > 92 days double-counts expenses paid after approval and paid refunds. **Reproduced** (10,000 rent shows as 20,000). | `Finance/Services/DailySummaryRollup.php:61-75`, `Finance/Reports/SummaryTotals.php:21-66` | The owner sees inflated costs on long-range P&L and makes decisions on them | Filter the per-type columns by recognition flag, rebuild all rollup days, regression test | No (bug fix) |
| A-1 | Redis `retry_after` 90 s < Horizon/job timeouts (120–1800 s): jobs running > 90 s are handed to a second worker; product import aborts itself via `failed()`; search sync and renditions run twice | `config/queue.php:73`, `config/horizon.php:41-45`, `Catalog/Import/Jobs/ProcessProductImport.php` | Broken imports, duplicate side effects | `retry_after` above the longest timeout per connection (separate long-job connection), test that asserts the relation | No |

### HIGH

| ID | Finding | Where | Approval |
|---|---|---|---|
| C-1 | Online-paid order never delivered (staff cancel, prepaid RTO, late payment) has no refund path; `OrderCancelled::$paidTotal` is read by nothing; ledger shows cash in, no refund | `Ordering`, `Payment`, `Returns/InspectReturn` | **Yes** — new flow |
| D-2 | `order_financials` recomputed with non-locking read + upsert; two delivery jobs can overwrite each other → drift from ledger | `Finance/Services/EloquentLedger.php:47-52`, `OrderFinancialsProjector.php:52-58,160-179` | No |
| D-3 | Rollup rebuilds only yesterday + today; back-dated ledger rows (expenses, remittances, gateway fees) leave older days stale silently | `routes/console.php:55-59`, `RollupDailyFinanceCommand.php` | No |
| D-4 | Online-gateway captures (bKash, SSLCommerz, PayStation) never booked as cash; refund payouts are → cash understated | `Finance/Actions/RecordGatewayFees.php`, `Payment/Actions/*` | **Yes** — how gateway settlement is booked |
| A-2 | Listing query aggregates all active variants and stock rows, ×10 per request (page, count, 8 facets). Timings so far are SQLite @ 5k products; seconds per request estimated at 100k | `Catalog/Services/ProductListing.php:55-217`, `Inventory/Services/StockAvailability.php:103-109` | No (same results) |
| A-3 | Every stock change sends the global `products` tag → each order purges the whole storefront cache, one call per change, no batching | `Content/Listeners/RevalidateStockPages.php:20-28` | No |
| A-4 / D-18 | No retention for `tracking_events`, `recommendation_events`, `notification_logs`, AI requests, `webhook_receipts` (full PII payloads) and 7+ more; framework prune commands not scheduled | `routes/console.php` | **Yes** — retention periods |
| A-5 | Retargeting audiences capped at first 20,000 rows by id and filtered in PHP; birthday campaigns never reach later customers | `Notification/Retargeting/RetargetingAudienceQuery.php`, `SendBirthdayMessages` | No |
| A-6 | Reports stream rows into PHP to bucket by Dhaka day (SQLite parity); two `PlacedOrders` with different cancelled rules; daily rollups unused | `Reporting/Queries/*` | No (unify on one rule — confirm which) |
| S-1 | `composer audit`: 1 critical, 11 high (http-foundation FileBag path, Laravel numeric-validation DoS, forwarded-header spoofing, psr-http-message-bridge) | `composer.lock` | No |
| F-1 | Full Pest suite and the rule-21 role-matrix gate commented out of CI since 2026-12-05 ("at the owner's request"); 6,343 tests gate nothing | `.github/workflows/ci.yml:109-144` | **Yes** — owner decision |
| F-2 | Admin is one 6.16 MB script: 115 page imports, 0 lazy; both language catalogs (1.9 MB source) eager (F-3) | `resources/js/admin/app/routes.tsx`, `i18n/I18nProvider.tsx` | No (no visual change) |

### MEDIUM

| ID | Finding | Approval |
|---|---|---|
| C-2 | Return of a branch POS sale restocks the default warehouse (no location passed/stored) | No |
| C-3 | POS due uncollectable after partial return; `due_total` formula makes refunded orders look owed | **Yes** (rule 33c, DB-DESIGN §7.4) |
| C-4 / S-5 | PayStation IPN unsigned and webhook group unthrottled → unlimited receipts + queued re-queries per invented `trx_id` | No |
| S-2 | Tracking accepts last 4 phone digits, 20 tries / 10 min per order number; sequential numbers → ~1.7 days per order (calculated); per-number limit lets anyone lock out real customers | **Yes** (rule 22 detail) |
| S-3 | Search Console returns invented "demo" figures when disconnected or on any error; leaks raw Google errors | No |
| S-4 | Every per-IP shopper limiter depends on `TRUSTED_PROXIES` covering Vercel egress (not static) → shared bucket or spoofable IP | **Yes** (needs signed shopper-IP header from storefront) |
| D-5…D-9 | Settlement charge key collision; COD receivables by string compare on first payment method; expense void re-derives from current category; ledger retry re-filter blind under REPEATABLE READ; GRN landed-cost idempotency via `LIKE` on editable description | No |
| D-10 / D-11 | `toymart:finance:verify` holds ~4.4 KB/order in memory (~4 GB at 1M, linear estimate); `financial_transactions` has no `order_id`, so every per-order read is 13 queries | No |
| D-12 | 13 migrations insert required reference data (gateways, couriers, templates, default location, media folders) — blocks schema consolidation until a seeder owns it | No |
| D-13 | Rebrand commit `86056049` search-replaced text inside two **applied** migrations; unmigrated environments get "Smart Junior BD" and stale birthday copy | No (fix forward with a new migration) |
| D-15 | 27 migration filenames dated up to `2026_12_30` but committed by 2026-12-20; a migration created today sorts before them → different order on fresh install | No |
| D-16 | Redundant `financial_transactions_occurred_on_type_index` (prefix of covering index) | No |
| A-7…A-13 | Redirect map ~3 queries per renamed product, rebuilt every 5 min; scheduler runs everything sequentially (nightly batch delays per-minute messaging); local-disk media/sitemaps/backups; AI calls in-request 120 s × 3 vs FPM 120 s; Redis `noeviction` shared by cache + queue; long imports share a queue with user-visible jobs | A-12/A-9 infra — owner |
| F-4…F-12, F-15 | No ESLint config (43 hook-dep disables guard nothing); tight Vitest timeouts; Sentry test depends on dev server; storefront contract copy stale and unchecked; 22 debounce hooks, 13 toggles, `Switch` exported from a page; 200 cross-feature imports; 2 form patterns + 4 error mappers; string query keys invalidated across features; no `Http::preventStrayRequests()` | No |

### LOW (summary — full rows in reports)

C-5 coupon reversal no retry · C-6/A-20 dead `VerifyPayment`, `ReserveStock`, `LoyaltyInvariant`, `LogTrackingDestination` · C-7 lock order relies on optimizer index choice (suspected) · C-8 order-number counter serialises checkout (theoretical) · C-9 two cross-domain direct writes (rule 2) · S-6 `Gate::before` super-admin bypasses "never" policies · S-7 admin login timing enumerates emails · S-8 storefront idempotency scope is the shared server token · S-9 `getMessage()` in logs can carry PII bindings · S-10 ~26 hand-built JSON errors outside RFC 9457 · S-11/A-14 unused `laravel-medialibrary` (has advisory), `laravel-dompdf`, `laravel-phone`; unused `zustand`, `@tanstack/react-table` (F-19) · S-12 registration enumerates phones · S-13 no production Horizon gate · S-14 storefront token never expires; `storefront:read` ability covers writes · D-14 applied migration comment edits · D-17 redundant `tracking_events` index · D-19 two domains share `webhook_receipts` · D-20 32 tables missing from DATABASE-DESIGN.md · D-21 zero CHECK constraints · D-22 55 status columns without enum casts · D-23 ~14 missing FKs · D-24/D-25 missing indexes for counted columns · D-26 schema migration that deletes rows · D-29 Telescope enabled but never installed → 1.2 GB `laravel.log` · A-15 four copy-paste courier HTTP clients · A-16 courier-only, non-atomic circuit breaker · A-17 `DB::transaction` in a service · A-18 leading-wildcard inbox search · A-19 uncached settings, 36 hand-rolled `*Settings` classes · F-13/F-14 oversized pages (OrdersPage 1,170 lines, ProductFormPage 1,131) · F-16 no coverage measurement · F-17 invariants asserted only by load harness + 12 files · F-18 rule-26 regex misses `border-[1.5px]` ×8 · F-20 deploy SSH `StrictHostKeyChecking=no` · F-21 `force-dynamic` storefront listings · F-22 storefront package description contradicts rule 35.

## 6. Database consolidation plan (summary of 02 §4)

**Goal restated:** each table's complete current definition readable in one place, fresh installs built from it, applied history preserved.

**Recommendation — Laravel schema dump without `--prune`:**
`php artisan schema:dump` writes `database/schema/mysql-schema.sql`, which is exactly "ALTERs folded into CREATE TABLE" generated by the engine itself, in dependency order, with every column, index, FK, default and collation. `migrate` on an empty MySQL database loads it, then runs only migrations newer than the dump. Existing databases are untouched and keep replaying history. No migration is deleted or rewritten.

**Rejected:** hand-folding ALTERs into the original `create_*` migrations, or squashing — both rewrite or delete applied migrations, which the mandatory rules forbid, and a hand-written canonical file would drift.

**Order of work (each a gate for the next):**
1. Fix D-15 (future-dated filenames) and D-13/D-14 forward, and add a CI guard against editing applied migrations.
2. Move the 13 data-bearing migrations' rows into an idempotent `ReferenceDataSeeder` (the dump marks those migrations as run without running them).
3. Generate the dump on **MySQL 8.4** (production/CI engine; local is 9.3 — use the CI service or Docker 8.4).
4. CI equivalence job: build DB A from full history, DB B from dump + seeder; diff `mysqldump --no-data` and `information_schema` columns/indexes/FKs/check constraints. Must be empty.
5. Fold in schema fixes as **new** migrations, then re-dump: drop D-16/D-17 redundant indexes, add D-24/D-25 indexes, add missing FKs (D-23) after orphan checks, optional CHECK constraints (D-21).
6. Update DATABASE-DESIGN.md with the 32 missing tables and link the dump as the canonical schema.

SQLite test runs are unaffected (the dump is per connection; tests keep replaying migrations). The engine has no triggers, views or stored functions to preserve (verified in the fresh-schema dump).

## 7. Proposed reusable components and services

**Backend:** `ListQuery` base (pagination + filter/sort allowlist, one envelope) · `throttle:webhooks` limiter · webhook signature middleware per provider · `ShopperContext` (signed forwarded IP + principal; fixes S-4, S-8) · one courier `HttpClient` base with timeouts/retries/circuit breaker (A-15/A-16), reused by AI and messaging · cached typed `Settings` repository replacing 36 hand-rolled classes (A-19) · one `PlacedOrders` query and SQL-side Dhaka bucketing via `CONVERT_TZ` with a SQLite shim (A-6) · `ReferenceDataSeeder` · a `Prunable` retention policy per growth table · Pest invariant assertions run after every feature test that touches stock or ledger · arch tests (controllers return Resource/Problem; no `getMessage()` in log context; no `response()->json` ≥ 400).

**Admin SPA:** one `useDebouncedValue` hook, one `Switch` in `components/`, shared `auth` session/permission module promoted out of `features/auth` (127 of the 200 cross-feature imports), one form pattern (`useForm` + generated Zod) with one issue→field mapper, a query-key factory per resource with typed invalidation, route-level `lazy()` and per-locale catalog loading. No visual change.

## 8. Folder structure

No restructure is justified. Two targeted moves: read models and PDF renderers from `app/Http` into their domains, and shared admin session/permissions from `features/auth` into `lib/`. Everything else stays.

## 9. Scores (out of 10)

| Category | Score | Evidence |
|---|---|---|
| Architecture | **7** | Clean boundaries, Actions, drivers, after-commit listeners; deducted for controller-level queries, SQLite-shaped reporting, single-node assumptions |
| Code quality | **7.5** | Pint/PHPStan L6/typecheck clean, zero `any`, small controllers; deducted for no ESLint, oversized admin pages, dead code |
| Scalability | **4.5** | A-1, A-2, A-3, A-5, no retention, local disk, one Redis; all perf evidence is SQLite @ 5k |
| Reusability | **5.5** | Strong driver abstractions; 22 debounce hooks, 13 toggles, 4 courier clients, 36 settings classes, 3 pagination styles |
| Maintainability | **6.5** | Good docs and docblocks; edited applied migrations, future-dated filenames, 32 undocumented tables, 200 cross-feature imports |
| Performance | **5** | Backend 6 (listing, reports), admin 3 (6.16 MB bundle), storefront 7 |
| Security | **6.5** | Application code 8 (complete RBAC, webhook order, CSP, SSRF guards); dependencies 4 (1 critical, 11 high) |
| Database design | **7** | DECIMAL money, append-only ledgers, good covering indexes; rollup correctness bugs, missing FKs/CHECKs, reference data in migrations |
| Testing | **6** | 6,343 tests, concurrency harness, N+1 guard; suite not in CI, no coverage figure, no stray-HTTP guard, flaky Vitest timeouts |
| Production readiness | **5** | queue retry bug, no retention, dependency advisories, CI gates off, unsigned PayStation IPN, `StrictHostKeyChecking=no` |

## 10. Owner decisions needed before the affected batches

1. **C-1** — how a paid-but-undelivered order is refunded (manual refund action on cancel/RTO? automatic gateway refund?). **Decided 2026-12-21 (option A):** a `requested` full refund opens automatically on cancel, return to origin and payment-after-close; staff approve and pay it through the existing flow; no automatic gateway refund. Done in Batch 9.
2. **C-3** — POS due after a partial return, and the `due_total` formula. **Decided 2026-12-21 (option A):** returned goods reduce what is owed first — due = max(0, grand_total − returned goods value − paid + refunded); a refund only for what was paid beyond that; partly returned POS sales stay collectable. Done in Batch 9.
3. **D-4** — book online-gateway captures as cash on capture, or on settlement?
4. **A-4/D-18** — retention periods per table (suggested: tracking 90 d, recommendation events 180 d, notification logs 365 d, webhook payloads 30 d then strip PII).
5. **F-1** — re-enable the Pest suite in CI (sharded, ~14 min locally), or at minimum the role-matrix and invariant tests.
6. **S-2** — strengthen tracking (more phone digits or OTP; per-IP rather than per-number lockout). **Decided 2026-12-21:** order number + last 4 phone digits + a 6-character order tracking code (no 0/O/1/I) carried on the order messages and the invoice; a daily per-order cap on failed look-ups with an alert; the lockout keyed per shopper IP + order number. Done in Batch 7 (API side; the storefront change is listed in PROGRESS.md).
7. **S-4** — storefront sends an HMAC-signed shopper IP (needs a change in the storefront repo). **Decided 2026-12-21:** `X-Shopper-IP` + timestamp + HMAC-SHA256 with a shared secret, trusted only on the storefront server token; every shopper limiter and the idempotency principal go through `ShopperContext` (also S-8). Done in Batch 7 (API side; contract in docs/api/shopper-ip.md).
8. **A-6** — which cancelled-order rule is correct for "placed orders".
9. **A-9 / A-12** — object storage for media/backups, and a second Redis (or DB) for cache vs queue.
