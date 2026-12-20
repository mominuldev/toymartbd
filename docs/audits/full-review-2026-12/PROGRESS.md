# Full codebase review — progress

Started 2026-12-20 on branch `phase-10/deep-surfaces` (clean, HEAD `daf390ee`).
Rule for this review: **no application code changes until the owner approves the audit report and plan.**

## Scale (measured)

| Area | Count |
|---|---|
| PHP files under `app/` | 2,695 (Http 839, Domain ~1,700 across 24 domains) |
| Migrations | 232 |
| PHP test files | 441 (tests run on in-memory SQLite) |
| Admin SPA TS/TSX files | 687 |
| Storefront | separate repo `../toymartbd-storefront` |

## Phase 1 — audit (5 parallel auditors, read-only)

| # | Scope | Report | Status |
|---|---|---|---|
| 1 | Commerce core: Cart, Ordering, Payment, Pos, Inventory, Risk, Loyalty, Marketing | `01-commerce-core.md` | done — 1 HIGH, 3 MEDIUM, 6 LOW; §1 lists unreviewed files |
| 2 | Database: 232 migrations, models, seeders; Finance, Purchasing, Invoicing; consolidation plan | `02-database.md` | done — 1 CRITICAL (D-1 rollup double count, reproduced), 3 HIGH; consolidation plan; MySQL 8.4 not verified (local 9.3) |
| 3 | Security & API: app/Http, Policies, routes, config, Staff, dependency audit | `03-security-api.md` | done — 1 HIGH (dependency advisories), 4 MEDIUM, 9 LOW; storefront repo and most Resources not inspected |
| 4 | Architecture, scalability, backend perf: Catalog, Content, Fulfilment, Inbox, Notification, Ai, Seo, Search, Tracking, Monitoring, Customer, Reporting, Support, Console, infra | `04-architecture-scalability.md` | done — 1 CRITICAL (queue retry_after), 5 HIGH, 6 MEDIUM, LOWs; Inbox drivers, SearchConsoleClient, LaunchChecks, most Reporting query bodies not inspected |
| 5 | Admin SPA, packages, storefront, test suite; runs the full toolchain | `05-frontend-tests-tooling.md` | done — PHP 6343 pass / 1 env fail / 16 skip; Vitest 1013/1013 idle; 2 HIGH (Pest off in CI, 6.16 MB admin bundle); e2e, storefront build, MySQL group not run |

Consolidated report: `AUDIT.md` (done). Plan: `REFACTORING_PLAN.md` (done). **Awaiting owner approval — no code changed.**

## Decisions

- Findings files live in `docs/audits/full-review-2026-12/`, not the repo root.
- Only auditor 5 runs the full test suite, to avoid conflicting runs.
- Auditor 2 may create a throwaway MySQL database `toymartbd_audit_fresh` to verify a fresh install; it never writes to `toymartbd`.

## Phase 10 — implementation

Owner approved Batches 1 and 2 on 2026-12-20. Other batches wait for approval and the decisions in AUDIT.md §10.

### Batch 1 — production safety (branch `phase-10/review-b1-production-safety`) — done

| Item | Change | Verified by |
|---|---|---|
| A-1 | `redis` retry_after 90 → 330 s; new `redis-long` connection (1860 s) over the same keys, used only by the `reports` supervisor; `SyncCourierLocations` (900 s) moved `courier` → `reports` | `tests/Unit/Config/QueueRetryAfterTest.php` (fails with the old 90 s values — checked), `HorizonQueuesTest` |
| S-1 | `composer update` of the 17 advised packages within current majors (Laravel 13.40 → 13.48, Symfony 8.1 → 8.2, Guzzle 8.3 → 8.8 …); CI runs `composer audit --locked` and `npm audit --omit=dev --audit-level=high` | `composer audit`: 79 advisories → **0**; npm 0 |
| S-11/A-14 | Removed unused `barryvdh/laravel-dompdf`, `propaganistas/laravel-phone`, `spatie/laravel-medialibrary` (grep: no reference in app, config, routes, database, tests, views) | Full suite |
| D-29 | Removed `laravel/telescope` (dev): never configured or migrated, it logged `telescope_entries` errors (82 in the last 2 MB of `laravel.log`) | Full suite. The 1.2 GB log itself was left for the owner |
| C-4/S-5 | `throttle:webhooks` (600/min per IP per route) on the webhook group; PayStation IPN admitted once per payment per 60 s | `RateLimitInventoryTest` (route inventory + limit behaviour), `PaystationFlowTest` (5 forged trx_ids → 1 receipt, 1 job; admitted again after the window) |
| F-15 | `Http::preventStrayRequests()` in `TestCase` | Full suite — no test was calling out |
| F-6 | Tests point Vite at a hot file that never exists (also after `withoutVite()`) | `SentryWiringTest` passes with `public/hot` present |
| F-20 | Not done — needs the owner to add a `HOSTINGER_KNOWN_HOSTS` secret | — |

Results: `php artisan test --parallel` 6,351 passed · 2 failed (old tests encoding "webhooks never throttled" and "every supervisor on `redis`" — updated, now pass) · 16 skipped (MySQL group). Pint, PHPStan L6, deptrac clean. No API response shape or UI changed. Docs: SYSTEM-ARCHITECTURE §6 rate limits and §7 queues.

### Batch 2 — finance correctness (branch `phase-10/review-b2-finance`, stacked on Batch 1) — done, with three items held for owner decisions

| Item | Change | Verified by |
|---|---|---|
| D-1 | Rollup P&L-type columns count recognised entries only; non-P&L (cash) types keep every entry | `ProfitAndLossReportTest` D-1 case — **failed on the old code** (long-range P&L ≠ ledger), passes now |
| D-3 | Nightly rollup also rebuilds every earlier day that received a ledger entry since the last run (PK walk, reads only new rows); first run covers the whole ledger; new `--all` | `DailyRollupCommandTest` (5 tests; 4 fail on the old command) |
| D-2 | `order_financials` refreshed after commit by the new `RefreshOrderFinancials` Action, which locks the order rows (ascending id) before the projector's first snapshot read | `OrderLedgerTest`: deferred-until-commit test **fails on the old code**; rollback leaves the projection untouched. The two-worker race itself is not reproduced (needs the MySQL fork harness — Batch 3) |
| D-8 | Ledger retry after a unique violation re-reads with a locking read | By construction; covered only indirectly (needs a MySQL race test — Batch 3) |
| D-7 | Expense void mirrors the approval entry's type, amount and recognition | `ExpenseTest` D-7 case — **failed on the old code** |
| D-9 | `expenses.purchase_receipt_id` (nullable, UNIQUE, FK) + separate backfill migration; listener keyed on it, unique-violation safe | `ThirdPartyLandedCostsTest` (replay after description edit; backfill links the oldest per receipt). Migrations up/down/up on MySQL 9.3 (`toymartbd_audit_fresh`): backfill linked 2 expenses |
| D-10 | `toymart:finance:verify` checks 5,000 orders per pass; orphan ledger entries still reported | `OrderLedgerTest` (chunk size 1 = whole-table answer). **Measured** on the 50,136-order audit DB: peak RSS 199 MB → 95 MB (flat as orders grow), 1.4 s → 2.9 s; same 9,044 drifts reported (the volume seed wrote ledger rows directly) |
| D-4, D-5, D-6 | **Not done — owner decision** (AUDIT §10 item 3): when online-gateway money and courier-netted charges count as cash, and receivables for advance-paid COD orders | — |
| D-11 | Deferred to Batch 4 (additive `order_id` on `financial_transactions`) | — |

Results: `php artisan test --parallel` **6,365 passed, 0 failed**, 16 skipped (MySQL group). Pint, PHPStan L6, deptrac clean. No API response shape or UI changed. Docs: DATABASE-DESIGN §3.7 as-built note.

**Deploy step (owner/ops):** after deploying Batch 2, run `php artisan toymart:finance:rollup --all` once. Rollup rows already written under the old rule still double-count paid-later expenses and paid refunds until rebuilt.

### Batch 3 — CI and test safety nets (branch `phase-10/review-b3-ci-safety-nets`, stacked on Batch 2) — done

Owner decision 5 (2026-12-20): re-enable the full Pest suite in CI, sharded.

| Item | Change | Verified by |
|---|---|---|
| F-1 | `php-tests` back on as 4 shards; the rule-21 role-matrix gate restored in the `php` job. The gate job's name is back to **"PHP — Pint, PHPStan, deptrac, Pest"** — the name branch protection on `main` requires, which no job had been reporting since the rename | Local run with `ROLE_MATRIX_COVERAGE_FILE`: "581 registered admin routes, every one reached by a RoleMatrix test"; `actionlint` clean |
| F-17 | `tests/Support/CorrectnessInvariants.php` (used by `TestCase`): after every passing test, before the rollback, stock movements = stock levels (§7.1) and `FinanceInvariant::drift()` empty (§7.2). One EXISTS query when the tables are empty. Per-test opt-outs `withoutStockInvariant()` / `withoutFinanceInvariant()` with a reason: fixtures that write `stock_levels` or ledger rows directly (10 sites) and tests that build drift on purpose (8 tests) | First run: 58 failures, all fixture shortcuts or deliberate drift — **no app-code drift found**. Overhead within noise (38 tests 8.0–8.2 s with and without) |
| D-2, D-8 (from Batch 2) | `tests/Feature/Finance/OrderLedgerRaceTest.php` (`mysql` group, `ForkRace` harness): two workers recording different entries on one order; two workers recording the same entry | Pass 3× on MySQL 9.3; **both fail on `03342aab`** (pre-Batch-2): projection overwritten (packaging 0.00 vs ledger 30.00), and `1062 Duplicate entry` on the retry |
| F-4 | `eslint.config.js`: `react-hooks/rules-of-hooks` + `exhaustive-deps` as errors, unused disables are errors; Babel parser (typescript-eslint supports TS < 6.1 only; repo is on TS 7). New devDeps: `eslint-plugin-react-hooks`, `@babel/core`, `@babel/eslint-parser`. `npm run lint` in CI. Of the 43 disables: 2 were unused (removed); 2 hid real issues and were fixed (inbox shortcut listener kept the first `t`, so toasts stayed in the old language after a switch; mark-read now uses the stable `mutate`); 9 new findings fixed without behaviour change (memoised empty arrays, stable `post`, extracted dep keys, `formatDhakaTime` hoisted); the remaining 43 each carry a `-- reason` | `npx eslint resources/js` clean; typecheck clean |
| F-5 | `resources/js/admin/test/setup.ts` (`asyncUtilTimeout` 3 s), `testTimeout` 15 s, `maxWorkers` 2 on CI | Vitest 1,013/1,013 idle (a run under heavy parallel PHP load failed 47 by timeout, before the forks finished) |
| F-18 | Regex `\[\d+(?:\.\d+)?px\]`; the 8 `border-[1.5px]` use the existing `--tm-border-width-control` token (1.5px — no visual change) | `conventions.test.ts` |
| F-7 | `storefront-contract` job: checks out the storefront repo and runs `sync:storefront --check`; `continue-on-error`, not in `deploy`'s needs. **Skipped with a notice until the owner adds a `STOREFRONT_READ_TOKEN` secret** (the storefront repo is private) | `actionlint`; not run in CI yet |
| F-16 | `.github/workflows/coverage.yml`: weekly pcov run, Clover artefact, critical-directory table (`scripts/ci/coverage-summary.php`) in the step summary. Reports only — floors once a baseline exists (owner) | Script checked on a sample Clover file; the job itself not run yet |

Results: `php artisan test --parallel` **6,365 passed, 0 failed**, 18 skipped (MySQL group); role matrix verified; Pint, PHPStan L6, deptrac, ESLint, tsc clean; Vitest 1,013/1,013. No API response shape or UI changed. Docs: CLAUDE.md (toolchain note, `npm run lint`), DEPLOYMENT.md §CI.

**Owner/ops:** add `STOREFRONT_READ_TOKEN` (fine-grained, contents read-only on the storefront repo) to enable F-7; drop the scratch databases `toymartbd_b3_race` and `toymartbd_b3_race_old` (auto mode blocks `DROP`).

### Batch 4 — database consolidation (branch `phase-10/review-b4-db-consolidation`, from `main` at `23753174`) — done

Owner approved Batch 4 on 2026-12-20. Second pass the same day: the owner will build the live database fresh with `migrate:fresh`, so there is no production data to protect. D-23 and D-11 are done properly, still as new migrations only, and the barcode race is fixed. Verified on a throwaway **MySQL 8.4.13** container (the dump needs the 8.4 client: `mysqldump` 9.3 fails against an 8.4 server).

| Item | Change | Verified by |
|---|---|---|
| D-13 | New migration `2026_12_30_300000` repairs what the edited applied migrations left behind: "Smart Junior BD" → "Smart Junior" in every template field; an untouched batch-1 birthday row moves to the catalog copy. Old files untouched. Versions kept, rows re-measured | `RebrandedTemplateFixMigrationTest` (3) |
| D-13/D-14/D-15 | `scripts/ci/check-migrations.sh` in `php-static`: fails when a migration existing on the base commit is modified, renamed or deleted, or a new one sorts before the newest there. Policy in DATABASE-DESIGN §13 | Scratch clone: an edited migration and an early-named one fail, a late-named one passes; clean on this branch |
| D-12 | `ReferenceDataSeeder` = `PaymentGatewaysSeeder` (new), `DeliverySeeder`, `StockLocationsSeeder` (new), `MediaFoldersSeeder`, `NotificationTemplatesSeeder` (new, `SyncDefaultTemplates`). Inserts only what is missing. Called first by `DatabaseSeeder`, **on every deploy** (ci.yml), and by the load harness. Old data migrations untouched | `ReferenceDataSeederTest` (3): same rows as the migrations (couriers: plus pathao/steadfast, as `DeliverySeeder` always added), idempotent, owner edits kept, never a second default location |
| Dump | `database/schema/mysql-schema.sql` (`schema:dump`, no `--prune`), re-dumped after the second pass: 170 tables, 256 `migrations` rows, no other data | `SchemaDumpTest` (3): rows = files up to the newest dumped, in order; ≤ 30 migrations behind; no data rows |
| Equivalence | `scripts/ci/schema-equivalence.sh` + `php-schema` CI job (required by the `php` gate): history-built vs dump-built DB, both + `ReferenceDataSeeder`; DDL, columns, indexes, FKs, checks, migrations, reference rows | Run on 8.4 after the second pass (256 migrations): all 7 parts identical. **Negative test** (first pass): one index removed from the dump → `ddl` and `indexes` differ, exit 1 |
| Tests | `RefreshDatabaseFromHistory` (Pest.php) passes a non-existent `--schema-path`, so the MySQL group still replays full history (with the dump it lost the default stock location: `StockLedgerTest` failed — fixed). SQLite and `ForkRace` were never affected | MySQL group on 8.4: `StockLedgerTest`, `DatabaseFoundationTest` pass |
| Deploy | Host without a `mysql` client builds an empty database from history (`--schema-path` fallback) | `actionlint`; not run on the host |
| D-16, D-17 | Dropped `financial_transactions (occurred_on, type)` and `tracking_events (event_id)` — prefixes of a covering/unique index | Equivalence run; full suite |
| D-24 | `orders (cancelled_at)`, `(returned_at)`, `(verification_status, created_at)`; `customers (created_at)` — online InnoDB index adds | Queries: `DailySummaryRollup:175-177`, `OrderController:145`, `RiskQueueController:131`, `WorkQueues:84` |
| D-25 | `recommendation_events (occurred_at, event, placement)`; the funnel's first event is an ordered read, not `MIN()` | `SalesAnalyticsTest` (19) |
| D-23 | **23 foreign keys on 14 tables**, one migration per table (`2026_12_30_400000`–`413000`). `ON DELETE` follows the parent: `RESTRICT` for rows never deleted (orders, order events, shipments, courier locations, coupons); `SET NULL` where the child outlives the parent (pruned carts, deleted addresses, notification logs, customers/users on nullable columns); `CASCADE` for notification preferences. Deliberately none on polymorphic pairs, provider string ids, `orders.cart_id`, the order's geography snapshot, `recommendation_events`, framework tables, and two columns whose parent tables do not exist yet. `toymart:db:orphans` now covers all 23 columns, so an existing database can be checked first. The audit's `shipments (courier_location_id)` index was not added: no query filters on it | `ReportOrphansCommandTest` (2); equivalence `fks` part; full suite. The FKs exposed **25 test fixtures that used made-up ids** (customer 501, orders 7/77/123, `last_message_id` 0) — fixed to create the real rows; none was an app bug |
| D-20 | DATABASE-DESIGN: header links the dump; §6 indexes as built (unbuilt `stock_levels` functional index removed); §8 `ReferenceDataSeeder`; new §13 (dump, migration policy, 34 undocumented tables + framework tables) | — |
| D-11 | `financial_transactions.order_id` (nullable FK `RESTRICT`, index `(order_id, type)`, migration `500000`). `EloquentLedger` resolves the order once through `OrderLedgerSources::orderIdBySource` and stores it at insert. The projector, receivables, the profit breakdown and the P&L order/period split are now one indexed query each instead of one join per source type. `toymart:finance:verify` also checks that every stored `order_id` equals the order its source resolves to. Backfill migration `500100` is the one sanctioned write to existing ledger rows: it sets only a NULL `order_id`, from a frozen copy of the source map, and touches no amount, type, date or flag (documented in DATABASE-DESIGN §3.7) | `LedgerOrderIdTest` (5): stored for every source of a delivered order; NULL for a non-order source; one query per projection; a misattributed entry is reported as drift; the backfill rebuilds exactly what the writer stored and is idempotent. Finance folder 193 passed |
| D-21 | Not done (optional in the plan): CHECK constraints | — |

Results (after the second pass): `php artisan test --parallel` **6,385 passed, 0 failed**, 18 skipped. The MySQL group (`pest --group=mysql`) on 8.4.13 has **17 passed**, the barcode race included. It took 35 min locally, since every fork race rebuilds a database from the full 256-migration history; `php-mysql` has no job timeout. Pint, PHPStan L6, deptrac (0 violations), `check-migrations.sh main` and the 8.4 schema-equivalence run are all clean. The first pass's one failure was a parallel race between two arch tests (a temporary probe file); it did not recur.

**Found, not caused by this batch — fixed:** `BarcodeGenerationTest` "never hands out the same code to two concurrent generators" (`mysql` group) failed on `main` too, on MySQL 8.4.13: 7 of 8 forked generators ended in `CatalogConflict`. **Root cause:** after commit, `ProductChanged` → `QueueSitemapRebuild` → `GenerateSitemaps` → `Setting::put('seo.sitemap_manifest')`, a find-then-insert that raced on the `settings` primary key. `GenerateVariantBarcodes` then reported *every* unique violation as "barcode taken". **Fix:** `Setting::put` retries a raced insert as an update; `GenerateVariantBarcodes` maps only a violation of `product_variants_barcode_unique` to `CatalogConflict` and rethrows anything else. Tests: `SettingsTest` +2, `BarcodeGenerationTest` +2 (all three failed with the old code); the race test passes on 8.4.

**Owner/ops:**
- The live database is to be rebuilt with `migrate:fresh` (owner, 2026-12-20). On any database that is migrated in place instead, run `php artisan toymart:db:orphans` first: an orphan makes an FK migration fail.
- Check that the Hostinger host has a `mysql` client (`mysql --version`); without one, a fresh install replays history, which is slower but gives the same schema.
- Re-dump at each phase gate (DATABASE-DESIGN §13).

### Batch 5 — storefront scale (branch `phase-10/review-b5-storefront-scale`, from `main` at `a6147019`) — done; one A-3 item left for a storefront change

Started 2026-12-21 on the owner's instruction ("start batch 5"). Measured on a throwaway **MySQL 8.4** container: `migrate --seed`, then `PerformanceVolumeSeeder` with `PERF_PRODUCTS=100000` (100,016 products, 120,028 variants, 120,028 stock rows, 50,136 orders, 150,091 order items). Timings are `scripts/perf/profile.php --runs=3`, the median of 3 warm runs, with old code (a worktree at `a6147019` with its own `vendor/`) and new code run back to back against the same database.

| Endpoint (100k products) | Before | After |
|---|---|---|
| `GET /storefront/products` (page 1, unfiltered) | 5,675 ms · 20 queries | 1,014 ms · 15 |
| … `?filter[category]=` (top-level) | 4,086 ms | 297 ms |
| … leaf category + age + price sort | 2,175 ms | 54–61 ms |
| … `?filter[brand]=` | 2,730 ms | 243–265 ms |
| search fallback (`/search?q=`) | 687–699 ms | 169–174 ms |
| product page | 296 ms | 83–87 ms |
| `GET /content/home` (rails, age chips) | 7,926–8,107 ms · 69 queries | 1,149–1,163 ms · 61 |

The first cold run after seeding was far worse (listing 16.5 s, home 19.2 s); 12.8 s of that listing was one statement, the category facet.

| Item | Change | Verified by |
|---|---|---|
| A-2 | **`product_listing_stats`** (`2026_12_30_600000`, filled by `600100`): per product with an active variant, the lowest active price and whether an active variant has available stock. `ProductListing` joins it; the derived table is now a plain join that MySQL merges, so filters reach the indexes. Written only by `Catalog\Services\ListingStats`, after commit: the `ProductVariant` observer and the `StockLevelChanged`/`ProductChanged` listeners call `touch()`. The refresh locks the products' rows in ascending id order, recomputes from a read taken after the lock, writes only rows that differ, and fires `ProductListingChanged` for them. A failed refresh is reported and retried as `RefreshListingStats` (`index` queue), never failing the committed write. Recommendations and blog picks read its in-stock flag instead of their own whole-stock aggregation | `ListingStatsTest` (8): price/status/archival, flips announce only on change, archived-variant stock ignored, after commit and not on rollback, retry on failure, fill migration = service, drift report and `--repair`, the listing reads the stored row. The 61 `StorefrontProductsTest` cases pass unchanged (same results) |
| A-2 | **Build invariant**: `CorrectnessInvariants` also checks `ListingStats::drift()` after every test. Its first run found **4 demo seeders** (`DemoCatalogSeeder`, `DemoInventorySeeder`, `DemoPurchasingSeeder`, `DemoOrderSandbox`) that fake `StockLevelChanged`, so a demo `migrate:fresh --seed` would have listed every product as sold out. Each now fakes `ProductListingChanged` too and rebuilds the projection silently at the end; `PerformanceVolumeSeeder` rebuilds it after its bulk inserts. 14 fixture writes (10 test files) that touch `stock_levels` directly now call `syncListingStats()`. No app-code drift | Full suite |
| A-2 | Category facet: one grouped join (`COUNT(DISTINCT product)` per child subtree) instead of a correlated `EXISTS` per child per product. Every SUM facet whose own filter is unset shares one query (on an unfiltered listing, six scans become one). The home page's age chips read only the age facet (`ageBandFacet()`), not all ten. `docs/api/openapi.json` unchanged | Facet tests in `StorefrontProductsTest`; `OpenApiSpecTest` |
| A-2 | `toymart:catalog:listing-stats [--repair]`, nightly `--repair` at 03:45 Dhaka (logs what it fixed) | `ListingStatsTest` |
| A-3 | `products` is no longer sent on every stock change: `RevalidateStockPages` sends only `product:{slug}`; `RevalidateListings` sends `products` on `ProductListingChanged`, i.e. when a product becomes or stops being listable, its lowest price moves, or its in-stock flag flips. A reservation that leaves stock above zero purges no list | `StockRevalidationTest`: stock in → `products`; 3 → 2 → nothing for lists; sold out → `products` |
| A-3 | **`RevalidationBuffer`**: product, stock, listing and co-purchase purges are merged over `STOREFRONT_REVALIDATE_WINDOW` seconds (default 10) into one `FlushStorefrontRevalidation` (unique until it starts), then one `RevalidateStorefrontTags`. Window 0 or a busy lock sends at once. Tests run with 0 (`phpunit.xml`) | `RevalidationBufferTest` (4): three adds → one delayed flush → one request with the merged tags; a tag added after a flush took the set goes with the next flush; window 0; empty flush |
| A-3 | **Not done — needs the storefront repo:** product pages still carry `products` (they embed other products' cards), so a flip anywhere still purges every product page. Narrowing it needs per-product tags on embedded cards and a storefront change. The storefront needs nothing for this batch: tag names and the receiver contract are unchanged | — |
| A-10 | Co-purchase window read as two index ranges (`placed_at` in it, or `placed_at` NULL and `created_at` in it) instead of `COALESCE` in the WHERE clause. Writes only the difference; `ProductCopurchasesRebuilt` (the nightly `products` purge) fires only when a pair changed. `computed_at` now means "row last written". Old and new SELECTs return identical rows (172,562 pairs); on this seed both take ~650 ms because the 180-day window is half of a one-year history, so the range pays off only as history grows. **The write is what changed:** a night with no new orders took 8.3 s rewriting 172,562 rows plus a store-wide purge; it now takes 2.0 s, writes 0 rows and purges nothing | `ProductCopurchasesProjectionTest` +3: purge only on change, unchanged pairs keep their row, `placed_at` NULL counted by `created_at` inside the window only |
| A-7 | `RedirectMap` resolves renamed subjects in bulk through the new optional `SeoSubjectPaths` (products, categories, brands, pages, blog posts; blog terms and home keep `find()`), and a cache miss is rebuilt under a lock (no stampede). Same output. **Measured** on 10,000 renamed products: 18,410 ms · 40,016 queries → 330 ms · 26 queries (identical md5 of the map). A persisted/per-path redirect table was not needed at this cost | `RedirectMapScaleTest` (3): query count is the same for 3 or 30 renamed products (**fails on the old code: 102 vs 12**); mixed types and a vanished subject; a miss is built once and served from cache |

Results: `php artisan test --parallel` **6,402 passed, 0 failed**, 18 skipped (MySQL group). The six stock-touching MySQL race tests on **8.4** (10 parallel checkouts, opposite transfers, stock-ledger row lock, flash-sale allotment, POS due, barcode) pass with the after-commit refresh in place. Pint, PHPStan L6 and deptrac (0 violations) clean. No API response shape changed (`docs/api/openapi.json` byte-identical), no UI change. Docs: `docs/api/revalidation.md` (`products` tag, sender merging), DATABASE-DESIGN §3.1 (`product_listing_stats`, `product_copurchases`), SYSTEM-ARCHITECTURE §3 caching (as built and what is still open).

**Owner/ops:**
- Deploy runs the two migrations; `600100` fills the projection (2 s at 100k products on 8.4). Then `php artisan toymart:catalog:listing-stats` should print "match".
- Optional `.env`: `STOREFRONT_REVALIDATE_WINDOW` (default 10 s).
- The throwaway measurement container `toymart-b5-mysql` was removed at the end of the batch.

## Batch 6 — Platform and queues (branch `phase-10/review-b6-platform-queues`)

Owner decision 2026-12-21 (AUDIT decision 4): the suggested retention periods.

| Item | Change | Verified by |
|---|---|---|
| A-4 / D-18 | **Retention** (`config/retention.php`, `toymart:data:retention` nightly 03:15 Dhaka, chunked): `tracking_events` deleted after 90 days; `recommendation_events` after 180 days rolled up per Dhaka day, placement and event into the new `recommendation_event_days` (`2026_12_30_700000`) and deleted in the same transaction per day, and `RecommendationFunnel` sums both, so the funnel's totals do not change; `notification_logs` deleted after 365 days (send rows keep theirs, FK SET NULL); `webhook_receipts` bodies and headers blanked after 30 days with `redacted_at` (`700100`), the row kept as the replay guard. Visitor analytics cannot be rolled up (distinct sessions), so it gains additive `tracking.events_retention_days` / `events_complete` (false when a range reaches past 90 days). DATABASE-DESIGN §14 | `DataRetentionTest` (8) |
| A-4 / D-18 | Scheduled the unscheduled housekeeping: `activitylog:clean`, `queue:prune-failed --hours=720`, `sanctum:prune-expired --hours=48`, `horizon:snapshot` (5 min) | `DataRetentionTest` |
| A-5 | Retargeting audiences read in **keyset pages** over the whole audience instead of the first 20,000 by id; sends already made looked up per page instead of the whole campaign's history in memory; a `once` campaign skips customers it messaged in SQL. Birthdays (retargeting and the birthday automation) pre-filtered in SQL on `(birth_month, birth_day)` (`CustomerChild::scopeBirthdayWithin`, exact about 29 February), then the exact PHP rule. `SendBirthdayMessages`: chunked, one sends lookup and one customers lookup per chunk instead of an `exists()` and a `find()` per child | `RetargetingAudiencePagesTest` (4), the 271 Notification tests |
| A-5 | **Not done:** a trigger campaign's subject is the Dhaka day of the last order, which SQL cannot form portably, so already-messaged lapsed customers are still read page by page each run (bounded memory, linear time). A persisted per-campaign cursor or a stored subject column is the next step |  |
| A-8 | Every long nightly command `->runInBackground()` (backup, reconcile, co-purchases, listing check, retention, finance rollup/verify, location sync, video lengths, reindex, the prunes); co-purchases moved to 03:35, video lengths to 04:15 | `DataRetentionTest`, `ProductCopurchasesProjectionTest` |
| A-11 | AI provider calls inside a web request: `AI_HTTP_TIMEOUT` (45 s), no retry — under FPM's 120 s kill; workers and commands keep 120 s and two retries (`CallBudget`, `config/ai.php`). **Not done:** queueing product copy and the advisor behind a poll (changes the admin API and UI) | `CallBudgetTest` |
| A-13 | Latency-class queues: **`realtime`** (storefront revalidation, revalidation flush, listing refresh, customer aggregates) and **`media`** (renditions, media deletes, favicons; `MEDIA_QUEUE` default now `media`), each with its own Horizon supervisor. The worker command in CLAUDE.md and DEPLOYMENT.md also lacked `tracking` and `default` — on the shared-host cron, those jobs never ran; now listed | `HorizonQueuesTest`, `QueueRetryAfterTest` |
| A-6 | **Not started** — needs owner decision 8 (which "placed orders" rule counts cancelled orders) |  |

Results: `php artisan test --parallel` 6,415 passed, 1 failed (the co-purchase schedule test still expected 03:30; updated to 03:35 and re-run: 8 passed), 18 skipped. PHPStan L6, deptrac (0 violations), Pint clean. Admin `npm run typecheck` clean after adding the two fields to a test fixture; visitors Vitest 5 passed. `openapi.json`: two additive fields only.

**Owner/ops:**
- Deploy runs the two migrations, then Horizon needs restarting (`php artisan horizon:terminate`) so the new `realtime` and `media` supervisors start. A host without Horizon must add `realtime,media,tracking,default` to its `queue:work --queue=` list. A `.env` with `MEDIA_QUEUE=index` keeps renditions on `index`: set `media` or remove the line.
- The first `toymart:data:retention` run on a large database deletes the backlog in 1,000-row chunks; run it once by hand off-peak if the tables are already big.
- Pre-existing, not changed: the inbox-receipt and short-link `model:prune` entries and `toymart:tracking:prune-contexts` have no `->timezone('Asia/Dhaka')`, so they run at 03:40–03:55 UTC (09:40–09:55 Dhaka).
- The storefront copy of `packages/api-types` is now stale (admin-only fields); run `npm run sync:storefront` with the next storefront change.

## Batch 7 — Security hardening (branch `phase-10/review-b7-security-hardening`)

Owner decisions 2026-12-21 (AUDIT decisions 6 and 7): **S-2** — tracking with the last 4 phone digits also needs a 6-character order tracking code, a daily per-order cap on failed look-ups with an alert, and the lockout keyed per shopper IP + order number; **S-4** — the storefront server signs the shopper's IP (HMAC) and every shopper limiter goes through one `ShopperContext`. Both done on the API side; the storefront repo is not touched (its change list is below).

| Item | Change | Verified by |
|---|---|---|
| S-3 | Search Console: honest states, no raw upstream text. `SearchConsoleException` (reasons `not_connected`, `auth_failed`, `no_access`, `provider_error`, `unreachable`) → RFC 9457 `search-console-not-connected` (409) / `search-console-unavailable` (503). Demo data only in demo mode (never cached, never a fallback for a failure); a real failure is no longer cached as zeros; `clicks_change`/`impressions_change` are real (previous period queried). Logs carry reason + HTTP status only. Test-connection and sitemap answers carry a translated message and a `reason` code instead of Google's text. Responses through Resources; `days` validated (7–90); manual refresh throttled to 1/min. No admin change: the card already shows "not connected" from settings | `SearchConsoleTest` (21, 11 new; fail on the old code) |
| S-6 | `#[NeverAllowed]` policy-method attribute; `Gate::before` (super admin) no longer bypasses it. On `SeoPolicy::delete`, `CustomerOtpPolicy::viewAny/view`, `CmsLayoutVersionPolicy::update/delete` | `NeverAllowedPolicyTest` (3; the deny test fails on the old code) |
| S-7 | Admin login hashes exactly once whether the email exists, is inactive or the password is wrong (dummy hash for an unknown email; password checked before `is_active`) | `AdminSessionTest` (3 cases count hasher calls; 2 fail on the old code) |
| S-9 | `ExceptionContext` (class, code, message without SQL/bindings: `SQLSTATE[x] code`, `HTTP {status}`, first line ≤ 200 chars); replaced `getMessage()` in 13 log calls | `ExceptionContextTest` (3), arch `LoggingTest` (no `getMessage` in a `Log::`/`logger` statement under `app/`) |
| S-10 | Redirect import 422, held-order verify/reject and coupon-batch generate go through RFC 9457 / Resources | arch `ApiResponseContractTest`: `response()->json(...)` with a status ≥ 400 or non-literal fails; 41 legacy success-shaped actions in a ratchet list that may only shrink. `SeoModuleTest` import case |
| S-12 | **Kept** by owner decision (2026-11-20): registration says a phone is taken. Residual risk is bounded by the OTP/IP limits, which S-4 now makes per shopper | — |
| S-13 | Horizon gate in production: `viewHorizon` = active staff with `settings.view` who satisfy two-factor. Launch check `app.no_dev_packages` (A11) fails when a `require-dev` package or Telescope is installed. Telescope itself was never in composer (finding partly moot) | `HorizonAccessTest` (6), `LaunchCheckTest` |
| S-14 | Storefront token: abilities `storefront:read` + `storefront:write` (additive; the existing routes still accept `storefront:read`), `--expires-days` (default `STOREFRONT_TOKEN_TTL_DAYS`, unset = no expiry, unchanged) and `--rotate --grace-hours=N` (old tokens expire after N hours instead of at once). Launch check warns when the live token expires within 14 days | `StorefrontTokenTest` (4 new), `LaunchCheckTest` |
| S-2 | `orders.tracking_code` CHAR(6) (`2026_12_30_800000`, backfill `800100`, expand-and-contract; set on create, never changed; alphabet without 0/O/1/I). `POST /storefront/orders/track` (and the live-chat track) need `code` when `phone` is the last 4 digits (422 without it; wrong code = the same 404); the full phone number still needs none. The code rides in every order message's tracking link (`&code=`, SMS/WhatsApp/Messenger via `track_url`, the email), as a `{tracking_code}` template variable, and is printed on the sales invoice (with the QR link). Additive `tracking_code` on the admin order resource (no UI). Limiter: 5/10 min per **shopper IP + order** only — the per-number 20/10 min bucket (which let a stranger lock a customer out) is gone. `TrackingLookupGuard`: 30 failed look-ups per order per 24 h from anywhere → 429 for that order, and the `order_tracking_abuse` alert (warning) fires that Dhaka day. Production has not shipped (Gate 5 open), so requiring the code in `/api/v1` is not a breaking change to a live client. CLAUDE.md rule 22, docs/api/checkout.md, live-chat.md, DATABASE-DESIGN orders | `OrderLookupApiTest` (25, 9 new: code required, wrong code 404, normalisation, full phone without code, per-IP bucket, daily cap + alert, message link), `TrackingCodeTest` (5: generation, create hook, backfill, links), `LiveChatTest`, `OrderTrackingTimelineTest`, `BusinessAlertsTest`, notification suites |
| S-4 / S-8 | `App\Http\Support\ShopperContext`: `X-Shopper-IP` + `X-Shopper-IP-Timestamp` + `X-Shopper-IP-Signature` = hex HMAC-SHA256(`STOREFRONT_SHOPPER_IP_SECRET`, `"{ip}\n{ts}"`), 60 s window, believed only on the storefront server's own token, else the request IP (no error). Used by the `storefront` group limiter and every shopper limiter, OTP issue IPs, the IP stored with a placed order, server-side purchase tracking, and the idempotency principal, which also hashes in the shopper's `X-Cart-Token`/`X-Wishlist-Token` (S-8). `ProductionSafety` logs critical and launch check `security.shopper_ip_secret` (A8b) fails without a ≥ 32-character secret; never logged. Contract: docs/api/shopper-ip.md | `ShopperContextTest` (11: valid, wrong secret, tampered IP, stale/future timestamp, bad IP, unsigned, wrong token, no/short secret, idempotency principal), `ProductionSafetyTest`, `LaunchCheckTest` |

Results: `php artisan test --parallel` **6,477 passed, 18 skipped, 0 failed** (59,718 assertions; after S-3…S-14 it was 6,451 passed). PHPStan L6 no errors, deptrac 0 violations (10,040 allowed), Pint clean. `composer openapi:export` + `npm run api-types:generate`: additive only (Search Console/import/held-order/coupon-batch resources, `code` on the track body, `tracking_code` on the admin order). Admin `npm run typecheck` clean after adding `tracking_code` to the orders test fixture; `npm run lint` clean; orders Vitest 53 passed. Several new tests were shown to fail on the old code via `git stash` (S-3, S-6, S-7).

Updated expectations, on purpose: the English order-placed SMS is now 2 segments (the `&code=` link, below); `toymart:alerts:test all` sends 12 alerts; tracking tests send the code.

**Owner/ops:**
- Deploy runs `2026_12_30_800000` and `800100` (the backfill touches every order once, 500 per batch; run off-peak on a large table).
- Set `STOREFRONT_SHOPPER_IP_SECRET` (`openssl rand -hex 32`) in the API env **and** the storefront's server-only env. Optional: `STOREFRONT_SHOPPER_IP_WINDOW` (60), `STOREFRONT_TOKEN_TTL_DAYS`. When rotating the storefront token, use `--rotate --grace-hours=24` so the old token keeps working until the new one is deployed.
- **SMS cost:** the tracking link now ends `&code=XXXXXX`; with short links off (the default) the English order-placed SMS goes from 1 segment to 2 (Bangla stays 3). Setting the short-link base (`notifications.short_links.base`) brings it back to 1.
- Inbox `{tracking_link}` saved replies and the Inbox order-tracking link still carry the order number only (staff-sent; the customer types the code from their SMS or invoice). Say if those should carry the code too.
- **Storefront repo changes needed** (not made here): (1) track page and the live-chat track form: a "Tracking code" field, required when the customer enters only the last 4 digits, prefilled from `?code=`; send it as `code`; show the new 422 (`code`) and 429 (daily cap) messages. (2) Every server-side API call on behalf of a shopper sends the three `X-Shopper-IP*` headers (docs/api/shopper-ip.md), with the secret in server-only env. (3) `npm run sync:storefront` for the regenerated api-types (`code` on the track body).
- Pre-existing admin issues seen, not changed (UI changes): the Search Console card multiplies `ctr` by 100 though the server sends a percent; a sitemap submission answered `status: error` is toasted as success; the performance query still runs (and retries a 409 twice) while not connected — hidden by the card, harmless.
- The default exception handler's `report()` may still write a `QueryException` message (with bindings) to the log; S-9 covers the app's own log calls only.
