# Refactoring plan — full review 2026-12

Source: [AUDIT.md](AUDIT.md). Nothing here starts until the owner approves. Batches are ordered by risk to money and production first, then scale, then cleanup. Each batch: explain → list files → implement → run its tests plus the full Pest suite → verify no API/UI change → update [PROGRESS.md](PROGRESS.md).

Branch per batch: `phase-10/review-bN-<name>`. Commits: `fix(finance): … [P10]`.

**Constraints for every batch:** no UI/visual change, no feature removal, no breaking `/api/v1` change, no rewritten or deleted applied migration, no production data touched, no new library unless named below.

---

## Batch 1 — Production safety (no approval needed beyond this plan)

| Item | Change | Test |
|---|---|---|
| A-1 | `retry_after` above the longest job timeout; a separate `redis-long` connection for imports/reports | Unit test asserting every Horizon supervisor's timeout < its connection's `retry_after` |
| S-1 | `composer update` for the 17 advised packages within current majors; add a blocking `composer audit` CI step | Full Pest + PHPStan; record before/after audit counts |
| S-11/A-14 | Remove unused `spatie/laravel-medialibrary`, `barryvdh/laravel-dompdf`, `propaganistas/laravel-phone` (after a fresh usage grep) | Full Pest |
| C-4/S-5 | `throttle:webhooks` limiter on the webhook group; PayStation IPN deduped per invoice before queuing a re-query | Feature tests for throttle and dedupe |
| F-15 | `Http::preventStrayRequests()` in `TestCase` | Full Pest (fix any test that was calling out) |
| F-6 | Make `SentryWiringTest` independent of `public/hot` | The test itself, with and without a dev server |
| D-29 | Gate Telescope off when its tables/config are absent | Manual: log stops growing |
| F-20 | Pin deploy host key (`HOSTINGER_KNOWN_HOSTS` secret) | CI dry run — **needs the owner to add the secret** |

## Batch 2 — Finance correctness

| Item | Change | Test |
|---|---|---|
| D-1 | Rollup per-type columns filtered by recognition flag; command to rebuild all days | Regression test reproducing the 10,000 → 20,000 case |
| D-2 | Lock the order's ledger scope (or serialise per order) before recompute + upsert | Concurrency test with two delivery jobs |
| D-3 | Rollup rebuilds every day touched by a ledger write since the last run (dirty-day set), not just yesterday/today | Back-dated expense test |
| D-5…D-9 | Distinct settlement keys; COD by enum; void from the reversed entry; locking re-read on unique violation; structured GRN→expense link | One test each |
| D-10/D-11 | Chunked `finance:verify`; additive `order_id` column on `financial_transactions` (expand-and-contract) | Memory assertion on a seeded run; projection equality |
| D-4 | **Awaits owner decision 3** | — |

## Batch 3 — CI and test safety nets

- F-1: re-enable the Pest suite in CI as 2–4 shards, **only if the owner agrees** (decision 5); otherwise re-enable at least the role-matrix and invariant tests.
- F-17: run the two invariants (stock movements = stock levels; order financials = ledger) after every feature test that touches stock or the ledger, via a Pest hook.
- F-4: add an ESLint flat config with `react-hooks`; review each of the 43 disables rather than blanket-keeping them.
- F-5: raise Vitest timeouts; F-7: `sync:storefront --check` in API CI; F-18: fix the rule-26 regex; F-16: weekly pcov coverage job.

## Batch 4 — Database consolidation (AUDIT §6)

1. D-15 timestamp policy and guard; D-13 forward-fix migration restoring correct template text; CI guard against editing applied migrations (diff of migration files vs `main`).
2. `ReferenceDataSeeder` owning the 13 data-bearing migrations' rows (idempotent `upsert`).
3. `php artisan schema:dump` on MySQL 8.4 (no `--prune`); commit `database/schema/mysql-schema.sql`.
4. CI job: history-built DB vs dump-built DB, `information_schema` diff must be empty.
5. New migrations: drop D-16/D-17 redundant indexes; add D-24/D-25 indexes; FKs from D-23 after orphan checks; then re-dump.
6. DATABASE-DESIGN.md: 32 missing tables, link the canonical dump.

## Batch 5 — Storefront scale

- A-2: precomputed per-product availability/price projection (updated in the same Action that moves stock) so listings and facets read one indexed table; measured on MySQL with a 100k-product seed, before and after.
- A-3: per-product and per-listing tags; batch revalidation per short window; the global `products` tag only on catalog-wide changes. Coordinate with the storefront repo.
- A-10, A-7: sargable co-purchase query; redirect map built incrementally.

## Batch 6 — Platform and queues

- A-4/D-18: `Prunable` on growth tables with owner-set periods (decision 4); schedule `activitylog:clean`, `queue:prune-failed`, `sanctum:prune-expired`, `horizon:snapshot`.
- A-5: retargeting audience built in SQL and chunked by cursor; sends checked by indexed lookup.
- A-6: one `PlacedOrders` (decision 8), Dhaka bucketing in SQL, reports read the rollups where they exist.
- A-8, A-11, A-13: `runInBackground` for long schedules; AI calls queued with job status polling; separate queue for long imports.
- A-12, A-9: config and provisioning for a second Redis and object storage — **owner infrastructure** (decision 9).

## Batch 7 — Security hardening

S-3 (honest "not connected"/error states, no raw upstream errors), S-6, S-7, S-9 (+ arch test), S-10 (+ arch test), S-12, S-13, S-14 (token expiry + split abilities — additive). S-2 and S-4 after decisions 6–7.

## Batch 8 — Reuse and cleanup (no behaviour change)

- Admin: route-level `lazy()` + per-locale catalogs (F-2/F-3, bundle measured before/after); one debounce hook; one `Switch`; promote `auth` session/permissions to `lib/`; query-key factories; one form-error mapper; split `OrdersPage` and `ProductFormPage`.
- Backend: courier `HttpClient` base (A-15/A-16, atomic breaker); cached `Settings` repository (A-19); `ListQuery` base for new and touched endpoints (existing response shapes unchanged); move read models/PDF renderers out of `app/Http`; remove dead code (C-6/A-20) after a usage check; fix C-9 cross-domain writes via events.
- Remove unused `zustand`, `@tanstack/react-table` (or update CLAUDE.md to match).

## Batch 9 — Business flows (each needs its owner decision) and the follow-up review

- C-1 refund path for undelivered paid orders; C-2 restock to the sale's location; C-3 POS due after partial return; C-5 retried coupon reversal.
- Follow-up audit of everything listed as "not reviewed" in AUDIT §3 (gateway drivers, promotion/coupon engines, risk scorer, BD Courier client, stock transfer, POS held sales, ~290 Resources, Inbox drivers, Reporting query bodies, storefront ISR and e2e).

## Docs touched along the way

CLAUDE.md "Local toolchain" (Node works now), stack list (unused libraries), rule 21 enforcement wording if CI changes; DATABASE-DESIGN.md; SYSTEM-ARCHITECTURE.md (queues, retention, cache tags).
