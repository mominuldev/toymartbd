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
