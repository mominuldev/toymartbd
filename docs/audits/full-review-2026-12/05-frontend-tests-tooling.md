# 05 — Frontend, tests and tooling audit

Auditor 5 of 5 · 2026-12-20 · branch `phase-10/deep-surfaces` (clean, HEAD `daf390ee`) · storefront `../toymartbd-storefront` HEAD `059f88d` **with 10 uncommitted modified files** (results below reflect that working tree).

Read-only on source. The only things written were this report, build artefacts (`public/build`, gitignored; `.next/types` in the storefront from `next typegen`) and logs in `/private/tmp/claude-501/s/075948127157/scratchpad/`.

Every number below was measured in this session unless it is marked *suspected*.

---

## 1. Toolchain results

Node started normally (`node v26.5.0`). The `libsimdjson` problem CLAUDE.md warns about did **not** happen on this machine today, so the frontend checks did run.

| # | Command (repo) | Ran? | Exit | Result | Log |
|---|---|---|---|---|---|
| 1 | `php artisan test --parallel` (API) | yes, 8 procs, 14 min 08 s | **1** | **6343 passed, 1 failed, 16 skipped** (54,893 assertions). Failure: `Tests\Feature\Monitoring\SentryWiringTest` line 39. The cause is the environment, not the code: a Vite dev server was running (`public/hot` = `http://[::1]:5173`, PID 48078 on :5173), so the CSP gained `http://[::1]:5173` sources and the `toContain('connect-src \'self\' https://o42…')` assertion broke (F-6). The 16 skips are the MySQL-only group. | `phpunit.log` |
| 2 | `./vendor/bin/pint --test` | yes | 0 | passed | `pint.log` |
| 3 | `./vendor/bin/phpstan analyse --no-progress` | yes (level 6, no baseline file) | 0 | No errors | `phpstan.log` |
| 4 | `./vendor/bin/deptrac --no-progress` | yes | 0 | 0 violations, 0 skipped, 9,949 allowed, **10,121 uncovered** | `deptrac.log` |
| 5 | `npm run typecheck` (admin, `tsc` 7) | yes | 0 | clean | `tsc.log` |
| 6a | `npx vitest run`, first run, alongside #1 and #7 | yes, 444 s | **1** | **28 failed / 985 passed (1013)**, 22 of 112 files. 13 failures were `Test timed out in 5000ms`; the rest were `findBy*` misses at the 1 s default. | `vitest.log` |
| 6b | the 22 failing files again, machine idle | yes, 27.6 s | 0 | 282/282 passed | `vitest-rerun.log` |
| 6c | full `npx vitest run` again, machine idle | yes, 94 s | 0 | **1013/1013 passed, 112 files**. So the failures are load-sensitive flakiness, not real regressions (F-5). | `vitest-full2.log` |
| 7 | `npm run build` (admin) | yes, 10.1 s | 0 | Built. **`main-*.js` is 6,160.86 kB, 1,438.38 kB gzip**. Vite warns that chunks exceed 500 kB. CSS is 166 kB (26 kB gzip). | `build.log` |
| 8 | `npm run lint:i18n:admin` | yes | 0 | 0 violations; every key resolves in en and bn | `i18n.log` |
| 9 | `npx eslint resources/js` (`npm run lint`) | yes | **2** | **ESLint is not configured.** There is no `eslint.config.*`, so ESLint 10 aborts. ci.yml:193 confirms it is "not wired yet". | `eslint.log` |
| 10 | `node scripts/sync-storefront.mjs --check` | yes (read-only) | **1** | **The storefront copy is stale:** `shared/api-types/src/schema.ts` differs by 658 lines (the admin `/orders/bulk/labels` paths from `54949c8f`). | — |
| 11 | storefront `npm run typecheck` | yes | 0 | clean | `sf-tsc.log` |
| 12 | storefront `npm run lint:i18n` | yes | 0 | 0 violations | `sf-i18n.log` |
| 13 | storefront `npm test` (vitest) | yes, 17.7 s | 0 | **938/938 passed, 77 files** | `sf-vitest.log` |
| 14 | `npm run test:e2e:admin` (Playwright) | **NO** | — | Not run. A Vite dev server is running, so `public/hot` exists and the e2e app on :8124 would load dev assets instead of the build, which makes the run unrepresentative. `serve.sh` also runs `artisan cache:clear` against the shared local file cache. The user's dev state stays untouched. | — |
| 15 | `npm run test:a11y:admin`, storefront `test:e2e`, storefront `next build` | **NO** | — | Same reason as #14 (a11y). Storefront e2e and build were out of scope for a read-only pass. | — |
| 16 | `pest --group=mysql`, load harness `tests/Load/run.php` | **NO** | — | No MySQL 8.4 test database was provisioned. These are the only tests that exercise real row locks and the two invariants under concurrency. They run in CI only. | — |

Logs live in `/private/tmp/claude-501/s/075948127157/scratchpad/`.

---

## 2. Coverage checklist

| Area | Depth | Done |
|---|---|---|
| CI workflow `.github/workflows/ci.yml` (API), storefront `ci.yml` job list | full read of jobs and gates | ✅ |
| `phpstan.neon`, `deptrac.yaml`, `phpunit.xml`, `tests/Pest.php`, `tests/TestCase.php` | full | ✅ |
| `tests/` structure (441 PHP files): concurrency, webhooks, idempotency, invariants, sleeps, HTTP fakes | grep survey + targeted reads | ✅ (not every test body read) |
| `tests/Load/run.php` invariant block | read 250–300 | ✅ |
| Admin `lib/` (`api.ts`, `money.ts`, `queryClient.ts`) | read | ✅ |
| Admin `app/routes.tsx`, `vite.config.ts`, `vitest.config.ts`, `tsconfig.json`, `i18n/I18nProvider.tsx` | read / grep | ✅ |
| Admin `features/**` (687 TS files) | **pattern greps across all files** (money math, `any`, hex/px, raw fetch, query keys, cross-feature imports, duplicated components and hooks, eslint-disables, useState density) + spot reads of OrdersPage, InventoryPage, TransferDialog, WelcomeCard, PaymentDialog, composeApi | ✅ greps / ⚠️ not every file read line by line |
| Admin `components/ui` inventory | listing + grep | ✅ |
| `test/conventions.test.ts` | read | ✅ |
| `packages/tokens`, `packages/api-types`, `packages/observability`, `scripts/sync-storefront.mjs` | package.json, file lists, sync script head, live `--check` | ✅ |
| Storefront `lib/api.ts`, `lib/env.ts`, `force-dynamic` routes, image usage, hreflang, client money math, `use client` count | **lighter pass**, greps + spot reads | ⚠️ light |
| Storefront a11y | relies on its CI (axe e2e); not executed here | ❌ not verified |
| Playwright specs (`e2e/admin`, `e2e/admin-a11y`) | listed, config and `serve.sh` read, not executed | ⚠️ |
| Bundle composition (which libraries dominate `main.js`) | not analysed (no visualiser run) | ❌ |

---

## 3. Findings

"Verified" means a command output or a file:line shown here proves it. "Suspected" means it is inferred and not reproduced. "UI-visible" asks whether the fix would change anything a user sees.

| ID | Sev | Location | Evidence | Impact | Fix | V/S | UI-visible |
|---|---|---|---|---|---|---|---|
| F-1 | **HIGH** | `.github/workflows/ci.yml:4,109–144,147,155–169` | The full Pest suite (`php-tests`) has been commented out since 2026-12-05 "at the owner's request". The role-matrix coverage gate (rule 21) is commented out with it. Only Pint, PHPStan, deptrac, the `--group=mysql` tests and the load harness gate a merge or deploy. | 6,343 tests protect nothing on a PR. A regression in checkout, ledger, webhooks or policies can deploy to Hostinger through `deploy` (needs: php, frontend, e2e, a11y). The local run already fails 1 test (F-6), which shows how quickly suite health drifts when nobody watches it. Rule 21's "every admin endpoint has a role test" is no longer enforced. | Re-enable the sharded job (the commented YAML is ready). If CI minutes are the concern, run it on PRs into `main` only, or as a required nightly. Also restore the role-matrix step. | Verified | no |
| F-2 | **HIGH** | `resources/js/admin/app/routes.tsx` (115 static imports, 0 `lazy`), `vite.config.ts` (no chunking) | Build output: `main-DvfmzITl.js` is **6,160.86 kB / 1,438.38 kB gzip**. The only split chunks are echo, pusher and Sentry (dynamic imports in `lib/realtime.ts:98`, `lib/sentry.ts:55`). | Every staff member downloads and parses all ~110 screens (Recharts, TipTap, POS, AI, inbox) before the login page renders. On a mid-range Android or a shop PC on Bangladeshi 4G that means several seconds of TTI. It also breaks every cache entry whenever any screen changes. | Use route-level `React.lazy` / react-router `lazy:` per feature, plus a `Suspense` fallback in the Shell. Optionally split `recharts` and `@tiptap/*` into vendor chunks. This is mechanical and changes no design. | Verified | no (a brief route fallback) |
| F-3 | MEDIUM | `i18n/I18nProvider.tsx:2,9` | `import { bn, en } from './messages'`. Both catalogs load eagerly: 79 files, **1.9 MB of source** in `i18n/`. | Roughly half the i18n bytes in the bundle are never used in a session. | Statically import only the active locale, and load the other with `import()` on switch. | Verified (size in bundle *suspected* ~0.5–1 MB min) | no |
| F-4 | MEDIUM | `package.json` `lint` script; ci.yml:193 | `npx eslint resources/js` exits 2: no flat config. **43** `// eslint-disable(-next)-line react-hooks/exhaustive-deps` comments (OrdersPage ×2, InventoryPage ×3, ProductFormPage ×3, …) suppress a rule that never runs. | React hook dependency bugs (stale closures in effects that sync URL state) go undetected. The disables hide which sites were reviewed. `npm run lint` is a broken script. | Add a minimal `eslint.config.js` with `eslint-plugin-react-hooks` only. It needs no type information, so the TS 7 / typescript-eslint concern does not block it. Then review each of the 43 disables. | Verified | no |
| F-5 | MEDIUM | `vitest.config.ts` (default 5 s `testTimeout`, Testing Library 1 s `findBy`) | 28/1013 tests failed under CPU contention and 0 failed idle (rows 6a–6c). Slow files include `catalog/products/matrix.test.tsx` (35 s for 11 tests). | Flaky CI on shared 2-vCPU runners. Developers learn to re-run red builds. | Raise `testTimeout` to 15 s and `asyncUtilTimeout` to 3 s in a setup file, profile the slowest files, and pin `maxWorkers` in CI. | Verified | no |
| F-6 | MEDIUM | `tests/Feature/Monitoring/SentryWiringTest.php:39` | Fails whenever `public/hot` exists (a dev server is running). Asserts an exact CSP substring. | A developer running `npm run dev` gets a red suite, which feeds F-1 ("the suite is noisy, turn it off"). | Call `$this->withoutVite()` in that test (or in `TestCase`), or assert on parsed directives. | Verified | no |
| F-7 | MEDIUM | `scripts/sync-storefront.mjs`; both CI files | `--check` exits 1 now (schema.ts, 658 lines). Neither repo's CI runs the check. The storefront CI cannot, because it has no access to the API repo. | Contract drift between API and storefront is caught only by human discipline. Today the drift is in admin-only paths, so the impact is low, but the mechanism would equally miss a storefront-relevant change. | In the API CI, check out the storefront repo (read-only token) and run `sync:storefront -- --check` as a non-blocking warning, or publish `shared/` as a versioned artefact the storefront pins. At least add a `pre-push` reminder. Also copy only the storefront paths of `schema.ts` (today it ships the whole admin API surface). | Verified | no |
| F-8 | MEDIUM | 22 files, e.g. `orders/OrdersPage.tsx:80`, `inventory/InventoryPage.tsx:81`, `catalog/products/api.ts:160`, `seo/parts.tsx:8`, `orders/composeApi.ts:32` | **22 separate `useDebounced` / `useDebouncedValue` implementations** with delays of 250, 300, 350 and 400 ms. | DRY violation and inconsistent search feel across screens. | One `lib/hooks/useDebouncedValue.ts`. | Verified | no (each keeps its current delay) |
| F-9 | MEDIUM | `ai/settings/AiSettingsPage.tsx:553` (exported `Switch`, imported by 7 files in inbox, settings, ai), `settings/messaging/Switch.tsx`, `staff/parts.tsx:65`, `settings/tracking/parts.tsx:15`, `loyalty/LoyaltySettingsPage.tsx:74`, `couriers/settings/CourierSettingsPage.tsx:819`, `storeSettings/CheckoutSection.tsx:258`, `storeSettings/DeliveryAreasSection.tsx:402`, `inbox/analytics/InboxAnalyticsPage.tsx:295`, plus `Toggle` in `catalog/products/parts.tsx:41`, `notifications/parts.tsx:59`, `finance/parts.tsx:212`, `reports/schedules/ReportSchedulesPage.tsx:181` | **13 switch/toggle components**, 19 `role="switch"` sites. Also ~10 local `Stat`, ~10 local `Card`, 2 local `Pager`s (`customers/CustomersPage.tsx:400`, `seo/RedirectsPage.tsx:224`) beside `DataTable`'s own footer, and 53 files with hand-built `role="dialog"` but no shared `Dialog`/`Drawer` primitive (only `ConfirmDialog`). | Accessibility and keyboard behaviour (Esc, focus trap, `aria-checked`) can diverge per copy. A design-token change has to be applied N times. A page module (`AiSettingsPage.tsx`) has become a de facto component library. | Promote `Switch`, `Stat`/`KpiCard` variants, `Card`/`Panel`, `Pager`, `Dialog` and `Drawer` into `components/ui/` (§4). Keep markup and classes identical. | Verified | no, if the markup is preserved |
| F-10 | MEDIUM | `features/**` | **200 cross-feature import statements across 62 feature pairs**, against the convention "no cross-feature internal imports". Top targets: `auth/api` (127, effectively shared session/permission state), `media/picker` (9), `storeSettings/parts` (8: `StickySaveBar`, `UnsavedChangesGuard`, `useSavedFlash`, `problemErrors`, used by print, ai and settings), `ai/settings/AiSettingsPage` (5), `catalog/products/DescriptionEditor` (used by the blog). | Features are not independently changeable, and deleting or moving one breaks others silently. | Move genuinely shared code to `lib/` (session/permissions: `lib/auth`) or `components/` (settings save bar, editor). Give each feature an `index.ts` public API for whatever stays cross-feature. | Verified | no |
| F-11 | MEDIUM | 46 files with `parsed.error.issues` loops versus 17 with `useForm` + `zodResolver`; 4 issue→error mappers: `content/shared/errors.ts:6`, `storeSettings/parts.tsx:47`, `marketing/parts.tsx:384`, `seo/api.ts:165` | Two form architectures coexist. Most forms hand-roll `useState<Errors>`, `safeParse` and a mapping loop. | Inconsistent validation and server-error display, and repeated boilerplate in every new form. | Standardise on one approach, either RHF + `zodResolver` with a `useServerErrors(form, ApiError)` helper, or a single `zodIssuesToFields` + `problemToFields` pair in `lib/forms.ts`. Migrate opportunistically. Rule 27 itself holds: **no hand-written `z.object` in admin source** (verified, 0 hits). | Verified | no |
| F-12 | MEDIUM | e.g. `shipments/bookingApi.ts:82`, `couriers/api.ts:148`, `returns/api.ts:83` (`['orders']`); `media/api.ts:215,376` (`['products']`); `purchasing/api.ts:181`, `storeSettings/api.ts:68` (`['inventory']`) | 22 features use key factories and 93 places use inline literal keys. Cross-feature invalidation is done by string literal. | Renaming a key in the owning feature silently stops other features' invalidations, leaving stale order and stock screens after a booking, return or receipt. | Every feature exports its `keys` factory, and invalidation uses `ordersKeys.all`. A unit test can assert that no literal `queryKey: ['` remains outside the factories. | Verified (pattern); bug *suspected*, none observed | no |
| F-13 | LOW | `orders/composeApi.ts:162,183`, `couriers/api.ts:216`, `finance/api.ts:164`, `finance/settlements/api.ts:72`, `print/invoiceApi.ts:16`, `catalog/products/api.ts:231,307`, `catalog/products/importExport/api.ts:35`, `inbox/savedReplies/api.ts:155` | **10 raw `fetch` calls** repeat headers, CSRF and problem parsing (blob, PDF and multipart). | Duplicated logic, and a 401 from a call made outside `useMutation` bypasses the QueryCache session-expiry handler (*suspected*). | Add `apiBlob()` / `apiUpload()` to `lib/api.ts`. | Verified (duplication) | no |
| F-14 | LOW | Oversized files (§4.3) | 13 files are over 700 lines. `OrdersPage.tsx` (1170) and `ProductFormPage.tsx` (1131, 3 hook-dep disables) mix data, URL state, columns and dialogs. | Hard to review, and re-render scope is the whole page. No `memo()` anywhere (0 uses), 94 `useMemo`, 0 virtualised lists. | Extract column definitions, toolbar/filter state hooks and dialogs. Measure with React Profiler before adding `memo`. | Verified | no |
| F-15 | MEDIUM | `tests/TestCase.php` | No `Http::preventStrayRequests()`. 179 feature files use `Http::fake` individually. | A test that forgets a fake would call a real courier, gateway or Meta endpoint (credentials permitting) or hang on the network. That is flakiness plus a data-leak risk. | `Http::preventStrayRequests()` in `TestCase::setUp`. | Verified (absence); impact suspected | no |
| F-16 | LOW | ci.yml (`coverage: none`); no pcov or xdebug locally | No line or branch coverage figure exists anywhere. | "Coverage gaps on critical paths" cannot be measured, only argued from file names. | Run a weekly pcov coverage job. Gate only on critical directories (`Domain/Ordering`, `Inventory`, `Payment`, `Finance`). | Verified | no |
| F-17 | LOW | `tests/Load/run.php:260–269`; 12 feature files | The two correctness invariants (stock movements = stock levels; order financials = ledger) **are** asserted on every CI build, but only by the load harness in the MySQL job, over its 3 scenarios (checkout, flash, bulk). Feature tests assert them ad hoc (`FinanceInvariant::drift()` in 12 files; `cbInvariants`, `riderInvariants`, `assertInvariants` helpers). No global after-each check exists. | A code path outside those scenarios that bypasses a transaction (returns, POS due, purchasing reversal) is caught only if its own test remembered to call the invariant. | A Pest `afterEach` in `Feature/` (or a group for order, stock and finance tests) that runs `ReconcileStockLevels` + `FinanceInvariant` when any order or stock row exists. | Verified | no |
| F-18 | LOW | `resources/js/admin/test/conventions.test.ts:38` | The rule-26 regex `\[\d+px\]` misses decimals, and **8 `border-[1.5px]`** remain (ImageUploader:404, CourierLabelsPrintTab:180,184, LabelsPrintTab:160,164, BranchModeCard:91,106, IssueRefundDialog:165). Otherwise token discipline is excellent: 0 hex literals, 0 palette classes, 0 inline px styles. | A small rule-26 gap. | Change the regex to `\[\d+(\.\d+)?px\]` and add a `border-width` token (e.g. `border-emphasis`). | Verified | no (same width via token) |
| F-19 | LOW | `package.json` deps | `zustand` (0 imports) and `@tanstack/react-table` (0 imports; `DataTable` is custom) are declared but unused. CLAUDE.md lists both in the stack. | Dead dependencies, and the docs misstate the stack. | Remove both, or document why they are kept. Update the CLAUDE.md stack line. | Verified | no |
| F-20 | LOW | ci.yml:448,464,479 | Deploy SSH and rsync use `StrictHostKeyChecking=no`. | MITM on the deploy channel could inject code (security auditor's domain). | Pin the host key in a `HOSTINGER_KNOWN_HOSTS` secret. | Verified | no |
| F-21 | LOW | storefront `app/[locale]/{toys,search,blog,guides,track,checkout,contact-message}/page.tsx` | `export const dynamic = 'force-dynamic'` on listing pages (`/toys`, `/blog`, `/guides`). API reads remain tag-cached (`lib/api.ts:151`). | Every listing hit is a Vercel function render. That is cost and latency at scale, not correctness. | Keep it for now. Revisit with PPR / `use cache` once Next 16 stabilises it for searchParams pages. | Verified | no |
| F-22 | LOW | storefront `package.json:6` | The description reads "English at /, Bangla at /bn/". Rule 35 is the reverse (since 2026-11-25). | Misleading metadata. | Fix the string. | Verified | no |
| F-23 | LOW | `resources/js/admin/node_modules/.vite`, `resources/js/admin/features/node_modules/.vite`, storefront `$S/shots` (ignored) | Stray dev-tool caches inside the source tree. | Clutter, and a possible confusion for module resolution. | Delete them and add them to `.gitignore`. | Verified | no |
| F-24 | INFO | deptrac | 10,121 uncovered dependencies (more than the 9,949 allowed). Mostly framework and vendor classes (*suspected*), but `App\Console`, `App\Jobs`, `App\Policies` etc. may be unlayered. | Boundary rules may not apply to unlayered app code. | Run `deptrac --report-uncovered` and add layers for app namespaces. | Suspected | no |
| F-25 | INFO (positive) | admin `lib/money.ts`; storefront | **Rule 1 holds.** Admin money is formatted on decimal-string digits and never parsed to Number. Client `reduce`s sum only quantities and counts. POS `remaining`/`change` come from the server quote (`PaymentDialog.tsx:74,348`). The storefront's only `Number(price)` is the analytics payload (`lib/tracking/browser.ts:212,222`). Strict TS with `noUncheckedIndexedAccess` and **0 `any`**. i18n gates pass in both repos. The storefront API client is `server-only` with the bearer token server-side, and `lib/env.ts` rejects `NEXT_PUBLIC_` secrets (rule 28 ✅). hreflang includes `x-default` pointing at bn (rule 35 ✅). | — | — | Verified | — |

---

## 4. Reusable component and hook inventory (proposal)

All of these are **extractions of code that already exists**, keeping current markup and classes, so they change nothing visible.

### 4.1 `components/ui/` additions
| Component | Replaces (count) | Source to start from |
|---|---|---|
| `Switch` | 13 copies (F-9) | `settings/messaging/Switch.tsx` (already standalone); add `disabled` and `labelledBy` |
| `Dialog`, `Drawer` (focus trap, Esc, `aria-modal`, return focus) | 53 files with hand-built `role="dialog"` | `ConfirmDialog.tsx` + one drawer, e.g. `purchasing/ReceiveDrawer.tsx` |
| `Stat` / `StatTile` | ~10 local `Stat`s | `customers/parts.tsx:64` (label, value, hint), with an optional delta and icon |
| `Panel` (titled card) | ~10 local `Card`s | `analytics/sales/SalesAnalyticsPage.tsx:221` |
| `Pager` | 2 local plus the DataTable footer | the `DataTable` footer, exported |
| `StickySaveBar`, `UnsavedChangesGuard`, `Note` | imported cross-feature from `storeSettings/parts` | move as is |
| `RichTextEditor` | `catalog/products/DescriptionEditor` used by the blog | move as is |

### 4.2 `lib/` hooks and helpers
| Hook / helper | Replaces |
|---|---|
| `useDebouncedValue(value, ms)` | 22 copies (F-8) |
| `useUrlFilters(schema)`: typed `searchParams` read/write, cursor reset, debounced `q` | 13 local `setParam`s + the paired "debounced → URL / URL → field" effects that carry most of the 43 hook-dep disables |
| `useLocalStorageSet(key)` | e.g. column visibility, `OrdersPage.tsx:95–118` |
| `lib/forms.ts`: `zodIssuesToFields`, `problemToFields`, `useServerErrors(form)` | 4 mappers + 46 inline loops (F-11) |
| `apiBlob`, `apiUpload` (with progress) in `lib/api.ts` | 10 raw `fetch` calls (F-13) |
| `lib/auth` (`useMe`, `useCan`, `meQueryKey`) | `features/auth/api`, imported 127 times |
| Per-feature `keys` exports + `index.ts` public API | 93 inline keys, cross-feature literal invalidations (F-12) |

### 4.3 The 20 largest admin source files (lines)
1170 `orders/OrdersPage.tsx` · 1131 `catalog/products/ProductFormPage.tsx` · 973 `orders/OrderComposer.tsx` · 901 `finance/reports/ProfitLossPage.tsx` · 888 `i18n/messages.products.ts` · 866 `marketing/retargeting/NewCampaignPage.tsx` · 853 `i18n/messages.contentHome.ts` · 833 `couriers/settings/CourierSettingsPage.tsx` · 828 `inventory/InventoryPage.tsx` · 803 `i18n/messages.ts` · 775 `inbox/Thread.tsx` · 759 `i18n/messages.purchasing.ts` · 756 `content/home/BlockForm.tsx` · 732 `seo/SearchConsoleCard.tsx` · 719 `returns/ReturnDetailPage.tsx` · 709 `orders/OrderDetailPage.tsx` · 689 `analytics/sales/SalesAnalyticsPage.tsx` · 687 `media/MediaLibraryPage.tsx` · 677 `ai/settings/AiSettingsPage.tsx` · 676 `catalog/products/ProductLabelsPage.tsx`. The admin totals 149,335 lines over 687 files.

---

## 5. Test-suite quality (critical paths)

| Path | Evidence | Assessment |
|---|---|---|
| Checkout | `Feature/Checkout/` (6 files incl. `CheckoutConcurrencyTest`, `NewCustomerCheckoutRaceTest`); Idempotency-Key in 54 files | good |
| Stock | `Inventory/` 17 files incl. `StockLedgerTest`, `StockTransferConcurrencyTest`; `FlashSaleConcurrencyTest` | good. **The race tests only mean something on MySQL** (`onlyOnMysql()`: 15 files skipped on SQLite) and they run in CI only |
| Payments / webhooks | Bkash, Sslcommerz (`IpnRetryTest`), Paystation, `RefundStatusPollTest`; 39 webhook files incl. Pathao/Steadfast/Inbox signature tests | good |
| Refunds / returns | `Returns/` (3 files), `PosDueRaceTest`, purchasing reversal | adequate. Returns are thin relative to their money impact |
| Role matrix (rule 21) | `tests/Support/RoleMatrixCoverage.php`, gate disabled in CI (F-1) | **not enforced** |
| Flaky patterns | `usleep` inside race tests (5 files) is intentional lock-holding; Vitest load-sensitivity (F-5); env-sensitive CSP test (F-6); no stray-HTTP guard (F-15) | needs work |
| N+1 guard | `Model::preventLazyLoading()` throws in every test, with an empty allowlist (`TestCase.php:20–45`) | excellent |
| Invariants | load harness (CI) + 12 feature files; no global hook (F-17) | partial |
| E2E | 34 admin specs + an a11y matrix in CI; storefront e2e in its CI (not executed here) | good breadth; not run in this audit |

---

## 6. Scores

| Dimension | Score | Evidence |
|---|---|---|
| Frontend code quality | **7/10** | Strict TS, 0 `any`, 0 hex, i18n gates green in both repos, rule 1 respected, server-only API client. Held back by ESLint being absent (F-4: 43 inert disables), 13 files over 700 lines, and two form architectures. |
| Reusability | **5/10** | 22 debounce hooks, 13 switches, ~10 Stat/Card copies, a page module used as a component library, 200 cross-feature imports, 4 error mappers. `components/ui` exists but has stopped growing. |
| Frontend performance | **5/10** | Admin: a single 6.16 MB / 1.44 MB gzip chunk with no route splitting and both locales eager (F-2, F-3) scores 3 on its own. Storefront: server rendering, renditions with `srcSet`/`sizes`/`fetchPriority`, tag-cached API reads, CI performance budgets → 7. |
| Testing | **7/10** | 6,343 PHP + 1,013 admin + 938 storefront tests, MySQL concurrency tests, a load harness with invariants, an N+1 guard. Minus: no coverage metric, no stray-HTTP guard, load-flaky Vitest, 1 env-sensitive failure. |
| Production readiness (build/CI) | **5/10** | Static analysis, typecheck, build, e2e and a11y gates are good, and the deploy has sound guards (refuses reset with live rows, never cancels a main run). The full PHP suite and role-matrix gate are **off** (F-1), ESLint is unwired, there is no contract-staleness check (F-7), and deploy SSH skips host-key verification (F-20). |

---

## 7. Not inspected / not run
- Playwright admin e2e and a11y (reasons in §1 row 14), storefront e2e and `next build`.
- The MySQL group and load harness (no MySQL test database).
- Bundle composition by library (no analyser run), so the claim that recharts/tiptap dominate `main.js` is *suspected*.
- Storefront components were read only lightly (no line-by-line a11y review).
- Individual PHP test bodies beyond those cited.
