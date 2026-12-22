# Smart Junior — Implementation Plan

**Status:** Active — Phase 3 in progress · **Date:** 2026-11-07 · **Updated:** 2026-11-11
**Scope note:** Phases 3 and 4 are broken down to task level because they start first and the detail is actionable now. Phases 5–10 are broken to feature level; each is expanded to task level at the start of its own phase, when the preceding phase's reality is known. Writing task-level detail for Phase 8 today would be guesswork dressed as a plan.

---

## 0. Conventions

- **Task ID** `P{phase}-{domain}-{n}` e.g. `P4-CAT-03`
- **Branch** `phase-4/catalog-variant-matrix`
- **Size** S ≤ 0.5 day · M 1 day · L 2 days · XL 3+ days (an XL must be split before work starts)
- **Owner** the agent or developer taking the task; one owner per task, one task per branch
- Every task lists its **tests**, and is not done until they pass. See `AGENTS.md` §6.

---

## 1. Repository Layout

**Superseded 2026-11-08 by the owner's "two frontends, two homes" decision (CLAUDE.md rule 25).** The admin SPA lives inside Laravel and is built by Laravel's Vite; only the storefront is a separate app. The npm workspaces root is the repo root.

```
toymartbd/
├── app/{Domain,Http,Support,Providers,Models}/   Laravel 13 at the repo root
│   ├── Domain/{Catalog,Inventory,Cart,Ordering,Payment,Fulfilment,Risk,Finance,
│   │          Customer,Marketing,Content,Seo,Tracking}/   boundaries enforced by deptrac.yaml
│   └── Support/          Money (+ Casts/MoneyCast), PhoneNumber, DhakaDate, Slug, Locale/
├── bootstrap/ · config/ · database/{migrations,seeders,factories}/ · lang/{en,bn}/
├── routes/{api_v1_admin.php,api_v1_storefront.php,api_v1_webhooks.php,web.php,console.php}
├── resources/
│   ├── js/admin/         React 19 admin SPA (app/, components/, features/, lib/) — served at /admin
│   ├── css/admin.css     Tailwind v4 entry, consumes packages/tokens
│   └── views/            admin.blade.php shell, invoice PDFs, mail
├── packages/
│   ├── tokens/           Figma export → tokens.css, Tailwind theme, tokens.json (see its README)
│   └── api-types/        generated from OpenAPI — never hand-edited
├── toymartbd-storefront/   Next.js 16 App Router
├── tests/{Arch,Unit,Feature}/  Pest; MySQL-only tests in group "mysql"
├── docker-compose.yml · Makefile   local services and one-command setup
├── docs/{_research,_design}/
└── .github/workflows/
```

One repository, because the API and both frontends share a contract and must change together in one reviewable PR. The storefront stays a separate app because its needs are the opposite of the admin's: read-heavy, SEO-critical, CDN-cached for mid-range Android on 4G, against write-heavy, logged-in, never indexed and tuned for data density.

---

## 2. Phase 3 — Foundation · 18 dev-days

### Setup
| ID | Task | Size | Depends | Tests |
|---|---|---|---|---|
| P3-SET-01 | Monorepo skeleton, workspaces, Composer, EditorConfig, Pint, PHPStan L6, ESLint, Prettier, TS strict configs | M | — | lint and typecheck run clean on an empty project |
| P3-SET-02 | `docker-compose.yml`: MySQL 8.4, Redis 7, Meilisearch, Mailpit; `.env.example`; one-command bootstrap script | M | 01 | `make up` yields a working stack from a clean clone |
| P3-SET-03 | Laravel 13 install, `utf8mb4_0900_ai_ci` enforced, **UTC storage with `APP_DISPLAY_TIMEZONE=Asia/Dhaka`** (never `app.timezone=Asia/Dhaka` — `DATABASE-DESIGN.md` rule 8), Horizon, Telescope (local only) | M | 02 | migration test asserts collation; a Bangla string round-trips |
| P3-SET-04 | Domain directory structure + `deptrac.yaml` encoding the boundary rules | M | 03 | `deptrac` fails on a deliberate `Domain → Http` import |

### Support layer
| ID | Task | Size | Depends | Tests |
|---|---|---|---|---|
| P3-SUP-01 | `Money` value object + Eloquent cast, `DECIMAL(14,2)`, no float arithmetic anywhere | M | P3-SET-04 | add/subtract/percentage/allocation; rounding at 0.005; allocation of 100.00 across 3 lines loses no poisha |
| P3-SUP-02 | `PhoneNumber` value object: normalise to `01XXXXXXXXX`, accept `+880`/`880`/`0` prefixes, validate against live operator prefixes, `masked()` for staff views | M | P3-SET-04 | every valid operator prefix accepted; invalid prefix, wrong length and non-numeric rejected; all input forms normalise identically |
| P3-SUP-03 | `DhakaDate` helper for report bucketing; a lint rule or test forbidding raw `now()` in report queries | S | P3-SET-04 | an order placed 23:30 UTC buckets to the next Dhaka day |
| P3-SUP-04 | Slug generator with Bangla transliteration and uniqueness | S | P3-SET-04 | Bangla name yields a usable ASCII slug; collisions suffix correctly; **one slug serves both locales** |
| P3-I18N-01 | Laravel locale resolution, lang files, explicit-locale API contract (`?locale=` plus `Accept-Language` fallback), locale-aware date/number formatters pinned to Western digits | M | P3-SET-03 | a request resolves the right locale from each source; an unknown locale falls back to `en` without erroring |
| P3-I18N-02 | Next.js locale routing — English at `/`, Bangla at `/bn/` (**superseded 2026-11-25 by owner decision: Bangla at `/`, English at `/en/`, old `/bn/…` 308s**); `hreflang` pair plus `x-default` emitted on every page; persisted toggle; Bangla suggested (never force-redirected) on a first BD visit | L | P3-STO-01, P3-I18N-01 | both locale trees render; `hreflang` is reciprocal on every template; a crawler is never redirected |
| P3-I18N-03 | Lint rule failing any hardcoded user-facing string in `resources/js/admin` and `toymartbd-storefront`; i18n key extraction script | S | P3-I18N-02 | a deliberately hardcoded label fails CI |

### Data foundation
| ID | Task | Size | Depends | Tests |
|---|---|---|---|---|
| P3-DAT-01 | `users`, `settings`, `activity_log`, `audit_sensitive` migrations; `audit_sensitive` has no delete grant | M | P3-SET-03 | insert-only enforced |
| P3-DAT-02 | `spatie/laravel-permission`; the 7 launch roles and full permission set seeded | M | 01 | each role's permission set asserted |
| P3-DAT-03 | `divisions`, `districts` (64), `upazilas` with Bangla names and `is_inside_dhaka_metro` flags, seeded from a sourced dataset | L | P3-SET-03 | 8 divisions, 64 districts, upazila counts per district; Bangla names render |
| P3-DAT-04 | Factories and a demo seeder with Bangla product names, variants, images, stock and orders | L | P3-DAT-03 | `migrate:fresh --seed` succeeds and produces a browsable catalog |

### API foundation
| ID | Task | Size | Depends | Tests |
|---|---|---|---|---|
| P3-API-01 | Route groups for admin/storefront/webhooks; base `ApiController`, `JsonResource` and `FormRequest` classes | M | P3-SET-04 | route list matches the contract |
| P3-API-02 | RFC 9457 exception handler with stable machine-readable `type` per error class | M | 01 | validation, auth, authorisation, not-found and server errors each return the right shape and `type` |
| P3-API-03 | `Idempotency-Key` middleware with Redis storage and response replay | M | 01 | replay returns the original response and does not re-execute; concurrent identical requests execute once |
| P3-API-04 | Rate limiters per `SYSTEM-ARCHITECTURE.md` §5 | S | 01 | each limiter returns 429 at its threshold with `Retry-After` |
| P3-API-05 | Sanctum: admin cookie session, storefront server token with limited abilities, customer token | L | P3-DAT-02 | login/logout; CSRF enforced on admin writes; a storefront token cannot reach an admin route |
| P3-API-06 | Policy scaffold + the 403 role matrix test helper | M | 05 | every admin endpoint returns 403 for every role lacking its permission |
| P3-API-07 | OpenAPI 3.1 generation, published at `/api/docs`, committed to the repo; `openapi-typescript` generates `packages/api-types` | M | 01 | CI fails if the committed spec is stale |
| P3-API-08 | `/api/v1/health` reporting database, Redis, queue depth, Meilisearch, last courier sync | S | 01 | degraded dependency surfaces in the response |

### Frontend foundation
| ID | Task | Size | Depends | Tests |
|---|---|---|---|---|
| P3-ADM-01 | Vite + React 19 + TS strict; Tailwind v4 consuming `packages/tokens`; dark mode wired to semantic tokens | M | P2 tokens | build passes; no hardcoded hex in `src/` (lint rule) |
| P3-ADM-02 | Router, TanStack Query with sane defaults, generated API client, auth guard, error boundary, toast host | M | 01, P3-API-07 | 401 redirects to login; a failed query surfaces a retryable error |
| P3-ADM-03 | `AppShell`: sidebar, topbar, theme toggle, responsive drawer | M | 01 | keyboard navigable; renders at 768px |
| P3-ADM-04 | Login screen + one real CRUD screen (brands) proving table, form, validation and mutation end to end | L | 02, 03 | Vitest on the form schema; Playwright login → create → edit → delete |
| P3-STO-01 | Next.js 16 App Router, Tailwind from `packages/tokens`, fonts self-hosted and subset | M | P2 tokens | build passes; no CLS from font loading |
| P3-STO-02 | Server-only API client with the storefront token; typed from `packages/api-types`; `no-store` vs. tagged-cache helpers | M | P3-API-07 | no credential appears in any client bundle (asserted by a bundle grep test) |
| P3-STO-03 | `/api/revalidate` route handler with shared-secret verification; Laravel listener dispatching tag revalidation | M | 02 | a product save revalidates only its own tags; an unsigned request is rejected |
| P3-STO-04 | One real catalog page rendered from the API with ISR, proving the stack | M | 02, 03 | Playwright asserts server-rendered HTML contains the product name with JS disabled |

### Pipeline
| ID | Task | Size | Depends | Tests |
|---|---|---|---|---|
| P3-CI-01 | PR workflow: Pint, PHPStan, deptrac, Pest, ESLint, tsc, Vitest, Playwright smoke | M | all above | a deliberately broken PR fails |
| P3-CI-02 | Staging deploy on merge to `main`: zero-downtime release swap, migrations, graceful Horizon restart | L | 01 | deploy and rollback both rehearsed |
| P3-CI-03 | Automated encrypted backup to off-host storage **and a verified restore onto staging** | M | 02 | restore produces a working application — this is the acceptance criterion, not the backup itself |
| P3-CI-04 | Sentry on all three apps, structured JSON logging, `X-Request-Id` propagated into queued jobs | M | 01 | a thrown error reaches Sentry with the request id attached |

### Progress (updated 2026-11-11, batch 3)

**Done, with passing tests** (394 PHP on SQLite, 395 on MySQL; 21 admin Vitest + 2 admin Playwright; 45 storefront unit + 16 storefront Playwright; PHPStan L6, Pint, deptrac clean):
- Batch 1 (PR #2): P3-SET-01…04 · P3-SUP-01…04 · P3-I18N-01 · P3-DAT-01…02 · P3-API-01, 02, 04, 08 · P3-CI-01.
- Batch 2 (PR #3): P3-DAT-03 · P3-API-03, 05, 06, 07 · P3-ADM-01…03 · P3-I18N-03 (as a Vitest guard).
- Batch 3:
  - **P3-ADM-04** — brands, the first real CRUD: `app/Domain/Catalog` (Actions own the transactions; `DELETE` archives, never deletes), admin endpoints with filter/sort allowlists and cursor pagination, storefront read endpoints behind the `storefront:read` token, admin list + form screens with client validation from **Zod generated off the OpenAPI spec** (`packages/api-types/scripts/zod.mjs`, rule 27), and a Playwright run on the real app: login → create → edit → archive, in English and Bangla.
  - **P3-STO-01…04, P3-I18N-02** — Next.js 16 storefront: tokens + self-hosted fonts, English at `/` and Bangla at `/bn/` with no redirect (verified for Googlebot and Bangla browsers), hreflang both ways + `x-default`, server-only API client, signed `/api/revalidate` per `docs/api/revalidation.md`, ISR `/brands` and `/brands/[slug]`, and a test that no token or secret reaches a client bundle.
  - **P3-CI-04** — request ids (propagated into queued jobs and problem bodies), JSON logs, phone/credential redaction on every log channel and in Sentry events, Sentry wired but off until `SENTRY_LARAVEL_DSN` is set.
  - **P3-CI-03 (local part)** — `toymart:backup` (encrypted, manifest with row counts) and `toymart:backup:restore-rehearsal` (restores into a scratch DB and compares; passed 32/32 locally).
- Verified on real services, not only in tests: storefront rendering the real API's brands in both locales, and an admin rename revalidating the cached storefront page through the signed hook.

**Still open in Phase 3:**
- **P3-CI-02 / P3-CI-03 acceptance** — staging deploy and a restore onto staging need a staging host and an off-host bucket (owner infra). See `docs/ops/backup-and-restore.md`.
- ~~P3-DAT-04~~ — done in Phase 4 batch 1 (`DemoCatalogSeeder`).
- Gate 3 (storefront stack decision) can now be taken against a working Next.js skeleton.

**Owner decisions needed** (in addition to Dhaka zones and price display from batch 2):
- **Bangla font budget.** Anek Bangla's Bengali file is ~156 KB and Baloo Da 2's ~90 KB, over the 40 KB-per-file target in `UI-UX-DESIGN-SPEC.md` §3.2. They load only on pages with Bangla text. Options: fewer weights, a separate Bangla budget, or a lighter face.
- **Fredoka has no 800 weight** (max 700), so Latin `display-1`, `display-2` and `price-lg` render at 700 while Bangla gets 800. Change the token weight to 700, or choose another display face.

**Follow-ups:**
- Storefront 404 pages render their localized message only with JavaScript (Next 16.4 limitation; status 404 + `noindex` are correct without it).
- Sentry SDKs for the storefront and admin; the storefront should forward `X-Request-Id`; `request_id` in the OpenAPI problem schema; `last_backup_at` on `/health`; backup heartbeat; binlog shipping for the 1-hour RPO.
- ~~Slug history / 301s for renamed brands (`TODO(P4-SEO)`; `BrandChanged` carries the old slug).~~ (done — Seo's `RecordSlugChanges` listener writes `slug_history` from `BrandChanged`/`CategoryChanged` `previousSlug`, so the old URL 301s; the stale `TODO(P4-SEO)` comments on `Brand` and `Category` removed 2026-12-22)
- Earlier: ESLint (TS 7 support), trusted proxies, translated problem titles, native-speaker review of all Bangla strings, `users.locale`.

**Phase 3 exit:** clone → one command → working stack with Bangla seed data · login with roles · OpenAPI published and types generated · CI green · staging deploying · a restore performed successfully. Then **Gate 3** — the storefront stack decision.

---

## 3. Phase 4 — Core E-commerce · 52 dev-days

### Progress (updated 2026-11-11, Phase 4 batch 1 — PR #5)

**Done, with passing tests** (597 PHP on SQLite, 598 on MySQL; 39 admin Vitest + 3 admin Playwright; 101 storefront unit + 39 storefront Playwright; PHPStan L6, Pint, deptrac clean):
- **P4-CAT-01/02** — all catalog tables, models, enums, factories, policies (categories via `kalnoy/nestedset`).
- **P4-CAT-03** — `CreateProduct`/`UpdateProduct` generate the variant matrix; removing a value archives its variants, re-adding reactivates them. SKU scheme in `app/Domain/Catalog/Services/VariantSkus.php`.
- **P4-CAT-08** — category tree admin (keyboard/button reorder, indent/outdent; drag not built). **P4-CAT-09** — attributes and values admin (brands were done in P3).
- **P4-CAT-11** — product duplicate (API only; SEO copy waits for P7 tables).
- Admin product API (`/api/v1/admin/products`): the form screens (P4-CAT-04/05) are the next batch.
- **P4-STO-01** — header, mega menu from `/storefront/categories/tree`, bottom tab bar, footer. **P4-STO-12** — styled 404 (now server-rendered for unknown URLs), error, maintenance, About template.
- **P3-DAT-04** — `DemoCatalogSeeder`: 13 products with Bangla names, 3 with variants (local/testing only).
- Verified on the real app: product and category APIs, the mega menu rendering seeded categories in both locales, and a category rename revalidating the storefront.

**Open:** image upload (P4-CAT-07) — image rows exist with `path` null; category image/banner upload waits for it. The contact details were placeholders in `toymartbd-storefront/lib/site-config.ts`; since Phase 10 batch 3 they come from Admin → Settings → Store → Business via `GET /storefront/store-info` (samples remain for unset values).

### Progress — Phase 4 batch 2 (PR #6, 2026-11-12)

**Done, with passing tests** (688 PHP on SQLite, 689 on MySQL; 75 admin Vitest + 4 admin Playwright; 135 storefront unit + 52 storefront Playwright; PHPStan L6, Pint, deptrac clean):
- **P4-CAT-04/05** — admin product list and tabbed form with `VariantMatrixEditor`.
- **P4-CAT-06/07** — media pipeline (content-sniffed uploads, EXIF stripped, WebP/AVIF renditions after commit) and `ImageUploader`; publish blocked until every image has EN and BN alt text. Category/brand image upload not yet wired.
- **P4-CAT-13 / P4-STO-03** — storefront catalog API with disjunctive facets; category and brand listings that work without JS. "In stock" filter waits for inventory.
- **Figma fidelity** (owner requirement: match Figma 100%) — admin shell, primitives, sign-in, categories split view; storefront chrome, 404/500/maintenance/About. Every Figma text/effect/paint style exported; missing radii, rim, shadows, deco/ink colours added in Figma and bound with zero visual change.
- **Demo catalogue** = the 16 PART C products with the Figma product photos, uploaded through the real pipeline (`DEMO_SEED_IMAGES`).

**Owner decisions open:** strip C2PA "AI-generated" metadata on upload (it embeds an SVG, so such PNGs are refused today); card price = lowest variant vs. headline variant; Bengali vs. Western digits in Bangla product names; `ink-*` colours fail AA in Dark and `ink-mint` on `tile-mint` is 4.44:1 (pre-existing in Figma); spacing tokens for the frequent raw 6/10/14 values.

### Progress — Phase 4 batch 3 (PR #7, 2026-11-12)

**Done, with passing tests** (775 PHP on SQLite; 78 admin Vitest; 155 storefront unit; PHPStan L6, Pint, deptrac clean):
- **P4-CRT-05 (inventory core)** — `stock_locations`, `stock_levels`, append-only `stock_movements`; `ReserveStock`/`ReleaseStock` lock rows `FOR UPDATE` in ascending `variant_id`; opening stock on product create; `StockAvailability` (`available = on_hand - reserved`).
- **P4-CRT-03 / P4-STO-06** — one `DeliveryChargeResolver` (zones, free-shipping threshold, weight surcharge) behind `/storefront/delivery/*`; PDP `DeliveryEstimator` and a `/delivery-charge` page. `courier_providers` table seeded unverified.
- **P4-CAT-14** — Meilisearch via Scout with a database fallback engine, queued sync on save, zero-gap rebuild command, Bangla/Banglish synonyms, spelling suggestions, index-lag check; storefront search + suggestions API.
- **P4-STO-05** — product detail page: gallery, variant selector with disabled out-of-stock options, price block, stock state, info tabs, trust strip, sticky add-to-cart bar, related products.

**Open:** ~~best sellers rank by recency until orders exist.~~ (done 2026-12-22 — `Catalog\Services\SalesRanking` ranks by units sold over the last 30 days (`quantity − quantity_returned`, cancelled and returned orders excluded), then featured → rating count → views → id; search's "Popular right now" row (`Search\Services\BestSellers`, in-stock only) and the homepage `best_sellers` product rail both use it)

### Progress — Phase 4 batch 4 (PR #8, 2026-11-12)

**Done, with passing tests** (1208 PHP on SQLite; 91 admin Vitest; 177 storefront unit + 77 storefront Playwright; PHPStan L6, Pint, deptrac clean):
- **P4-CRT-01/02/04** — carts by httpOnly token (`X-Cart-Token`), line add/update/remove with stock checks, `MergeGuestCart`; `PricingPipeline` (base → promotions → coupon → shipping via `DeliveryChargeResolver` → total, breakdown must sum); coupons with window, minimum, total and per-phone limits, scope and exclusions; admin coupons API. `first_order_only` reads real orders (`Ordering\Queries\PhoneOrderHistory`).
- **P4-ORD-01/03/09/10, P4-PAY-01** — customers, addresses, orders (three status columns, `TMB-YY-NNNNN` numbers), items with `cost_price_snapshot`, events, payments/refunds; guarded state machines for all three statuses; COD driver behind `PaymentGatewayRegistry`; `CancelOrder` releases stock; customer aggregates + rebuild command; admin orders read API with PII masking. PlaceOrder outline in `docs/api/orders.md`.
- **Admin inventory** — `AdjustStock` (ordered locks, never below reserved), stock overview, movements ledger with reconciliation, adjustment dialog (Figma 213:6955 / 213:7516, Theme B).
- **P4-STO-04 / P4-STO-02 / P4-STO-07 (part)** — search results with suggestions dropdown and zero-results state, home page from live data, `/toys` all-toys listing, recently-viewed rail.
- **Figma fidelity** — admin product add/edit rebuilt as Figma's one-page layout (Theme B `241:37883`, 768 `230:22079`).

**Batch 5:** see below.

### Progress — Phase 4 batch 5 (2026-11-12)

**Done, with passing tests** (1303 PHP on SQLite; 114 admin Vitest; 200 storefront unit; PHPStan L6, Pint, deptrac clean):
- **P4-ORD-02** — `PlaceOrder`: re-price (409 `price-changed` on a mismatch with `expected_total`), all-or-nothing reservation, find-or-create customer by E.164, cost snapshot, COD payment, coupon usage, `OrderPlaced`; retries up to 3× on a MySQL deadlock. Launch risk rule: first order from an unknown phone above `RISK_FIRST_ORDER_HOLD_THRESHOLD` (placeholder ৳3,000) → `on_hold`. Contract: `docs/api/checkout.md`.
- **Inventory fix** — `StockLevelLocks::lock()` ran `INSERT IGNORE` on existing rows, taking shared locks that deadlocked 6 of 10 concurrent checkouts on MySQL 8.4. Now only missing rows are inserted. `CheckoutConcurrencyTest` (group `mysql`) needs a passing CI run to confirm.
- **P4-STO-08/09/10** — cart page, no-JS add to cart, single-page checkout (division → district → upazila, landmark, server-generated Idempotency-Key per render), confirmation (placing cart's token only), tracking (number + last 4 digits, POST, generic 404).
- **P4-ORD-04/05** — admin order board (status tabs, URL filters, cursor paging, bulk confirm with per-order results) and detail (three-track stepper, risk card + "provider not connected" courier panel, masked phone, notes/activity, confirm/hold/release/cancel with typed order number); `order_notes`.
- **Product form gaps** — `seo_meta` + SEO panel with server checklist, `slug_history` + slug-change acknowledgement, stock by branch, sales channels, BSTI certificate, VAT, server-computed margin (`catalog.view_cost` only), recommendation thumbnails.

**API gaps found:** cart lines carry no image/attributes (storefront fetches each product); `StorefrontOrder` has no ETA/courier (Phase 6); no `StorefrontOrder` OpenAPI schema (type mirrored by hand); `recommendation_source` not yet stamped from cart lines; rate limits keyed by IP see the Next server's IP (needs trusted forwarded IP).

**Owner decisions open (batch 5):** first-order hold threshold; VAT wording (Figma says toys are VAT-exempt, research says standard VAT probably applies); admin order board defaults to all dates rather than Figma's "Last 7 days"; extra On hold / Processing tabs.

**Owner decisions open:** coupon after a non-stackable promotion (applies today); customer aggregates (orders count excludes cancelled, total spent = delivered only); partial COD collection (refused today); `cost_price_snapshot` precision 14,4 (§3.4) vs rule 6; Theme B primary colour in the product-edit frame (coral in Figma, indigo in the build); `throttle:search-suggest` is keyed by IP but all shoppers arrive via the Next server.

### Progress — Media Library + Figma fixes (2026-11-12)

Pulled forward from Phase 7 (T-02) at the owner's request; design approved 2026-11-12 with **no video in v1** and a **10 MB** upload limit.

**Done, with passing tests** (1401 PHP; 153 admin Vitest; 207 storefront unit; 10 admin + 84 storefront Playwright; PHPStan, Pint, deptrac clean):
- **Media Library** — `media` + `media_folders` (code in `app/Domain/Catalog/Media`, so Catalog can reference it), expand-only `product_images.media_id` with an idempotent backfill (`toymart:media:backfill`), upload/replace/delete (409 `media-in-use`), bulk move/delete/zip, usage resolver, stable `/m/{id}/{name}` URL; replace keeps the media id, never the bytes path (supersedes A25 rule 3 wording). Admin screen `/store/media` and `MediaPickerModal` with "Choose from library" in the product images panel. Contract: `docs/api/media-library.md`.
- **Product form** — rich-text description (TipTap; sanitised server-side by `ProductDescription` with symfony/html-sanitizer, again on the storefront); Variants section always present, matrix decides the type on create; section tabs sticky with scroll margin (the Inventory tab looked inert). Nested-form bug fixed: confirming an image delete also saved the product.
- **Inventory page** — matched to Theme B `241:39494`: branch cards, Overstock tab, Other branches column, contextual row actions, low-stock nav badge, 3-branch demo seed through opening-balance movements.

**Owner decisions (2026-11-12):** the `Aa` (clear formatting) button is removed from the rich-text toolbar; a saved simple product stays unable to become variable (API refuses the type change). **Still open:** overstock = `available > reorder_point + 2 × reorder_quantity` (needs reorder_quantity > 0); media delete/bulk download limited to super_admin + manager; storage quota unset.

**Disabled pending later features:** Transfer stock / Transfer N, Create PO, product/QR embed. (AI write in the description toolbar: enabled 2026-11-17 by the product copy writer.)

### Progress — Phase 4 batch 6 (2026-11-12)

**Done, with passing tests** (1546 PHP; 171 admin Vitest; 240 storefront unit; PHPStan, Pint, deptrac, i18n lint clean):
- **P4-STO-11** — customer account: phone + SMS OTP (HMAC-stored code, 5-min expiry, 60 s cooldown, 5/hour, 5 wrong guesses burn it), `customer` Sanctum guard, guest cart merged on verify, account home, orders + detail (another customer's order is a 404), addresses, wishlist (`wishlist_items`), profile. Storefront keeps the token in the httpOnly `tm_account` cookie; every form works without JS. **2026-11-20 (owner):** passwords added — phone + password sign-in (default tab), register with name + password proved by a `register` code (409 `phone-already-registered` for an existing account), forgot password by a `password_reset` code, required "Set your password" after an SMS sign-in, `PUT /account/password` (`docs/api/account.md`).
- **P4-NOT-01/02/03, P4-I18N-03** — `Notification` domain: `SmsGateway`/`WhatsAppGateway` contracts, log/null drivers (SMS provider driver is an unverified skeleton that refuses to send), `notification_logs` with segments and cost, dead-letter after 3 tries with admin retry, preferences (security category cannot be opted out), DB templates EN + BN with server-measured segments (UCS-2 70/67, GSM-7 160/153), order emails in both locales, admin Automations + message log.
- **P4-ORD-06/07/08** — phone/manual orders through `PlaceOrder` (`source=phone`), `EditOrder` up to `processing` (reservation deltas in one ascending lock pass, cost snapshots kept, before/after audit without PII), bulk mark packed, invoice PDF via mPDF + Hind Siliguri (dompdf cannot shape Bangla). Courier booking disabled until Phase 6.
- **P4-CAT-10** — CSV/XLSX import (openspout) previewed row by row through the real FormRequests + actions inside rolled-back transactions, then committed; row/column error report; upsert by SKU; export with the list filters; BOM + formula guard.
- **P4-CAT-12** — reviews with verified purchase derived from a delivered `order_item_id` (Catalog → `DeliveredPurchases` contract implemented by Ordering), moderation queue, aggregates from approved reviews only, PDP reviews section, `reviews.moderate` permission.
- **P4-I18N-01/02** — `scripts/i18n/lint.mjs` (hardcoded JSX text and literal a11y props) and `check-keys.mjs` (en/bn key parity, placeholders, no Bengali digits) in CI; Bangla layout audit Playwright spec (14 screens + checkout flow, both locales, 390/1440); Phase 4 golden-path spec.
- Admin product form: the "Also list in" multi-category list is removed (owner, 2026-11-12); the Category select is the product's one category.

**Open / owner decisions:** SMS provider and WhatsApp Business account (all rates placeholders); TrustProxies so per-IP OTP limits mean something; order edit re-prices at today's price; packed orders not editable; risk not re-scored after edit; `reviews.moderate` for content_editor; export needs only `catalog.view`; import creates simple products only; reviewer display name "First L."; ~~unlisted account-order filters return 422 not 400~~ (closed — `AccountOrdersRequest` answers an unlisted parameter or unknown `group` with a 400 `bad-request`, AccountApiTest; re-verified 2026-11-29); account pages not yet in the Bangla layout spec; wishlist hearts on cards/PDP (done — wired in P5; optimistic toggle and save-after-sign-in added 2026-11-29, storefront branch `phase-10/wishlist-hearts`); Figma Bangla-frame comparison still owed. **Blocked:** P4-PAY-02/03/04 wait on the payment-gateway decision (Gate 1 decision 5).

### Progress — Phase 4 gap closure (2026-11-13, with Phase 5 batch 1)

**Done, with passing tests:**
- **P4-PAY-02/03/04 (SSLCommerz)** — built against the published v4 API and the official PHP library only (research §1.7 recommends it; the owner has **not** confirmed the gateway or opened a merchant account, Gate 1 decision 5). Driver: session, validation, query, refund, refund status; hand-authored fixtures, no network in tests. IPN: md5 `verify_sign` first, `webhook_receipts` idempotency, re-query for the authoritative amount/currency/status, mismatch → flag for review + order on hold, never paid. Expiry sweeper (every 5 min) re-queries first, then expires and cancels, releasing stock; retry never re-reserves. `payment_gateways` row seeded **inactive and unverified** — production offers no online payment until `toymart:payments:gateway sslcommerz --activate --verify --live`. Storefront online option (COD stays default), payment status/retry page; admin "Re-check with gateway".
- **Manual fulfilment** — `MarkOrderShipped` (consumes the reservation once: `sale_out` movements, ascending locks) and `MarkOrderDelivered` (COD payment paid, `OrderDelivered` → Finance recognises revenue/COGS; no cash until remittance), single and bulk, admin buttons. No `courier_charge` until Phase 6. Ordering now binds `OpenOrderReservations`, so nightly reconcile checks reserved vs open orders.
- Wishlist hearts on cards/PDP (no-JS form; PDP stays cached, filled state from a private uncached endpoint); account pages in the Bangla layout audit; trusted proxy (`TRUSTED_PROXIES`, default none, wildcards refused) with the shopper IP forwarded by the Next server — OTP per-IP cap 30/h; rule 16 400s on account orders and product reviews; `recommendation_source` carried cart line → order item (no rails send it yet); cart lines carry image + variant attributes; generated `StorefrontOrder` type.

**Open:** Gate 4 owner UAT on staging (needs owner infrastructure); production must set `TRUSTED_PROXIES`; payment window 30 min / 5 attempts are placeholders; ~~no gateway-fee ledger row~~ **done 2026-11-29** (`RecordGatewayFees`, booked once captured and delivered; the fee on a paid order cancelled before delivery is not booked, owner decision); no online receipt or settlement ledger rows; an unreadable SSLCommerz refund answer (timeout, bad reply, driver error) is now `processing`, never `failed`, so it cannot be paid twice (2026-11-29; staff still cannot settle a stuck gateway refund in the admin — owner decision); ~~no poller for SSLCommerz refund status~~ **done 2026-11-29** (`toymart:payments:refunds`; staff cannot yet settle a stuck `processing` refund, owner decision; SSLCommerz must confirm what `cancelled` means); ~~manual failed-delivery/return-to-shop not built~~ **done 2026-11-29** (`RecordReturnToOrigin`, `POST /orders/{order}/return-to-origin`, the courier-return path; order-detail "Returned to shop" dialog built from existing components — no Figma frame exists for it, still owed; ~~manual-dispatch returns book no return charge, owner question~~ — owner answered 2026-11-29, staff may type it: **built**, see Owner decisions (2026-11-29)); guest wishlist (spec §A22) — **API done 2026-11-29** (`GET`/`POST`/`DELETE /storefront/wishlist` on its own `X-Wishlist-Token`, merged at all four sign-ins, pruned hourly; `docs/api/wishlist.md`, GuestWishlistTest); **still open:** the storefront side (cookie, hearts for guests, first-save toast) and the owner's answer on the 60-day expiry; Figma comparison of the batch-6 admin screens and Bangla account screens still owed.

### Catalog (CAT)
| ID | Task | Size | Tests |
|---|---|---|---|
| P4-CAT-01 | Migrations: products, variants, attributes, attribute values, variant values, categories (nested set), brands, images, relations | L | tree integrity after move/delete; unique SKU and barcode |
| P4-CAT-02 | Models, relations, scopes, enums, policies | L | relation and scope coverage |
| P4-CAT-03 | `CreateProduct` / `UpdateProduct` actions generating the variant matrix from selected attribute values | L | simple product gets exactly one default variant; a 3×4 attribute matrix creates 12 variants; removing a value archives rather than deletes its variants |
| P4-CAT-04 | Admin product CRUD: tabbed form (General, Pricing, Variants, Inventory, Images, SEO, Related) | XL→split | Vitest on schemas; Playwright create-with-variants |
| P4-CAT-05 | `VariantMatrixEditor`: per-row price, cost, SKU, barcode, stock, status | L | bulk edit; validation per row |
| P4-CAT-06 | `ImageUploader`: drag-drop, reorder, per-image alt text (both languages), crop, variant assignment | L | reorder persists; alt text required before publish |
| P4-CAT-07 | Media pipeline: validate real MIME, re-encode through Intervention (strips EXIF), generate AVIF/WebP at defined widths, CDN URLs | L | a renamed `.php` upload is rejected; EXIF stripped; variants generated |
| P4-CAT-08 | Category tree admin: drag reorder, nesting, image, menu visibility | L | tree operations; menu cache invalidation |
| P4-CAT-09 | Brands, attributes and attribute values admin | M | CRUD + role tests |
| P4-CAT-10 | Bulk CSV/Excel import and export with a row-level error report | L | 1,000-row import; malformed rows reported, not silently skipped; Bangla names survive round-trip |
| P4-CAT-11 | Product duplication including variants, images and SEO | S | duplicate has new SKUs and slug |
| P4-CAT-12 | Review submission and moderation; `is_verified_purchase` derived from `order_item_id`; rating aggregates maintained | M | unverified review cannot claim verified status; aggregates recompute on approve/reject |
| P4-CAT-13 | Storefront catalog API: listings, filters (**age range, price, brand, category, gender, rating, availability**), sorting, cursor pagination, facet counts | L | unlisted filter returns 400; facet counts match results; age filter boundaries inclusive |
| P4-CAT-14 | Meilisearch: index schema, queued sync on save, nightly full reindex, Bangla + Banglish synonyms, typo tolerance, facets | L | a product is searchable within 5s of save; "gari"/"গাড়ি"/"car" return the same product; index-lag alert fires |

### Storefront (STO)
| ID | Task | Size | Tests |
|---|---|---|---|
| P4-STO-01 | Layout: header, mega menu, mobile bottom tab bar, footer, search bar | L | keyboard navigation of the mega menu; 320px reflow |
| P4-STO-02 | Home page from CMS blocks (static fallback until Phase 7) | L | Lighthouse budget; LCP image has `priority` |
| P4-STO-03 | Category and brand listing with filter sidebar / mobile bottom sheet, chips, sort | XL→split | filter state is URL-driven and shareable; back button restores it |
| P4-STO-04 | Search results and zero-results with suggestions | M | zero-results shows corrections and best sellers |
| P4-STO-05 | PDP: gallery with zoom, variant selector, price block, stock state, age indicator, trust strip, sticky add-to-cart, tabs | XL→split | CLS ≤ 0.05; out-of-stock variant disabled with a reason; price never reflows after load |
| P4-STO-06 | **`DeliveryEstimator` on the PDP** — district select returning the real charge and ETA before the cart | M | the quote equals the charge later applied at checkout (same code path) |
| P4-STO-07 | Related products, frequently bought together, recently viewed | M | no N+1; respects stock |
| P4-STO-08 | Cart page, line editing, coupon field, summary, empty state | L | quantity beyond stock blocked with a message |
| P4-STO-09 | Checkout: single page, three accordion sections, cascading address selects, COD default, sticky total, idempotent submit | XL→split | guest checkout; double-submit creates one order; price mismatch blocks with an explicit message |
| P4-STO-10 | Order confirmation, payment failure/retry, public tracking by number + phone | M | tracking requires both; wrong phone returns 404, not a hint |
| P4-STO-11 | Account: phone+OTP auth, dashboard, order history and detail, addresses, wishlist, profile | XL→split | OTP rate limited; a customer cannot read another's order |
| P4-STO-12 | 404, 500, maintenance, static page template | S | styled, with a route back into the catalog |

### Cart & Checkout engine (CRT)
| ID | Task | Size | Tests |
|---|---|---|---|
| P4-CRT-01 | `carts`/`cart_items` migrations; cart resolution by httpOnly token; merge on login | M | guest cart merges into the account cart without duplicating lines |
| P4-CRT-02 | Pricing pipeline: base → promotion (priority, stacking) → coupon → shipping → total, returning an itemised breakdown | L | stacking order; non-stackable stops the chain; breakdown sums to the total |
| P4-CRT-03 | Delivery-charge resolver per `DATABASE-DESIGN.md` §5.1 — **one implementation, used by both the estimator and checkout** | M | every zone; free-shipping threshold; weight surcharge; estimator and checkout agree |
| P4-CRT-04 | Coupon validation: window, minimum, total and per-customer limits keyed on phone, scope, exclusions | M | per-customer limit holds across guest checkouts on the same phone |
| P4-CRT-05 | Stock availability check and reservation helper | M | `available = on_hand - reserved`; reservation expiry releases |

### Orders (ORD)
| ID | Task | Size | Tests |
|---|---|---|---|
| P4-ORD-01 | Migrations: orders (3 status columns), order_items with `cost_price_snapshot`, order_events, order_financials | L | status enums; indexes present |
| P4-ORD-02 | `PlaceOrder` action — the full transaction in `DATABASE-DESIGN.md` §4.1 | XL→split | **concurrency test: 10 parallel checkouts against 5 units sell exactly 5** · cost snapshot written · reservation taken · events recorded |
| P4-ORD-03 | Order state machine with guarded transitions and emitted events | L | every invalid transition rejected; each valid one emits its event |
| P4-ORD-04 | Order board: status tabs with counts, filters, cursor pagination, bulk select | L | filters are URL-driven; counts match |
| P4-ORD-05 | Order detail: items, customer, addresses, payments, shipment, timeline, internal notes, risk panel | XL→split | role-based PII masking |
| P4-ORD-06 | Manual/phone order creation with product search, customer lookup by phone, address entry | L | creates an identical order shape to a web order with `source=phone` |
| P4-ORD-07 | Order edit after placement with stock and total recalculation and a full audit trail | L | editing adjusts reservations correctly; audit records before/after |
| P4-ORD-08 | Bulk processing: confirm, print invoices, mark packed, book courier | M | partial failure reports per-order results, never a silent all-or-nothing |
| P4-ORD-09 | Cancel and release-reservation flow with reason capture | M | coupon usage reversed; risk counters updated |
| P4-ORD-10 | Customer aggregate projection (orders count, total spent, AOV, first/last order) | M | rebuildable from orders; matches a recomputation |

### Payments & notifications (PAY / NOT)
| ID | Task | Size | Tests |
|---|---|---|---|
| P4-PAY-01 | `PaymentGateway` contract, `payments`/`refunds` migrations, COD driver | M | COD flows through the same status transitions as online |
| P4-PAY-02 | Online gateway driver for the recommended provider: initiate, verify, query | L | recorded-fixture integration tests for success, failure, timeout, malformed |
| P4-PAY-03 | Webhook endpoint: **verify signature → re-query provider for authoritative amount and status → then write**; `webhook_receipts` idempotency | L | invalid signature rejected before parsing; replay is a no-op; an amount mismatch does not mark the order paid |
| P4-PAY-04 | Payment failure, retry and expiry handling; reservation release on expiry | M | abandoned online payment releases stock |
| P4-NOT-01 | SMS driver + templates; `notification_logs` with per-message cost | M | failure dead-letters visibly; cost recorded |
| P4-NOT-02 | Email driver + templates (order placed, confirmed, shipped, delivered) | M | renders with Bangla names |
| P4-NOT-03 | Notification preferences and admin template editor | M | opt-out respected |
| P4-I18N-01 | Bangla + English strings wired for every MVP storefront surface from `docs/_design/05-content-and-assets-spec.md`; no hardcoded label survives the lint rule | L | every key resolves in both locales; a missing key fails CI rather than rendering the key |
| P4-I18N-02 | Bangla layout pass across every MVP screen at 390px and 1440px — string overflow, button widths, nav wrapping, `.lang-bn` line-height | L | no clipped or overflowing Bangla label on any screen; Playwright screenshots both locales |
| P4-I18N-03 | Bangla notification templates for SMS, email and WhatsApp, with per-template segment counts recorded so cost is visible | M | Bangla SMS segment count asserted (70 chars/segment, not 160); WhatsApp preferred for order updates, SMS for OTP |

**Phase 4 exit:** a real product can be added and bought COD on a real phone, the SMS arrives, stock reserves and releases correctly, both invariants hold, and the Playwright golden path passes. Then **Gate 4 — owner UAT**.

---

## 4. Phases 5–10 — Feature-level Plan

Expanded to task level at each phase start. Each feature below carries its own tests; the phase gates are in `DEVELOPMENT-ROADMAP.md`.

### Progress — Phase 5 batch 1 (2026-11-13)

**Done, with passing tests** (1914 PHP; 220 admin Vitest; 260 storefront unit; PHPStan, Pint, deptrac, i18n lint clean):
- **Purchasing** — suppliers, POs (draft → ordered → partially_received → received / cancelled / **closed_short**), receipts with landed costs (freight, customs, other) split by value/quantity/weight exact to the poisha, server quote endpoint, weighted-average cost per location on receipt (`ReceivePurchasedStock`), supplier payables and payments (`supplier_payment`, cash, not revenue). Third-party freight/customs → a **capitalised** expense (cash-out only, never a P&L line, since it is already in COGS via landed cost).
- **Inventory operations** — adjustment approval above a threshold (placeholder 20 units / ৳5,000; no self-approval), write-offs (damage, loss, theft, expiry → `inventory_write_off`), branch transfers with two-location ordered locks, nightly reconciliation (03:30 Dhaka, alerts, never auto-corrects), low/out-of-stock alerts and a 09:00 Dhaka digest.
- **Finance ledger** — `Ledger` contract, append-only `financial_transactions` idempotent on (source, type), revenue on delivery (not cash), manual "Record COD received" (gross amount; courier fee separate), receivables with aging, `order_financials` projection + `toymart:finance:verify` (01:30 Dhaka), expenses with categories, receipts, approval (no self-approval) and recurring generation, `daily_financial_summaries` rollup (01:00 Dhaka).
- **Reports** — P&L day/week/month/year with expense breakdown, profitability by product/category/recommendation source, inventory valuation (live and as-at), CSV exports.
- **Returns & refunds** — returns (request → receive/inspect → refund), resellable restock / damaged write-off at snapshot cost, server-computed refunds capped at captured, approval above ৳2,000, idempotent pay, ledger reversal (recognised on approval, cash on payment), manual COD refund methods, online refund through the gateway contract.

**Owner decisions:** report weeks Saturday–Friday; refund approval threshold ৳2,000; close POs short allowed; third-party freight/customs recorded as a capitalised expense; COD received recorded gross (2026-11-12/13).

**Open:** return window 7 vs 10 days (legal); stock-adjustment approval limits; self-approval for managers; gift/sample as marketing expense; capitalised freight expenses pending vs auto-approved; supplier VAT/AIT (0 today); ~~supplier payment reversal~~ (done 2026-11-29: reversal row + mirror cash-in ledger entry, reason required, audited, `finance.record_supplier_payments`); ~~`stock_levels.incoming` for open POs~~ (done 2026-11-29 as a read-time query over open PO lines, not a stored column — DATABASE-DESIGN §3.2; shown on the inventory overview and product variants); exchanges/store credit/open-box not built; customer-initiated returns; P&L PDF export; transfers have no in-transit state; staff mail English-only; who may mark shipped/delivered (orders.update + shipments.book today); the hand reconciliation of ten real orders required by the Phase 5 gate. Figma: most new screens are not drawn and were built from existing components; no screenshot comparison was possible (chrome-devtools not connected).

### Progress — sign-off preparation (2026-11-13)

- **Figma fidelity pass** (Playwright screenshots, since chrome-devtools was unavailable) on every screen built in batch 6 and Phase 5 batch 1, admin at 1440/768 and storefront at 1440/390 in both locales: orders board (rebuilt below 1024 px to the 768 frame), order detail header, message log, P&L, expenses, purchase orders + receive card, ledger/reports, returns, account pages, order timeline, wishlist hearts (with ring-burst), PDP reviews, checkout payment card. Theme B node ids recorded in `docs/_design/06-admin-feature-checklist.md` §6. Shared fix: default `w-full` / `text-start` on inputs, selects and table headers are now zero-specificity, so a screen's own width/alignment wins (it was hiding product names on the receive card). Remaining differences need backend or owner input and are listed per screen in the PR.
- **Horizon** had no `config/horizon.php`, so only the `default` queue would have run in staging/production (notifications, renditions, search sync, write-off ledger entries would have sat in Redis). Fixed with a supervisor per queue and a test that fails when any queue used in code lacks one.
- **Gate 4 kit:** `docs/ops/STAGING.md`, `docs/ops/UAT-GATE-4.md` (phone + admin script, pass/fail boxes, checked against the real screens), `scripts/staging/smoke.sh`. **The UAT itself is still owed** — it needs a staging host and the owner.
- **Phase 5 profit check kit:** `toymart:finance:order-breakdown` (order-side recomputation from source tables vs the ledger, CSV/XLSX, read-only, no PII), `docs/ops/PROFIT-RECONCILIATION.md` and a blank template. Ten-order rehearsal through the real checkout/admin flows agrees to the poisha. **The hand check of ten real orders is still owed.**

**Open:** ~~SSLCommerz gateway fee is not booked to the ledger~~ (done 2026-11-29, see the Phase 4 open list); "Owed back to a customer" (refunds approved but unpaid) has no endpoint; scheduled tasks from SYSTEM-ARCHITECTURE §7 not yet scheduled (search lag check, nightly reindex, sitemap, cart cleanup); Figma has no Bangla storefront frames; card heart size resolved as 32/40 per the Smart Junior Figma Product Card `9:146` (2026-11-29); money formatting drops trailing zeros app-wide.

**Phase 5 — Inventory & Operations (35d).** Stock levels and append-only ledger with locking · nightly reconciliation job with alerting · suppliers · purchase orders with partial receipt and landed-cost apportionment · weighted-average costing on receipt · stock adjustments with approval · damage and loss · low-stock alerts and reorder points · inventory valuation · stock-overview screens · financial ledger with the revenue/cash separation · expenses and categories · `order_financials` projection · product-, category- and order-wise profitability · P&L daily/weekly/monthly/yearly · supplier payments · returns and refunds with approval threshold, restocking, ledger reversal and gateway refund.

### Progress — Phase 8 batch 1 + Phase 7 follow-ups (2026-11-13)

**Done, with passing tests** (3304 PHP, 8 skipped; 379 admin Vitest; 426 storefront unit; storefront Playwright 130; PHPStan, Pint, deptrac, typecheck, i18n lint clean):
- **Reporting domain** (`app/Domain/Reporting`, own deptrac layer, read-only) — `Support\DateRange` on top of `Finance\Reports\ReportPeriod` (Dhaka days, Sat–Fri weeks, presets, previous-period comparison); every ledger figure reuses `ProfitAndLoss` / `Profitability` / `LedgerTotals`.
- **Dashboard** (B · 01 `241:29848`, 1024, 768) — `GET /admin/dashboard`: KPIs with deltas + sparklines (orders placed and AOV labelled *placed*; recognised revenue, gross/net profit, cash collected from the ledger; new vs returning; low stock), live status strip, placed-vs-recognised trend, category donut, best sellers, needs-attention queues, PII-free activity feed. Blocks hidden per permission come back `null`, never zero. Seeded month equals the ledger to the poisha. Index `orders(placed_at, status)`.
- **Customers** (B · 17 `241:40845`, B · 18 `241:41374`) — list with search (name / phone digits / order number), allowlisted filters and sorts, segment tiles; profile with masked PII without `customers.view_pii`, order history, LTV/AOV/delivery rate, risk kept separate, append-only `customer_notes`. **Customer analytics** at `/analytics/customers`: segments, LTV distribution, repeat rate, Dhaka-month acquisition cohorts with retention, top customers.
- **Sales analytics** at `/analytics/sales` (B · 24 `241:30584`, session-based parts replaced — no defensible session denominator): placed vs recognised trend, category/brand performance with gross profit, AOV, repeat rate, discount/promotion impact, payment-method and channel split, recommendation attribution, ledger reconciliation figure. CSV + XLSX exports (openspout, streamed, formula guard). **Scheduled report emails** (`report_schedules`, `/analytics/schedules`): daily / weekly (Sat) / monthly in Dhaka time, staff recipients checked against the report's permissions, per-recipient copy for their role, idempotent per (schedule, period) via UNIQUE runs, `toymart:reports:send-scheduled` every 15 min on the `reports` queue. No rollup added — measured (1-year report 15.8 s under heavy load; 30 days 2.5 s); add a short cache only when real volume needs it.
- **Invoicing** (N-13) — `invoices` with gap-free `INV-YY-NNNNNN` / `PINV-YY-NNNNNN` per Dhaka year (counter row locked, verified on MySQL under concurrency), issued on first print, immutable snapshot of company, recipient, lines, totals and amount in words; reprints render the snapshot; one mPDF template EN/BN for customer and supplier invoices; invoice list `/invoices`, invoice company details at `/settings/invoice`; bulk print reports per-order results. N-14 (VAT/Mushak) not built — needs an accountant.
- **Automations** — review request N days after delivery (default 3, quiet hours 21:00–09:00 Dhaka, marketing consent, once per order) and birthday messages (10:00 Dhaka, explicit `customer_message_consents`, once a year; 29 Feb → 28 Feb). `automation_sends` UNIQUE makes reruns no-ops. SMS + WhatsApp templates in the library (WhatsApp "not submitted", stays disabled).
- **Phase 7 follow-ups** — title separator is one value in `config/seo.php` served to the storefront; Content↔Seo cycle removed via `SeoMetaStore` contract; one SEO/slug write path; blog category/tag/author SEO panel + storefront overlay; `htmlLimitedBots` set to the Next 16 default bot list (no-JS e2e now sends a crawler UA); sanitiser keeps safe relative links; CMS block images registered as media usages (delete refused while used); marketing lookups no longer need `orders.create`, scope chips show names; scheduled search lag check (5 min), nightly reindex (04:30 Dhaka) and cart prune (10 min); "Owed back to a customer" endpoint + P&L cash-card row.

**Owner decisions (2026-11-13):** customer segment thresholds confirmed (VIP ≥ ৳15,000 LTV, at risk after 90 days, lapsed after 180); LTV excludes delivery charges; one phone mask everywhere (`017****5678`, `PhoneNumber::masked()`).

**Owner decisions open:** dashboard best sellers on placed orders vs donut on recognised revenue — same basis?; activity feed reads `order_events` until something writes `activity_log`; title separator " | " vs " · " and Bangla site name in server titles; review requests as marketing (opt-in) vs order update; invoice issued on first print (edits after issue need credit notes); company details/BIN/licence for invoices; LTV bucket edges; cart-prune grace (7 days) and reindex time.

**Open:** conversion rate (no consent-free session denominator); ~~XLSX for the older CSV-only reports~~ (closed — P&L, series, profitability, valuation and couriers already offered XLSX through `ReportSheets`/`Spreadsheet`; the last CSV-only download, the activity log `GET /audit/export`, now takes `format=xlsx` + `locale`, streamed through the same formula guard, with the admin Export menu — 2026-11-29; the inventory stock list's bulk bar now offers Export Excel beside Export CSV); credit notes; invoice logo not drawn; Bangla amount in words; birthday consent capture (storefront done — account profile switch + My kids card, verified 2026-11-29; admin screen not checked); ~~Bangla review SMS is 3 segments (short links would help)~~ (built 2026-11-29, **off until the owner registers a domain and sets `NOTIFICATION_SHORT_LINK_BASE`**: the review SMS then drops from 3 segments to 2. Until then SMS carry full URLs, and the Bangla placed/confirmed/shipped SMS go from 2 to 3 because their old `tmbd.co` link was dead. Inbox tracking replies now send the full `/track?number=` link, and order emails and the invoice QR use `?number=` too — `docs/api/short-links.md`); manual resend of a failed scheduled report; ~~`OrderNumberGenerator` may share the first-of-year counter-row deadlock~~ (closed in P9 — `prepare()` creates the row before the transaction, `next()` locks first; OrderNumberRaceTest, the parallel case MySQL-only); ~~SSLCommerz gateway fee still not booked~~ (done 2026-11-29); no Figma frames for customer analytics, invoice list, schedules, automation schedule panel; dashboard Figma differences listed in the PR (KPI row 2, Export button, inbox items).

### Progress — Phase 10: Unfinished orders (2026-12-13) — built

Figma B · 02b Unfinished orders `789:76264` (page 07, section `789:76263`), then built: checkouts that
left a phone and were never placed, for staff to call — Orders › Unfinished. Derived list
(`Ordering\Queries\UnfinishedOrders`, idle 30 min, 7-day window — placeholders), insert-only call log
`cart_follow_ups`, four endpoints, and "Create order" prefilling the composer from the cart; placing it
closes the cart (`source_cart_id`, 409 when already closed). Nothing messages the customer.
`docs/api/unfinished-orders.md`; UnfinishedOrdersTest, unfinished.test.tsx.

**Not built:** the design's "Reached" column (carts do not record the checkout step); call assignment and a
call-back reminder. **Owner decisions open:** the idle time and window.

### Owner decisions (2026-11-29)

- **Supplier payment reversal:** the current permission stays. Anyone with `finance.record_supplier_payments` (owner, accountant) may reverse, including the person who recorded it.
- **Reorder suggestions subtract stock already on open purchase orders.** **Built 2026-11-29.** A purchase-order suggestion (`order_quantity` on stock rows, the bulk-bar quote and the stock export) is net of units on open POs (`ordered` / `partially_received`) to the same location: 0 when they cover the need, else `max(0, max(need, reorder quantity) − incoming)`. The admin shows "N already on order" in place of Create PO, and the bulk bar leaves covered lines out of its PO and says so. `need`, transfer suggestions, `available`, the stock state and sellable stock are unchanged — a PO unit is not on the shelf. The AI restock forecast already subtracted open PO units (store-wide) and is unchanged. Inventory reads incoming through its own `IncomingPurchases` contract (Purchasing implements it; deptrac). `docs/api/inventory.md` "Replenishment"; ReplenishmentIncomingTest.
  Confirmed by the owner the same day: the row menu keeps "Create purchase order" when open orders cover the shortfall (an extra order on purpose), and the suggestion may be smaller than the usual reorder amount (no supplier minimum applied).
- **Staff may type a courier's return charge** when a parcel shipped outside the system comes back. **Built 2026-11-29.** `POST /orders/{order}/return-to-origin` takes an optional `return_charge` (0–5000.00). With no shipment, a charge above zero is booked once as `courier_return_charge` (out, recognised, cash — the courier-return entry, shared code) under the order-scoped source `order_courier_return`; zero or absent books nothing. With a courier shipment whose rate card sets a return charge, a typed value is a 422 (the rate card wins; fix it there); a rate card with no return charge takes the typed one. The typed figure and who typed it are on the timeline row (`entered_return_charge`). Admin: "Courier's return charge" in the Returned-to-shop dialog, only when the order's `accepts_return_charge` is true. `docs/api/orders.md`, DATABASE-DESIGN §4.4; ReturnToOriginTest, fulfilment.test.tsx.
- **Failed-delivery reasons** stay as built: customer refused, unreachable, wrong address, cancelled at the door, damaged, other. Bangla copy still needs a native-speaker check.
- **Guest wishlists** expire 60 days after the last save or remove.
- **ffmpeg on the server:** yes. Set `INBOX_FFMPEG_PATH` (e.g. `/usr/bin/ffmpeg`) in production; `ops/provision/provision.sh` installs it on a VPS. On Hostinger, check that the plan provides it.
- **SMS short domain:** yes. Which domain, and when it is registered, is still open; until then `NOTIFICATION_SHORT_LINK_BASE` stays unset and SMS carry full links.
- Earlier the same day: customers' inbox files kept 90 days; Cloudflare R2 for them; the microphone allowed on the admin only.

### Progress — Phase 10: Inbox free replies, F1 saved replies (2026-11-29) — built

AiPraktor's inbox, read with Playwright, is analysed against ours in `docs/_design/10-inbox-free-replies.md`. Its "free" bot is a rule layer before a paid AI, and the doc plans the same layer here as F0–F10 (≈ 31 dev-days). F1–F5 make a zero-token chatbot.

**F1 built:** saved replies with `/` in the composer. Figma B · 48 / B · 49 were drawn first.
- Shared or private.
- Blanks filled on the server: shop, delivery rate card, latest order. No price blank (rule 1).
- Product-card messages.
- Archive / restore.
- Permission `inbox.manage_saved_replies`.
- API: `docs/api/inbox.md` › Saved replies.
- Tests: Pest `SavedRepliesTest` (15), Vitest `savedReplies.test.tsx` (6), E2E `saved-replies.spec.ts`.

**F2 built (2026-11-29):** free automatic answers. A shared reply with "Answer automatically" on answers a matching customer burst before the AI is asked: no AI call, and it works with the AI off.
- Matching: exact lines plus word rules. The matcher ignores spacing, punctuation, case, Bangla digits and greetings.
- Guards: the window, the chat's automation switch, staff pause, the hourly limit, every blank filled, no half answers, no repeat within 10 minutes.
- The list page has a free-answer tester; the thread shows a green "sent automatically · free" bubble.
- Figma B · 48 Auto / B · 49 detail.
- Tests: Pest `FreeRepliesTest` (17), Vitest (+4), E2E.

**F3–F10 built (2026-11-29):** welcome, learning loop, views and keyboard, follow-ups, analytics (F3/F4/F5/F8/F10); F0 Meta policy findings (`docs/_research/meta-messaging-policy-2026.md`); Instagram DMs (F7), Facebook Page comments (F6) and broadcasts to recent chatters (F9). F6/F7/F9 are coded against fixtures — the Meta app and App Review (`pages_read_user_content`, `pages_manage_engagement`, Instagram messaging) are still needed before they work live. Details: `docs/_design/10-inbox-free-replies.md` §9–18.

**Next:** F1b (media and voice notes in saved replies).

### Progress — Phase 10: Smart Junior inner pages, Figma first (2026-11-25) — coded

The storefront pages with no Smart Junior frame are designed first, then coded (owner's choice). Spec, numbering and build record: `docs/_design/08-sj-inner/` (00-shared.md §5–§8).

- **Specs:** 5 parallel agents wrote the specs. A single Figma writer then built the frames on page `34:5658`, sequentially, in phases A–D.
- **Phase A, shared pieces:** danger and warning tokens, 8 icons and 16 components.
- **Frames 07–31**, all screenshot-checked and overlap-audited:
  - sign in and account
  - track, payment and system pages
  - blog and guides
  - search, brands, categories, CMS pages, About, Contact and delivery charge
- **Owner decisions:**
  - Order prefix `SJB`. The code switch is a separate task.
  - Payment and courier brand names stay in English in Bangla.
  - Unconfirmed business values are marked placeholders.
  - Footer Concept E ("Simple playground", animated, CSS-only) is live on every Vivid screen.
- **Figma rule 17** added: never clip structural containers.
- **Code bugs found** (fix when coding): the 500 page shows the sample hotline; order detail never shows "Pay now"; the brands index ignores `logo_url`.
- **Coded (2026-11-25, owner: "implement the code, all pages"):** frames 07–31 and the Concept E footer in the storefront repo, by 1 primitives agent, 1 footer agent and 6 page agents with strict file scopes. Bugs B1–B3 fixed; open questions coded at the spec defaults. Record and deviations: `07-smart-junior-storefront.md` §16.5.
- **Next:** owner review in the browser; the SJB order-prefix switch; the open questions still marked in 00-shared §4.

### Progress — Phase 10: storefront recommendations (2026-11-25, 5 parallel agents)

PRD §3.1a X-01…X-11, rules 25b–25d. Brief: `docs/_handoff/briefs/brief-p10-recommendations.md`. Contract: `docs/api/recommendations.md`.

- **Resolver** (`app/Domain/Catalog/Recommendations`):
  - Upsell ≤ 2 with a server `price_delta`, cross-sell ≤ 4, age progression ≤ 4, and one frequently-bought-together block (`items[0]` is this product, each item with `variant_id` and `unit_price`, plus `bundle_total`).
  - Guardrails on read: live, online channel, in stock, never self, upsell must cost more. A product appears in one block only (upsell > fbt > cross-sell > age progression).
  - `related` leaves out anything already recommended.
  - The product page's query count stays the same however many relations a product has.
- **Read endpoints:** `GET /storefront/cart/recommendations` (≤ 8, cross-sell only) and `GET /storefront/orders/{number}/recommendations` (≤ 4, the order endpoint's own access check).
- **Data:**
  - `recommendation_events`: append-only, no FKs. Written by a queued job from `POST /storefront/recommendation-events` (202; `purchased` is refused from clients). The server writes `purchased` per order line with a `recommendation_source`, on OrderPlaced.
  - `product_copurchases`: a projection over 180 days of non-cancelled orders. `toymart:catalog:copurchases` runs nightly at 03:30 Dhaka, and a rebuild purges the `products` tag (`ProductCopurchasesRebuilt`). Frequently bought together needs `catalog.fbt_min_orders` = 3.
- **Admin:**
  - The Sales analytics recommendation table gains seen, clicked, CTR, added to cart and add-to-cart rate. All are null ("no data yet") until tracking has data, never a pretend zero. The rates are per impression. They are also in the export.
  - Product form relations: a picker with thumbnail, SKU and price; an editable reason note; and a translated upsell price error that names both prices.
- **Storefront:**
  - PDP: Upgrade to, Frequently bought together (a no-JS "Add all" form), Goes well with, Next stage.
  - A cart cross-sell rail and an order-confirmation rail.
  - Tracking: a beacon batch to a route handler with an httpOnly `tm_rsid` session cookie. The bearer is the customer's own token when signed in.
  - Design deviations: `docs/_design/07-smart-junior-storefront.md` §16.4.
- **Checks:**
  - Pest 5356 passed (15 skipped). Pint, PHPStan and deptrac clean.
  - Admin Vitest 823/823. Admin and storefront i18n clean.
  - Storefront unit tests 748 + 15. Storefront e2e: `recommendations`, `pdp-recommendations`, `product`, `performance-budgets`, `accessibility` and `layout` pass.
  - JS: PDP 216.6/224 KB, cart 175.0/210 KB.
- **Open:**
  - "Next stage" uses the category only, because there is no skill taxonomy in code.
  - `price_delta` ignores flash prices.
  - `purchased` events carry no source product (cart lines keep only the placement).
  - `add_to_cart` events count form submits, and none are sent without JS.
  - "Add all" stops at the first refusal and keeps the lines already added.
  - The order rail shares the `order-lookup` limit.
  - The Bangla copy needs review.

### Progress — Phase 10: bKash Tokenized Checkout driver (2026-11-28) — built, unverified

A third online driver, **bKash Tokenized Checkout without agreement**, behind the same `PaymentGateway` seam — no order code touched (rule 5). **Gate 1 decision 5 (which gateway) is still the owner's**; this does not pick bKash, it makes it switchable. No merchant account exists, so there are **no sandbox keys** and nothing has run against bKash: built from the published pages only (`docs/_research/bkash-api.md`, every undocumented point listed), tested on hand-authored fixtures, row seeded inactive / unverified / sandbox (the rule 33a pattern).
- **Done:** `BkashGateway` (create, execute, query, refund v2 + refund-status fallback, Check connection by grant token — safe in live too), `BkashTokenStore` (id_token cached encrypted, renewed at minute 50, at most two refreshes an hour, renewal under a lock), `BkashCredentials` (four keys per mode; live needs the unpublished `BKASH_LIVE_BASE_URL`). `HandleBkashCallback` + `POST /storefront/payments/bkash/return` (Idempotency-Key — it captures): ours? → receipt → **query → execute only on `success` while still `Initiated` → query again → apply only the query**; a mismatch is flagged and the order held. `payment_gateways` row `bkash` (migration `2026_12_17_100000`). Settings API manages bKash (all four keys write-only, "••••1234" hints, audited by field name); Integrations hub shows it as not connected / test mode. Admin: third tile and panel on Integrations › Payments, EN + BN strings. Docs: `docs/api/checkout.md` (bKash section), SYSTEM-ARCHITECTURE (third driver), DATABASE-DESIGN (as built).
- **Checks:** Pest full suite 5435 passed (15 skipped), including the new `tests/Feature/Payment/Bkash` (flow 14, driver 12, settings + role matrix for the `bkash` code). Pint, PHPStan and deptrac clean. `npm run typecheck` clean; admin i18n lint clean; payments + integrations Vitest 18/18. Full Vitest 817/830 on a loaded machine: 13 timeouts in finance, catalog, purchasing, couriers, booking and staff files this branch does not touch; rerun alone they pass (two needed `--testTimeout=20000`). Nothing has run against bKash's real sandbox.
- **Open:**
  - **Ledger:** a captured bKash payment writes `payments` only, like SSLCommerz and PayStation — no online gateway books a cash movement yet (`docs/api/checkout.md` "Not done"), and none recognises revenue (rule 10). Booking online receipts is a cross-gateway Finance task, not done here (the fee booking built 2026-11-29 covers any driver that reports a fee; bKash does not).
  - **Fee:** bKash publishes no PGW rate; `serviceFee` from the query is kept in the payload, not booked.
  - **Unverified API details** (`bkash-api.md` "Not documented"): `Authorization` bare token vs `Bearer` (`BKASH_AUTHORIZATION_SCHEME`, default `plain`); callback `signature` verification; `callbackURL` with a query string; statuses beyond `Initiated` / `Completed`; the shape of a token-expired answer (treated as HTTP 401).
  - **No IPN listener** (bKash's SNS signature scheme is undocumented; bKash support provisions the URL). The sweeper's query is the safety net for a lost callback.
  - A retry supersedes an open bKash attempt and opens a new paymentId (like PayStation): `StartOnlinePayment` resumes only via SSLCommerz's `GatewayPageURL` payload key. Safe — bKash takes no money without our Execute — but a generic "resume URL" on `GatewayResult` would be tidier.
  - No bKash logo: a neutral wallet icon until an approved mark is in Figma (and bKash's brand terms are read). Figma frame for the bKash panel not drawn.
  - Bangla copy needs native-speaker review.
- **Storefront needs (its own repo, deploy after this API is live):** offer `bkash` when `GET /payment-methods` lists it; a route handler at `/api/payments/bkash/{number}/success` (bKash appends `?paymentID=&status=&signature=`; **read `status`, not the path segment**; no `?locale=` arrives — use the locale cookie or default Bangla) that forwards `{order_number, payment_id, status, signature}` to `POST /payments/bkash/return` server-side with a fresh `Idempotency-Key`, then redirects to the order's payment page; show a "checking your payment" state when the answer says `deferred: true`. Run `npm run sync:storefront` for the regenerated api-types.
- **Owner decisions open:** Gate 1 decision 5 (gateway: SSLCommerz, PayStation, bKash or none at launch); open a bKash merchant account (needed for sandbox keys and the live base URL); whether bKash's fee is acceptable once quoted; whether to ask bKash to provision the IPN.

### Progress — Phase 10: online payment gateways, sandbox or live (2026-11-19, owner request) — in progress

The owner asked for two online gateways, **SSLCommerz and PayStation**, each in sandbox or live mode switched from the admin.
- **Done:** `PaymentMethod::Paystation` and its `payment_gateways` row (inactive, unverified, sandbox); per-mode credentials (`GatewayCredentials`, env fallback sandbox-only); `ChecksConnection` contract. Integrations hub lists COD, SSLCommerz, PayStation, bKash, Nagad, judged on the current mode (new note codes `live`, `live_unverified`; `unverified_payment_blocked` retired), `settings_path` `/integrations/payments`. `toymart:payments:gateway` shows the mode and refuses `--live` without a complete live key set. `toymart:launch:check` holds every active gateway (PayStation included) to live + verified + live keys, and fails an active row with no driver.
- **In progress:** PayStation driver, checkout and webhooks; admin settings API `GET/PUT /settings/payment-gateways[/{code}]` + `POST …/{code}/check`; SSLCommerz credentials read per mode.
- **Not started:** Integrations › Payments admin screen and its Figma frame; admin i18n for the new hub note codes.

### Progress — Phase 10: Purchasing, Profit & loss, Finance pages, owner capital, layout and money format (2026-11-16, owner requests)

**Done, with passing tests.** Full counts are in the PR. Figma premium pass `366:65205`: Purchasing group `414:70076` (list `414:70079`, PO `415:70452`, receive drawer `416:70736`, new PO `417:71096`); Profit & loss `378:69156`; Finance group `422:71411` (13 frames, ids in `docs/_design/06-admin-feature-checklist.md`).
- **Purchasing:** one job per screen. List with KPIs (`GET /purchases/summary`), search, supplier filter, All/Draft/Waiting/Partly received/Received/Closed tabs, progress and still-to-pay. The PO page has a stepper and one primary action. Receiving happens in a drawer (`ReceiveDrawer`). The new-PO form is products-first, with `POST /purchases/quote` totals, Place order and Save as draft. Owner decision: **a PO's order total stays the goods ordered**; freight/customs/other at receipt show as their own lines, and "what you owe" adds them only when the supplier charged them (no stored row rewritten; supplier invoices issued from now on follow; issued ones keep their snapshot).
- **Profit & loss premium:** KPI row, revenue → net profit journey, five plain-English blocks, tie-up card. New API fields are ledger-reconciled. Owner decision: **without `catalog.view_cost`, cost of goods, gross profit/margin and every subtotal it can be backed out of are withheld server-side** — on screen, in the series and in exports.
- **Finance pages premium:** Expenses (drawer), categories, Ledger (order numbers), COD settlements list (status/provider filters, `meta.disputed_count`) and a new detail page, Daily reports, Profitability; a shared Finance tab row.
- **Owner capital ("New investment"):** `capital_holders` (role owner/partner) and insert-only `capital_entries`; ledger types `owner_capital_in`/`owner_drawing` (cash, never revenue — P&L unchanged, proven by test); reversal by a mirrored entry; `finance.manage_capital` (owner decision: managers keep it by default; **no limit on drawings**). Finance › Capital page and dialogs.
- **Owner style decisions:** no coloured left edges anywhere (spec rule 4a; Figma swept); **pages fill the width at every size** (rule 4b; `e2e/admin-a11y/wide.spec.ts` checks all 112 admin routes at 1920); **lakh grouping for taka across the admin and invoice PDFs** (`lib/money.ts`, `Formatter::lakhMoney`; exports stay plain numbers; storefront unchanged).

**Owner decisions open:** native-speaker review of all new Bangla; whether scheduled P&L emails should apply the cost-permission rule per recipient; whether the capital summary cards should follow the period filter; expense description required or optional (optional kept); a total net margin on Daily reports (needs a series addition); old favicon cleanup; XLSX money cells still display `#,##0.00` (Excel has no simple lakh format).

### Progress — Phase 10: Store settings premium pass, Site & branding, branch mode (2026-11-16, owner requests)

**Done, with passing tests.** Full counts are in the PR. Figma: premium pass `366:65205`, Store settings `390:69035` / `396:69446`, Branch setup & switcher group `410:69594`.
- **Store settings layout** (B · 38 Premium): the section nav is a card with icons and a "New" badge. Every section saves through one shared sticky save bar (owner: "use the save bar in every section"), with a change summary, Discard, and a shared leave-without-saving prompt. Dialogs keep their own buttons.
- **Site & branding** (`GET/PUT /settings/branding`, `StoreBranding`):
  - Fields: store name, tagline and description in EN and BN; logo (the same row as the invoice logo); dark logo; icon; share image. Each image's shape and size is checked server-side.
  - Saving the icon queues `RenderStoreFavicons`, which writes PNG favicons at 32/180/192/512.
  - `GET /storefront/store-info` gains the branding fields (additive).
  - On the storefront: site name, description and icons in the metadata; the share image as the default og:image on every page; the uploaded logo in the header.
- **Branch mode** (`GET/PUT /settings/branch-mode`, `store.multi_branch`):
  - Single shop means exactly one active location. While single, adding a location or switching one back on is refused (`single-branch-mode`). Switching to single is refused while other locations are active (`branch-mode-blocked`, with blockers and their units). An unset mode follows the data.
  - Single mode hides every multi-branch control (transfers, branch cards, branch pickers) and the sidebar branch block.
- **Working branch:**
  - In multi mode, the sidebar switcher sets a per-device working branch (localStorage).
  - It is only the default branch for the POS drawer, new purchase orders and Inventory (adjustments and transfers follow Inventory's selection). It never filters data.
  - Every staff member gets the branch list from `/auth/me.branches`, with no addresses.

**Owner decisions open:** native-speaker review of the new Bangla strings; whether old favicon files are ever cleaned up; no static storefront favicon before the first icon upload; `logo_dark` has no storefront surface yet; the media host must be listed in `MEDIA_ORIGINS` in production.

### Progress — Phase 10: Inbox live updates over Laravel Reverb (2026-11-28)

**Owner request (2026-11-28):** make the Inbox real-time. New messages and changes appear at once instead of on the 15–60 s polling timer.

**Done, with passing tests** (`docs/api/inbox.md` › Live updates):
- `laravel/reverb` on the server; `laravel-echo` and `pusher-js` in the admin, loaded lazily.
- `InboxConversationChanged` is raised by the Conversation and ConversationMessage model hooks.
  - Its payload is `{conversation_id}` only, after commit, on the `notify` queue, on the private `inbox` channel.
  - Nothing is queued while broadcasting is `null` or `log`.
- `POST /api/v1/admin/broadcasting/auth` sits inside the admin session group, with a channel allowlist. The channel is authorised by inbox.view, with a role-matrix test.
- The admin refetches the lists, badge and open thread on a push, coalesced. It resyncs after a reconnect.
- While live, polls slow to 5 minutes; when the socket is off or down, polling is unchanged.
- The admin CSP allows the Reverb origin only while broadcasting is Reverb. Reverb allows only `APP_URL`'s host by default.

**Open:**
- Production needs a supervised `reverb:start` process behind the TLS proxy (a `wss://` host). That is an owner infrastructure decision, together with staging.
- With more than one app server, Reverb needs `REVERB_SCALING_ENABLED=true` over Redis.
- No "live" indicator on the Inbox screen. No Figma frame for one.
- Other screens (orders, shipments board) still poll. The same signal pattern extends to them.

### Progress — Phase 10: Inbox channels, modelled on SSFlows (2026-11-20)

**Owner decisions of 2026-11-20 (accepted):**
- Connect channels "exactly like SSFlows", built on the existing inbox, not as a SaaS (no plans, page approval or AI agent switch). Designed first in Figma (section `623:50926`).
- WhatsApp: a guided paste-the-keys setup, because Embedded Signup and Business-app coexistence are for Meta Tech Providers only.
- Facebook Page: a real "Continue with Facebook" on Toy Mart's own Meta app, with paste-the-keys as the fallback.

**Done, with passing tests** (`docs/api/inbox.md` › Inbox › Channels):
- Inbox submenu: Chats · Facebook Page · WhatsApp (the channel links need settings.manage_integrations).
- Facebook Page screen: Continue with Facebook (Meta's manual login flow — no SDK, CSP unchanged), Page chooser, connected card with reply switch, counts, Test connection, Reconnect Page, Keys & webhook, Disconnect; 7-day HUMAN_AGENT switch; webhook card.
- WhatsApp screen: four-step guide drawer saving each step, verify token made in the browser, Test connection before replies switch on; connected card with quality, templates link and Disconnect (never deregisters the number).
- Reconnect needed: from a failed test (`meta_190`, new `not_subscribed` check on Messenger) or a reply refused with error 190.
- Keys form gains Meta App ID and Login configuration ID, and shows the OAuth redirect URI.
- AI provider cards in Figma now use the real logos (`logo/claude`, `logo/openai`, `logo/gemini` in `BrandLogo`).

**Not confirmed / open:**
- Whether customer chats (people with no role on the Meta app) arrive before App Review — test with such an account once the app exists; plan App Review + Business Verification as the fallback.
- Whether the Meta app must be Live; whether the manual dialog honours `config_id` like the JS SDK.
- Native-speaker review of the new Bangla strings.

### Progress — Phase 10 batch 5: shipments board, booking queue, metro districts, inbox badge and keys (2026-11-15, 4 parallel agents)

**Owner decisions of 2026-11-15 (accepted):**
- A metro district covers the whole district.
- The inbox gets an unread badge.
- Admin a11y is a required check. Branch protection is now on for `main`: all 5 CI jobs are required, no review is required, and admins can override.
- The screen-reader checklist is for a person to run.

**Done, with passing tests.** Full counts are in the PR.
- **Shipments & tracking** (Figma B · 08, `/shipments`, the last sidebar placeholder): `docs/api/shipments-board.md`.
  - Board: allowlisted filters and tab counts mapped onto the shipment statuses.
  - Stat tiles, all from real data:
    - in transit with COD on the road;
    - submitted with no ID, with its oldest age and a chase flag after 6 h;
    - success % = delivered ÷ (delivered + returned) on Dhaka dates;
    - average days to deliver, split by zone.
  - Detail timeline with source chips, delivery issues for the last 30 days, and a success-by-courier chart.
  - Not shown because nothing records them: Sync now (no endpoint), refusal reasons, who did a manual step, and batch ids.
- **Courier booking queue** (B · 07, `/shipments/booking`): `docs/api/booking-queue.md`.
  - Tabs: ready to ship (packed, no open shipment), submitted, booked today, failed, and unmapped areas.
  - Courier cards show trust, bookings, webhook health, and a stored balance only when one exists.
  - Per-row block reasons follow `BookingPreflight`.
  - Bulk booking goes through `POST /shipments/bulk`, one Idempotency-Key per courier. Staff must acknowledge rule 24d before sending.
- **Metro district = whole district:**
  - In `zoneFor` the order is: not-serviced, then metro district, then upazila flags, then suburb district.
  - The five Dhaka-district upazilas (Savar, Dhamrai, Keraniganj, Nawabganj, Dohar) move from suburb ৳100 to metro ৳70, 1–2 days.
  - The address form still asks for the upazila.
- **Inbox unread badge:**
  - `GET /inbox/unread-count` counts open conversations that are unread or waiting on a staff reply.
  - The sidebar badge polls every 60 s, refreshes on focus, and is refreshed by every inbox action.
- **Inbox channel keys:**
  - `GET/PUT /settings/inbox-channels` stores the WhatsApp Cloud and Messenger ids and secrets, encrypted, with last-4 hints. Changes are audited.
  - The keys are used by the drivers and the webhook signature check.
  - Callback URLs are ready to copy into Meta. Channels are never marked verified.

**Owner decisions of 2026-11-15, later (accepted; built on `phase-10/owner-decisions`):**
- Shipments: the In transit and Submitted tiles follow the chosen date range — they count the range's cohort (handed over in it), like the board (done; `docs/api/shipments-board.md`).
- Booking queue (done; `docs/api/booking-queue.md`):
  - confirmed and processing orders are in Ready to ship alongside packed ones — the statuses `BookingPreflight` already accepts; "ready since" falls back to confirmation and the row says "not packed yet";
  - areas with several mapped courier zones are listed under Unmapped with `reason: ambiguous` (bulk cannot choose; the drawer can);
  - `BookingPreflight` refuses a parcel with a 0 g line as `missing_weight`, before any courier call;
  - courier balances are **not** read; the cards keep showing a stored balance only when one exists.
- Inbox badge: counts every open conversation that is unread **or** waiting on a staff reply — what `GET /inbox/unread-count` already does (done).

**Owner decisions open:**
- Shipments:
  - a Sync now endpoint;
  - the failed-attempt definition;
  - the 6 h chase threshold.
- Rural Dhaka upazilas at the metro price: the owner does not know yet (2026-11-15). Until decided, the shipped rule stands — the whole Dhaka district, rural upazilas included, is metro (৳70). Needs the courier rate cards (Gate 5 §5 item 8) to settle.

### Progress — Phase 10 batch 4: POS, unified inbox, delivery areas, admin a11y in CI (2026-11-15, 4 parallel agents)

Owner decisions of 2026-11-15:
- POS and Inbox are in v1. (2026-11-17: AI reply drafts added — see AI for growth.)
- Editors for the seed-only delivery settings.
- Admin axe in CI.
- A screen-reader pass.
- The real hotline is not shown on 500 pages, and the footer gets no address or opening hours.
- The switch's off-track contrast stays as is.

**Done, with passing tests.** Full counts are in the PR.
- **POS register** (Figma B · 33, `/pos`, new `App\Domain\Pos`): `docs/api/pos.md` and DATABASE-DESIGN §11.
  - **Drawer sessions:** one open drawer per register and per cashier. Closing is a counted close, recording expected, counted and over/short.
  - **Charging a sale:** one idempotent Action creates a `source = pos` order at the branch and moves it to delivered, so Finance recognises revenue and COGS. It deducts stock at that branch under ordered locks.
  - **Tenders:** split, as manual drivers (cash, bKash, Nagad, card, each with a reference). Change is computed on the server.
  - **Cash side:** each tender becomes a ledger `pos_receipt` row (new `LedgerEntryType::PosReceipt`): a cash movement, never revenue.
  - **Also:** hold/resume, a printable receipt, and permissions `pos.use` (super_admin, manager, order_operator) and `pos.manage`.
  - **Not built:** loyalty (no system exists). The WhatsApp receipt is disabled.
  - **Due / baki** (owner decision 2026-11-15, CLAUDE.md rule 33c): a `due` tender (new `DueTender` driver, `CounterTender` enum — `payments.method` never holds `due`) leaves the unpaid part on the order's `due_total`; the order is still delivered and its revenue recognised; no payment and no cash for that part. Needs `pos.sell_on_due` (super_admin, manager), a known customer (phone + name, never the walk-in row) and the per-customer limit (`checkout.pos_due_limit`, ৳5,000 placeholder), re-checked under the customer row lock with a locking read (MySQL race test). Collected later on an open drawer (`POST /pos/sessions/{session}/due-collections[/quote]`, Idempotency-Key): FIFO over the customer's oldest POS orders, one real payment per slice, cash change server-side, booked as `pos_receipt` after commit; drawer totals count collected cash in the drawer that took it and never a sale's due. New tables `pos_due_collections`, `pos_due_collection_allocations`; `pos_sales.due_amount`.
  - **Held sales (F8) and Customer (F9) screens' API:** `DELETE /pos/holds/{hold}` (discard once, open drawer only; `discarded_at`/`discarded_by`) and `GET /pos/customers/search?q=` (name or phone digits, ≤ 8, never the walk-in, with open due).
  - **Open:** POS due is not in Finance's COD receivables card (that card is COD-only by design); it lives in `orders.due_total` of delivered POS orders. No per-customer limit override and no admin screen to edit the store limit yet.
- **Unified inbox** (B · 22, `/inbox`, new `App\Domain\Inbox`): `docs/api/inbox.md` and DATABASE-DESIGN §10.
  - **Channels:** WhatsApp Cloud and Messenger drivers built against Meta's published APIs. Signatures are verified before parsing; the body is stored, then ingested by a queued job. The Meta channels are unverified with no account. Live chat (2026-11-29) is our own channel: visitor endpoints called by the storefront server, polling, origin allowlist and per-session/IP limits (`docs/api/live-chat.md`).
  - **Rules:** the 24-hour window is enforced in the API and the job. Notes are never sent. Phones are masked without `customers.view_pii`.
  - **Screen:** assignment, resolve, and quick actions (product card, tracking link, create order from chat, which now prefills the composer).
  - **Integrations hub:** shows the Meta channels as not connected or test mode, and live chat as live or switched off (linking to Integrations › Live chat, B · 56).
  - **Live chat admin (2026-11-29):** Integrations › Live chat settings (B · 56) and the Inbox VISITOR panel, visitor typing and "visitor left" (B · 57). Bubble position, colour, desktop label and custom quick questions are drawn but have no setting (`docs/api/live-chat.md` "Not built").
  - **Demo data and cleanup:** demo conversations are seeded only with `DEMO_SEED_INBOX=true` (off by default since 2026-11-28, owner request: the Inbox shows real messages only; the admin E2E harness turns it on); webhook receipts are pruned daily after 90 days.
  - **Not built:** the AI parts.
- **Delivery areas & timing** (`/settings/delivery`):
  - `GET/PUT /settings/delivery-areas` covers cut-off, ETA per zone, metro and suburb districts, not-serviced upazilas and the COD advance. Writing needs `settings.update` + `shipments.manage_rates`.
  - Values are exactly what `DeliverySettings` / `zoneFor` / checkout read, with tests on quotes, zones and checkout holds.
  - The storefront `delivery` tag is purged on a real change.
- **Admin accessibility in CI:**
  - A parallel "Admin a11y" job of about 13–16 min, hardened for CI.
  - 7 screen-reader tests, and five issues they found fixed (create-order search, booking drawer announcements, sidebar, order stepper, staff dialog).
  - `docs/audits/SCREEN-READER-CHECKLIST.md` for the owner's VoiceOver/TalkBack pass.

**Owner decisions open:**
- WhatsApp Business account and Meta app; Facebook Page; WhatsApp templates outside the 24-hour window.
- ~~An AI provider.~~ — answered 2026-11-17: Anthropic Claude, OpenAI and Google Gemini, chosen per feature (SYSTEM-ARCHITECTURE §8).
- ~~A storefront live-chat widget.~~ — designed 2026-11-28, owner answers 2026-11-29; API and admin built 2026-11-29 (`docs/api/live-chat.md`).
- A payment gateway (bKash link, card terminal, bKash/Nagad merchant).
- A receipt printer.
- Whether a cash over/short goes to the ledger.
- Discounts for a walk-in without a phone.
- The cashier role (order_operator).
- Whether POS orders send customer messages.
- POS returns to the branch rather than the default location.
- Real delivery cut-off, ETA, district and COD values, and whether "metro district" covers a whole district.
- Making "Admin a11y" a required check.
- Running the screen-reader checklist.
- The inbox unread badge in the sidebar (needs an endpoint and a Shell change).

### Progress — Phase 10 batch 3: storefront store info, API maintenance, accessibility, revalidation (2026-11-15, 4 parallel agents)

**Done, with passing tests.** Full counts are in the PR.
- **Store info (F4):**
  - `GET /storefront/store-info` serves the hotline, WhatsApp, email, address, trade licence and BIN. It reads them from Settings → Store → Business.
  - The cache tag `store-info` is purged by every Business or invoice-details save.
  - The storefront reads it through `lib/store-info.ts` (`getStoreInfo`). Every header, footer, checkout, order, account and maintenance consumer has been migrated.
  - An unset value shows the marked sample from `lib/site-config.ts`, never as a link.
  - Error boundaries (client components) keep the samples.
  - The `storefront.site_config` launch check now reads the Business values. It also scans the file for organization placeholders.
- **API maintenance:**
  - When a server-side fetch gets Laravel's 503 `service-unavailable`, it arms a downtime signal. The proxy then answers every page with the maintenance page: 503, `Retry-After` and `no-store`.
  - Checkout POSTs show a maintenance notice.
  - Nothing from the window is cached. The shop recovers within 60 s of `php artisan up`.
  - Caveats in `DEPLOYMENT.md` §5: the very first no-JS request gets a blank 500, and the signal on Vercel's runtime must still be checked on staging.
- **Accessibility (Phase 10 admin screens):** see `docs/audits/ACCESSIBILITY-AND-BILINGUAL.md` "Phase 10 screens".
  - axe `link-in-text-block` fixed on checkout settings.
  - Focus management fixed on two-factor setup, manage and the sign-in code step.
  - In the role matrix, changed columns are announced and an unsaved-count live region is added.
  - Field descriptions in branch and checkout settings fixed.
  - The axe suite went from 102 to 192 audits, plus a keyboard test and a Bangla scan.
  - The admin-a11y server now disables 2FA enforcement. Without it, every audit had been hitting the setup screen.
- **Revalidation:**
  - `delivery` is now sent on rate-card, courier status/default and free-delivery saves, through `DeliveryReferenceDataChanged` → `RevalidateDeliveryData`.
  - `products` is sent on attribute and value edits and reorders.
  - Each change sends only when a field the storefront shows actually changed.

**Owner decisions open:**
- The real hotline on 500 pages (needs a public route).
- Footer address and hours.
- Admin editors for the other `delivery.*` settings.
- Admin axe in CI (~9.5 min, can run as a parallel job).
- Switch off-track contrast (P10-8).
- A screen-reader pass.
- POS and Inbox are not in the v1 PRD.

### Progress — Phase 10 batch 2: activity log, integrations hub, store settings (2026-11-14, 4 parallel agents)

**Done, with passing tests.** Full counts are in the PR.
- **Activity log** (Figma B · 39, `/staff/activity`):
  - `GET /audit` and `GET /audit/export` (CSV) need `audit.view`; the export also needs `reports.export`.
  - Cursor-paginated feed over `audit_sensitive`. Filters are allowlisted: user, area, action, and Dhaka date range.
  - Subject labels are loaded in batches, and before → after change chips are derived.
  - The IP is masked server-side and the device is shown in short form.
  - `AuditSensitive` now captures IP and User-Agent during HTTP requests.
  - The "Audit log" button on Staff & roles opens it.
  - Not built: the Source filter and non-sensitive rows (webhooks, PII reveals, POS drawers), because nothing records them yet.
- **Integrations hub** (B · 37, `/integrations`):
  - `GET /integrations` needs `settings.manage_integrations`.
  - It reports each courier, payment, messaging and tracking service, with statuses derived only from stored state: credentials, verified/sandbox, circuit breaker, last failed send, and tracking diagnostics.
  - Services with no driver show "Not available yet".
  - Courier switches use the existing endpoint. Nothing is fabricated: no balances, no token expiries.
- **Store settings** (B · 38, `/settings/*`):
  - A shared layout with section nav.
  - **Business:** `GET/PUT /settings/business` writes the same `invoice.company.*` rows that invoices use, plus a new `store.whatsapp`. The saved hotline now feeds order messages (`StoreHotline`) and the `business.hotline` launch check.
  - **Social profiles** (owner approval 2026-12-06): Business gains `facebook_url`, `instagram_url`, `youtube_url`, `tiktok_url` (https, host checked per platform, `store.social.*`), served additively by `GET /storefront/store-info` for `sameAs` and the footer social tiles. See `docs/api/store-settings.md`.
  - **Branches & warehouses:** `/settings/locations`, CRUD without delete. An expand-only migration adds type, place ids, area, address line, landmark and notes to `stock_locations`. A location can't be switched off while it is the default or still holds stock. The demo seed fills in the three branches.
  - **Checkout & delivery:** `GET /settings/checkout`, a read model. Only the free-delivery threshold is editable, through the existing `PUT /settings/delivery`. Guest checkout, COD and order notes are shown as always-on facts. A risk-based advance is "not available" until a gateway exists.
  - **Taxes & invoices:** the old invoice-details page, fitted into the layout.

**Owner decisions open:**
- Customer delivery charge vs. courier cost: today they are one rate card.
- Free delivery inside Dhaka only, or in every zone (as today)?
- Advance payment for risky orders needs a gateway.
- List or hide services with no driver?
- ~~Which AI~~ (answered 2026-11-17, see above) and accounting providers, if any?
- A stricter "connected" rule for SMS?
- Export permission for the activity log.
- An actor list for the Person filter for accountants, who lack `staff.view`.
- Hard-deleting empty branches.
- Branch dialog editing of the inventory-card description.
- WhatsApp number on invoices and on the storefront.
- The placeholder business values (UI-UX §10).

### Progress — Phase 10: staff two-factor and editable roles (2026-11-14, owner decisions)

**Done, with passing tests** (see the PR for counts). Both answers to the PR #28 questions were "yes".
- **Two-factor sign-in** (`App\Domain\Staff\Services\TwoFactor`, `pragmarx/google2fa` + `bacon/bacon-qr-code`): authenticator-app TOTP (6 digits, 30 s, ±1 step, replay refused by last-used step), 8 single-use recovery codes stored as SHA-256 hashes, secret and hashes with the `encrypted` cast. Required for owners and anyone with a `Permission::revealsMoney()` permission (cost price, refund approval, finance, reports), evaluated per request from live permissions. `EnsureTwoFactorEnrolled` answers 403 `two-factor-required` (new problem type) until they enrol; sign-in becomes password → 202 → `POST /auth/two-factor-challenge` (throttled 5/min per session, 15/15 min per account). Self-service setup/confirm/new codes/turn off; owner reset of someone else's (`POST /staff/{user}/two-factor/reset`). Every event audited as `credential_changed`. `TWO_FACTOR_ENFORCE` is forced on in production (`ProductionSafety`), off in Pest and the admin E2E server. Launch check `staff.two_factor`. Admin: sign-in code step, `/account/two-factor` (outside the Shell, in the sign-in frame — no Figma frame), account-menu link, Two-factor column and reset in Staff & roles.
- **Editable roles**: `PUT /staff/roles/{role}` (roles.manage) replaces a role's permissions; owner role and owner-only permissions refused; `role_permissions_changed` audit with added/removed; separation-of-duties pairs the default does not combine are returned as warnings (B · 35 banner). `GET /staff/roles` now returns `{ roles, permissions }` with defaults and per-permission owner-only / reveals-money flags. The seeder no longer overwrites edits: it applies defaults only to roles and permissions it creates, strips owner-only permissions from other roles, keeps super_admin complete. Admin: the matrix is editable for roles.manage with a save bar, confirm, restore defaults and the money mark.
- **Test infrastructure**: all three Playwright configs drive the machine's installed Google Chrome locally (`channel: 'chrome'`, owner rule); CI keeps its downloaded Chromium. New `e2e/admin/two-factor.spec.ts` computes real TOTP codes.
- **Two-factor requirement is a setting, off by default** (owner request 2026-11-16): `security.two_factor_required` (settings group `system`, seeded `false` by `SecuritySettingsSeeder`, never overwritten), `GET /staff/two-factor` (`staff.view`, with `staff_without` — money-seeing staff not yet enrolled) and `PUT /staff/two-factor` (`staff.manage`). `TwoFactor::enforced()` = config kill switch **and** the setting. Changes audited as `credential_changed` scope `two_factor_policy` (activity-log kinds `two_factor_required` / `two_factor_optional`). Launch check `staff.two_factor` warns while optional. Admin: "Require two-factor sign-in" card above the Staff & roles tabs.

**Owner decisions open:** per-staff branches, sessions and shifts (not built); custom roles beyond the seven.

### Progress — Phase 10: Staff & roles screen (2026-11-14)

**Done, with passing tests** (see the PR for counts). Closes the Gate 5 gap "Staff & roles screen (B · 35) not built".
- **API** (`App\Domain\Staff`, new deptrac layer → Support, Models): `GET /staff/roles` (each role's permissions from `Role::permissions()` and its active-holder count), `POST /staff`, `PATCH /staff/{user}` (name, role), `POST /staff/{user}/deactivate|reactivate|password`. Writes need `staff.manage`; every role change, status change and password reset writes `audit_sensitive` (never the password). 409 `conflict` for changing yourself, or for demoting/deactivating the last active owner (owners read `FOR UPDATE`). Deactivation and password reset revoke API tokens. `StaffResource` adds `last_login_at`, `created_at`, `is_self`.
- **Admin** (`features/staff`, Figma B · 35 `241:48916`): People tab (avatar, name, email, role, status, last sign-in, "…" → manage dialog: rename, role, new temporary password, deactivate with confirm / reactivate) and Roles & permissions — the PermissionMatrix as a **read-only** grid grouped by area, owner column locked. EN + BN. Playwright `e2e/admin/staff.spec.ts`: add → the new person signs in with only their role's access → role change → deactivate → their session and sign-in are refused.
- **Not built (no backend):** the frame's Two-factor and Branch columns, Sessions and Shifts tabs, Audit log button (Activity log B · 39 unbuilt), email invites, editable roles, staff self-service password change.

**Owner decisions open:** two-factor for staff who see money (the frame's subtitle); whether roles must become editable in the admin (today they are code + seeder, which keeps the role test matrix exact).

### Progress — Phase 10 preparation (2026-11-14)

**Done, with passing tests** (3714 PHP, 13 skipped; 409 admin Vitest; 485 storefront unit; storefront Playwright 179 incl. CSP specs; deploy/rollback rehearsal 17/17; shellcheck + actionlint clean; PHPStan, Pint, deptrac, typecheck, i18n lint clean). No real infrastructure exists, so everything is provider-agnostic, off until configured, and proven locally.
- **Deployment** (`docs/ops/DEPLOYMENT.md`) — idempotent Ubuntu 24.04 provisioning (`ops/provision/provision.sh`: PHP 8.4 with GD WebP/AVIF check, MySQL 8.4, Redis, pinned Meilisearch, Horizon under Supervisor, scheduler, UFW, fail2ban, certbot, unattended security upgrades, deploy user); zero-downtime release-directory deploy with health check and automatic rollback, `php artisan down` only for migrations marked `@deploy:destructive`, one-command rollback (schema not rolled back); `.github/workflows/deploy.yml` (API then storefront to Vercel; a no-op without secrets); `vercel.json`; shellcheck step in CI.
- **Monitoring** (`docs/ops/observability.md`) — `/api/v1/health` reports ok/degraded/down publicly, detail with `X-Health-Token` (DB, cache, Redis, queue depth, Horizon, Meilisearch, index lag, scheduler, courier sync, backup age); `system_heartbeats`; 11 de-duplicated business alerts (`toymart:alerts:run`, `toymart:alerts:test <name|all>`); Sentry for API, admin and storefront (release = git SHA, source maps, shared PII scrubber `packages/observability`, storefront via a same-origin tunnel); JSON log channel with service context; synthetic add-to-cart check every 15 min.
- **Launch readiness** — `php artisan toymart:launch:check` (52 checks: 37 automated, 15 manual; never prints secrets); `docs/ops/LAUNCH-CHECKLIST.md`, `RUNBOOK.md`, `GATE-5-REVIEW.md` (verdict today: **no-go**, every blocker owner-side); branded Laravel 404/500/503 EN+BN, admin not-found, API errors stay problem+json.
- **Storefront hardening** — script CSP (audit S-11): per-request nonce + `strict-dynamic` on dynamic pages, host-restricted policy on the 6 prerendered page types (nonces there would cost CDN caching); a `headers()` entry that silently erased the page CSP fixed; production env check fails the build on missing settings; `motion` removed; maintenance switch `STOREFRONT_MAINTENANCE=1` answers every page 503 + `Retry-After` with the maintenance page.

**Owner decisions open:** nonce CSP for the already-dynamic `[slug]` pages (PDP, category, brand, CMS, blog); PDP/category pages are not full-route cached — intended?; Staff & roles screen (Figma B · 35 unbuilt) before launch?; alert thresholds (business hours 09:00–23:00 etc.); log shipper; Sentry bundler-plugin bump to 11.12.0 (moderate dev-tool advisory); Bangla monitoring strings review.

**Needs owner (launch blockers, see `docs/ops/GATE-5-REVIEW.md`):** VPS + domain + DNS; GitHub deploy secrets; `.env` values; escrow `APP_KEY` and backup password; S3 bucket; Vercel project + env; Sentry projects; uptime monitor; alert recipients then `toymart:alerts:test all`; courier merchant account or manual-fulfilment decision; live gateway or COD-only decision; mail SPF/DKIM/DMARC; legal pages and company details; catalog content; staff accounts; real-phone acceptance and the Gate 4 UAT on staging.

### Progress — Phase 9 batch 1: testing & optimisation (2026-11-14)

**Done, with passing tests** (3612 PHP, 13 skipped; 401 admin Vitest; 451 storefront unit; storefront Playwright incl. new axe, keyboard, performance-budget and SEO-crawl specs; PHPStan, Pint, deptrac, typecheck, i18n lint clean). Audit reports in `docs/audits/`; no open high finding.
- **Concurrency & load** (`LOAD-AND-CONCURRENCY.md`) — counter-row deadlock fixed for order and shipment numbers (11 of 12 parallel order transactions deadlocked before; shipment booking had no retry); new-customer gap-lock deadlock at checkout (launch-day shape) fixed; bulk shipment dispatch, courier status deadlock handling, marketing reversal retries; media ↔ product_images lock order (F-7). MySQL race tests per generator. `tests/Load/` harness (checkout, flash burst, bulk booking) passes at an assumed 10× (50 concurrent checkouts) and 20× on MySQL with 0 deadlocks; runs in CI's PHP job.
- **Security** (`SECURITY-REVIEW.md`) — security headers on both apps (admin nonce CSP), per-account login limit, coupon and cart-contact limiters, 22 missing 403 matrices + an Arch test that fails on an unregistered admin route (registry `tests/Support/role-matrix-routes.php`, CI coverage verify), secure session cookie in production, CORS closed by default, debug forced off in production, CSV guard. Webhooks, uploads, IDOR, mass assignment, XSS/SSRF checked clean; `composer audit` / `npm audit --omit=dev` clean.
- **Performance** (`PERFORMANCE.md`) — lazy-loading prevention on in every test; profitability 91→1 queries; sales analytics 365 d 64 s→2.8 s (O(n²) fix); receivables summary no longer breaks past 65,535 open orders; risk queue 500 past 25 held orders fixed; product-card stock N+1; two indexes; `motion` replaced by the Web Animations API. Volume seeder + `scripts/perf/profile.php`. Storefront Lighthouse-style budget gate in CI (LCP ≈1 s, CLS ≈0, JS held at measured size +5 %).
- **Accessibility & bilingual** (`ACCESSIBILITY-AND-BILINGUAL.md`) — `/delivery-charge`, `/blog`, `/guides` returned 500 in production builds (fixed); label-in-name, focus trap/Escape on sheets and menus, Bangla review dates, admin account menu, chart focus. Storefront axe + keyboard specs in CI; admin axe (102 audits) as `npm run test:a11y:admin`. No contrast failures.
- **SEO & coverage** (`SEO-AND-COVERAGE.md`) — 500-URL crawl: crawler-induced 500s from a shared rate bucket fixed (server-read bucket, GET/HEAD only, trusted proxy only); broken wishlist/privacy/footer links, duplicated blog titles, flash price in Product JSON-LD, junk-cursor duplicates, sitemap gaps and robots-blocked URLs fixed. 21 error-path tests (unlisted filters 400, 404 contract, IPN/webhook retry, SMS failures). No coverage numbers (no pcov).
- **Phase 8 closeout** — per-recipient report deliveries + resend of failed copies (audited); Bangla amount in words (table-driven; ICU `bn` falls back to English) on documents issued from now on; company logo snapshotted onto invoices, supplementary invoices and credit notes.

**Owner decisions open:** launch concurrency assumption (5 simultaneous checkouts, 1 staff × 100 bulk bookings); JS budget in UI-UX §8 (140/120 KB) is below Next 16 + React 19's own ≈152 KB — re-baseline or change stack (P-01); Bangla font weight on English pages (P-13); storefront token rotation / `SANCTUM_EXPIRATION`; Horizon `viewHorizon` gate for production; trim Bangla review-request SMS (3 → 2 segments); coverage driver (pcov) in CI; footer links dropped until pages exist; Bangla amount-in-words wording (একশত/একশো, লক্ষ/লাখ); logo on S3 would need a local cache.

**Needs owner infrastructure:** staging-scale load run and MySQL `EXPLAIN` at volume; real mid-range Android over 4G; screen-reader passes (NVDA, TalkBack, VoiceOver — checklist in the a11y audit); field Core Web Vitals and Search Console coverage; OG image, logo, longer meta descriptions, publish seeded policy pages; production `TRUSTED_PROXIES` + `X-Real-IP`.

**Open (low):** storefront script CSP (S-11); unused `motion` dependency in the storefront `package.json`; admin axe not in CI (6 min).

### Progress — Phase 8 batch 3: owner decisions on batch 2 (2026-11-13)

**Done, with passing tests** (3429 PHP, 8 skipped; 396 admin Vitest; 438 storefront unit; storefront Playwright profile + Bangla account specs; PHPStan, Pint, deptrac, typecheck, i18n lint clean):
- **Invoice corrections after issue** — `OrderEdited` (existing event, Ordering unchanged) → per-line delta: reductions (lines, discount, delivery) on a credit note `order_edited`, increases on a **supplementary invoice** (`invoices.kind`, same gap-free `INV` series, names the original, EN/BN PDF); one edit can give both; they net to the change in the grand total. Only edits after issue count (`invoices.order_event_id`). Courier return (`OrderReturned` with `courier_return`) → full-balance credit note `courier_return`. Balance = original + supplementary − credited. A refund after a cancellation/RTO credit closed the invoice issues nothing (no error). Lock order: CN counter → INV counter → original invoice row. Ledger untouched. One original per order via a generated column (MySQL has no partial index); old UNIQUE (type, order_id) dropped expand-then-contract.
- **Children's birthday reminders with an offer** — `customer_children` (optional nickname, month/day, optional year for the Figma age; max 6; hard delete, logged names blanked); admin + storefront CRUD (PII-gated); reminder to the parent when a child's birthday is ≤ `lead_days` away (default 7, placeholder), hourly from 10:00 Dhaka outside quiet hours, once per child per birthday, 29 Feb → 28 Feb. Offer = personal single-use coupon (`coupons.customer_id`, `not_for_customer` rejection) via `MarketingContracts\PersonalCouponIssuer`; **off until the owner sets it** (placeholders: 10 %, cap ৳300, min ৳0, 14 days). Templates updated (EN SMS 1 segment, BN 2 segments). The customer's own birthday message, DOB inputs and the admin DOB endpoint removed (`customers.date_of_birth` column kept, unused).
- **Consent confirmation method** — staff "yes" requires `confirmation_method` (phone_call | in_person | written | other) + optional note; shown in provenance.
- **Dashboard export** requires `reports.export` too.

**Owner decisions open:** order-screen print to include supplementary invoices?; "Collect on delivery (in addition)" on supplementary invoices clear for riders?; debit note vs supplementary invoice under VAT/Mushak (N-14, accountant); 2 Bangla SMS segments for the reminder with offer; send a missed reminder on the birthday itself (does today); withdraw the coupon when a child is removed (doesn't); Figma "Offers and birthday reminders" toggle — general marketing consent or birthday only (built: birthday only); children cap 6; WhatsApp gift line when no offer; offer values and lead days; storefront "Order updates on WhatsApp" / "SMS updates" switches have no backend; Bangla wording of new PDFs/labels/copy.

### Progress — Phase 8 batch 2 (2026-11-13)

**Done, with passing tests** (3397 PHP, 8 skipped; 389 admin Vitest — the known product-form load flake passes alone; 436 storefront unit; PHPStan, Pint, deptrac, typecheck, i18n lint clean):
- **Dashboard export** — `GET /admin/dashboard/export?format=csv|xlsx&locale=en|bn` with the dashboard's own range params; `DashboardSheets` built from the same `DashboardReport` array and permission scope as the JSON (cells equal the JSON; ledger figures equal the ledger to the poisha); a block the viewer cannot see is omitted, never zero; activity feed and needs-attention items left out (live work items, staff names); no PII. Export button + CSV/Excel menu in the header (B · 01). Needs `dashboard.view` only.
- **XLSX for the older reports** — P&L, P&L series, profitability, inventory valuation, courier performance take `format=csv|xlsx` (default csv, CSV byte-for-byte unchanged and asserted) and `locale`; `ReportSheets` builders; `Sheet` text columns keep SKUs/codes as text; money cells display `#,##0.00` (sales export too). Shared admin `components/ui/ExportMenu.tsx` on every report page. Scheduled P&L attachment now carries `ledger_types` like the CSV.
- **Credit notes** — `credit_notes`, gap-free `CN-YY-NNNNNN` per Dhaka year on `invoice_number_sequences`, immutable snapshot, issued after commit by Invoicing listeners on order cancellation after invoice issue (full remaining balance) and on refund paid (refunded lines + delivery; `adjustment` if capped). UNIQUE source = replay-safe; over-credit refused (409) with no number gap; never writes the ledger. EN/BN mPDF, `GET /credit-notes`, `/{id}`, `/{id}/pdf`; invoices show credited/balance/status; Credit notes tab in Invoices. `deptrac`: Invoicing may read Payment.
- **Birthday consent screens** — admin customer profile Birthday panel (DOB hidden without `customers.view_pii`, consent status + provenance, "customer agreed" confirmation required to record, withdraw); `PUT /admin/customers/{customer}/date-of-birth` (needs `customers.update` + `customers.view_pii`); storefront account profile birthday card (no-JS, never pre-ticked, never on checkout) via `GET|PUT /storefront/account/consents`. `SetMessageConsent` no longer writes a "withdrawn" row for a never-given consent.

**Owner decisions (2026-11-13):** an order edit after invoice issue gets a credit note for a reduction and a supplementary invoice for an increase; a courier return (RTO) gets a credit note; a refund paid before the first invoice print stays as is (no credit note; the invoice prints the full original amount); a credit note carries the company details current at its issue; birthday messages cover the customer's **children** (the Figma "My kids" card) and may carry an offer; birthday copy approved; the way staff confirmed consent is recorded; the dashboard export also requires `reports.export`; XLSX money cells display `#,##0.00` everywhere; Bangla export labels approved. Built in batch 3.

**Open:** Bangla amount in words on invoices/credit notes; VAT/Mushak credit-note format; no Figma frames for the export menu, credit notes, birthday panel/card; dashboard 768 header differs from Figma (picker row); scheduled reports offer no series/profitability/valuation types.

### Progress — Phase 7 batch 2: server-side tracking (2026-11-13)

**Done, with passing tests** (3096 PHP; 346 admin Vitest; 422 storefront unit; storefront Playwright 133 incl. 6 tracking specs; PHPStan, Pint, deptrac, typecheck, i18n lint clean). Full reference: `docs/api/tracking.md`.
- **K-01 Tracking core** (`app/Domain/Tracking`) — `tracking_events` (append-only except dispatch columns; UNIQUE event_id × name × source; payload stored as sent, PII already SHA-256 hashed), `order_tracking_contexts` (IP/UA/click ids blanked after 90 days, `toymart:tracking:prune-contexts` daily 03:40). One `DispatchPolicy` holds the dedup matrix: browser sends view_item/add_to_cart/begin_checkout to GA4; the server sends purchase/refund to GA4; Meta gets everything from both sides with the same `event_id`. Queued on `tracking` (3 tries, honours Retry-After, dropped as `skipped_stale` after 1 h). `purchase` fires once, on `order_placed` (default) **or** `order_delivered` per the setting; its `event_id` is UUIDv5 of `purchase:{order_number}` so the confirmation page's Pixel event matches; `refund` goes to GA4 only.
- **Drivers** — `Ga4MeasurementProtocolDestination` (send + debug-endpoint `validate()`; GA4 answers 2xx even for bad payloads) and `MetaConversionsApiDestination` (Graph v27.0, hashed user_data per Meta's normalisation, fbp/fbc/IP/UA unhashed, `test_event_code`; throttling codes retried). Null/Log destinations for CI. Secrets never in payloads, responses, logs or exceptions (tested). Unverified points marked `// UNVERIFIED:` and listed in tracking.md §4.4.
- **K-02 Consent** — storefront banner (opt-in default: nothing loads or is sent until accepted; `notice` mode optional; versioned by policy version; Google Consent Mode v2 defaults denied), "Cookie settings" footer link, tags via `next/script lazyOnload` only after consent, `/api/events` Route Handler forwards server-side with the storefront token (rule 28). Consent is read from the cookie, never trusted from the body. Checkout carries the tracking context, also without JS.
- **K-03 Admin** — `/integrations/tracking` (B · 25 `241:31086`: GA4, GTM, Meta cards with write-only secrets, event map with the purchase-trigger switch, consent settings, "Send test event" via the provider's validation path) and `/integrations/tracking/diagnostics` (24 h / 7 d counts per destination, consent-skip rate, Meta pairing rate, event log with allowlisted filters on Dhaka dates, event detail). Read access `settings.view`, write `settings.manage_integrations`; 403 role tests on every endpoint.

**Owner decisions open:** consent mode (opt-in default, per research §7.10) and the privacy-policy "Cookies and analytics" text; purchase on order placed vs delivered (default placed); staff-entered orders are sent only in `notice` mode; `tracking_events` age cap (none today — e.g. 13 months?); purchase value includes delivery charge; consent banner design (no Figma frame — built from Drawer `78:1198` / Modal `78:913`; "Accept all" primary vs "Reject" outline); GTM on/off setting; TikTok Pixel, Search Console and Merchant Center cards out of v1?; custom head/body scripts deliberately not built (stored-XSS surface). A GTM container must not also carry its own GA4/Meta tags or events double. Meta "Send test event" needs a test event code, and test events appear in Events Manager.

**Open:** verification against real GA4/Meta accounts (deduplication in Meta Events Manager is a Phase 7 gate test) once the owner creates them; BN consent copy needs native review; no circuit breaker for tracking providers (the existing one is courier-specific); diagnostics page has no Figma frame; no-JS cart adds send no add_to_cart.

### Progress — Phase 7 batch 1 (2026-11-13)

**Done, with passing tests** (2901 PHP + 7 mysql-group; 332 admin Vitest; 394 storefront unit; 123 storefront Playwright; PHPStan, Pint, deptrac, i18n lint clean):
- **CMS blocks + homepage builder** — 12 typed blocks with per-type schemas (hero, category/age tiles, product rail by rule, flash sale, brands, USP, promo split, testimonials, blog teaser, rich text, FAQ), EN+BN, per-locale/device visibility, Dhaka-time scheduling with a per-minute sweep, append-only published versions with revert, drag + keyboard reorder, live preview through the shared signed `App\Support\PreviewToken`; storefront falls back to the built-in home.
- **Static pages, menus, banners, testimonials** — pages with three templates and slug-history 301s, header/footer/mobile menu builder (falls back to the category tree), banners (only a text info strip on cart/checkout, rule 25b), testimonials.
- **Blog + buying guides** — posts/categories/tags/authors, scheduled publish, sanitised bodies, related posts, guide picks that hide when out of stock, Article/Breadcrumb JSON-LD.
- **SEO** — per-entity SEO panel with server SERP preview, metadata builder with canonical + hreflang en/bn/x-default on every page, JSON-LD builders with an offline required-fields validator, slug-history + redirect manager (no chains, no loops), locale-partitioned sitemaps (daily 03:00 Dhaka), robots.txt editor.
- **Promotions** — discount/free-delivery/bundle/tiered/BXGY with priority and stacking, explicit `allows_coupons` per promotion, per-phone and budget limits, coupon bulk generator + reports, flash sales with allotments claimed under locks (never oversold), countdown, abandoned-cart SMS (once per cart, consent + quiet hours) with restore link and recovery report.
- **Message templates library** (`/automations/templates`) — EN/BN editor with server preview/segments/cost, version history, WhatsApp approval status, custom marketing/manual templates.
- **Owner decisions applied:** risk thresholds and watch-list hold confirmed; verifying a held order confirms it; rider name/phone recorded on the shipment and named in the out-for-delivery SMS (no-rider variant otherwise, never the hotline); managers get Integrations; non-masking numeric REVE sender; ৳0.26 per SMS segment.
- **Integration fixes:** risk-profile rebuild retries on deadlock/duplicate insert; one global lock order for PlaceOrder and EditOrder (DATABASE-DESIGN §4.8); page and page-SEO cache tags aligned; one per-minute content sweep; cart-recovery retry routed correctly.

**Owner decisions open:** title separator (" | " vs " · "); static/policy page copy (seeded drafts are placeholders); `/store` landing page; per-page header colour; flash sales default `allows_coupons`; where guests consent to cart reminders (never checkout); `config/cart_recovery.php` values; Bangla no-rider SMS wording; managers editing credentials; template permissions and generic variable set; Meta approval for new WhatsApp templates.

**Open:** server-side tracking (GA4 MP, Meta CAPI, consent, diagnostics) — next batch; Search Console metrics and site audit; SEO providers for blog categories/tags/authors; CMS block images not registered as media usages; rich text blocks edited as raw HTML; several new admin screens have no Figma frame (message templates, banners, testimonials, promotion builders, blog terms).

### Progress — Phase 6 batch 1 (2026-11-13)

**Done, with passing tests** (2583 PHP; 258 admin Vitest; 270 storefront unit; PHPStan, Pint, deptrac, i18n lint clean):
- **Courier core** — `CourierGateway` contract + DTOs + `ShipmentStatus` transition table, registry, `NullCourierGateway` fixture harness; `shipments` (`SHP-YY-NNNNNN`, also the merchant ref); booking job outside any transaction with per-shipment lock, circuit breaker, unverified-provider block in production (rule 33a), unmapped/ambiguous area block (rule 32), uncertain booking → `submitted` and never re-posted; bulk → `submitted` (rule 24d); retry queue; courier delivered/returned applied through the existing order paths (`OrderDispatcher` shared with manual ship); `courier_charge`, `courier_cod_fee`, `courier_return_charge` in the ledger. `toymart:couriers:provider {code} --verify|--unverify` is the only way to verify a provider.
- **Pathao** — verified against the real sandbox with the published test credentials (token 90 days; refresh revokes the old token; order create 200; one sandbox order `DS131126MTS7DD` created), fixtures captured from real responses; location sync 64 cities / 1,323 zones / 38,520 areas, never auto-mapped; mapping screen at `/shipments/locations`; webhook answers 202 with Pathao's integration header.
- **Steadfast** — fixture-only from the published collection, `verified=false`, production booking refused; `courier_fraud_lookups` + `CourierHistoryLookup` returning "provider not connected" (never zero).
- **Courier admin** — settings at `/integrations/couriers` (cards, rate cards, write-only encrypted credentials, webhook URL), booking drawer with server quote, bulk "submit" with per-order results, shipment card, failed-bookings queue, 100×150 mm labels (Code 128, Bangla verified).
- **Status ingestion** — webhook verify-first → receipt → re-query (rule 24c); 15-minute poll; `courier_tracking_events`; storefront tracking milestones; out-for-delivery SMS; courier performance report.
- **Risk** — phone-keyed `customer_risk_profiles` rebuilt from events, weighted score with stored breakdown, one hold decision point (`OrderRiskAssessor`, absorbs the first-order rule), never auto-cancels; verification queue, phone lookup, rules form; courier panel separate and honest.
- **COD settlement** — import (CSV/XLSX/manual), match by consignment, variances flagged and decided by staff, confirm writes gross `cod_received` and any unbooked courier costs once.
- **Messaging settings** — SMS provider credentials entered at Admin → Integrations → Messaging (encrypted `settings`, env only a fallback, never returned or logged, audited as "changed"); test-SMS card; WhatsApp off by default so order updates go by SMS. Since 2026-11-28 the screen has one tab per channel (owner request): **SMS** (`/admin/integrations/messaging` — provider, credentials, test send) · **WhatsApp** (`…/messaging/whatsapp` — order-update switch and driver, plus the Inbox's Cloud API keys) · **Facebook Messenger** (`…/messaging/messenger` — the Inbox's Messenger keys). One route with a `:tab` param, so unsaved edits survive a tab switch; the Facebook Page / WhatsApp channel screens moved from the Inbox submenu to Integrations (`/admin/integrations/{messenger,whatsapp}`).

**Owner decisions open:** risk weights/thresholds (placeholders; first-order ৳3,000); watch-listed phones hold every order; verifying releases to pending; status-map judgement calls (Steadfast `cancelled` → returned, approval-pending not delivered; Pathao failed pickup/delivery → on hold); out-for-delivery `rider_phone` = hotline placeholder; delivery rate = delivered ÷ (delivered + returned); one rate card serves both customer charge and courier cost; who may open Messaging/Integrations (super_admin only today); REVE sender ID format and per-segment rate.

**Open:** Steadfast live verification and `fraud_check` (needs merchant account); duplicate-merchant-ref behaviour unverified (crash-window double booking); cancelling a parcel the courier holds; partial delivery settled by hand; courier portal export column names unknown (importer accepts our template + aliases); Integrations hub (B · 37) not built; several Figma frames not drawn (mapping, failed queue, settings) — built from existing parts.

**Phase 6 — Courier & Order Intelligence (24d).** ⚠️ **No merchant account exists for either provider (confirmed 2026-11-08).** Pathao has a real sandbox at `courier-api-sandbox.pathao.com`; **Steadfast has none — the `sandbox.api.steadfast.io` host in third-party docs is fabricated.** So: `PathaoGateway` is developed and verified against the real sandbox with captured fixtures; `SteadfastGateway` is developed against hand-authored fixtures from its published Postman collection, ships `verified: false`, and is blocked from production booking behind an explicit admin banner. `NullGateway` plus fixtures becomes the primary CI path for the whole fulfilment flow. Two items are deferred out of MVP and gated on real credentials: **Steadfast live verification (2d)** and **Steadfast `fraud_check` integration (1d)**. Until the latter lands, the risk score uses our own order history only, the courier panel renders "provider not connected" rather than a zero, and every first order from an unknown phone above a value threshold routes to the verification queue regardless of score. `CourierGateway` contract and provider config with encrypted credentials · `NullGateway` · Pathao driver (token issue/refresh, location sync, price calculation, order create, status) · Steadfast driver (create, bulk, status by consignment/invoice/tracking, balance) · `courier_locations` sync and the unmapped-area admin screen · one-click and bulk booking · label printing · charge preview · failed-booking retry queue · webhook ingestion with signature verification and idempotency · 15-minute reconciliation poll · status normalisation to one enum · circuit breaker per provider · customer tracking timeline · courier performance report · risk profiles keyed on phone · weighted scoring with a visible breakdown · courier lookup stored and displayed separately with its timestamp · verification queue · blacklist/whitelist · COD settlement reconciliation with variance flagging.

**Phase 7 — CMS, SEO & Marketing (33d).** Adds **per-locale SEO**: `hreflang` pairs plus `x-default`, separate title/description/OG per locale, locale-partitioned sitemaps, and Bangla `name`/`description` in Product schema. No audited competitor or marketplace has any of this. Typed CMS blocks with ordering, scheduling and live preview · homepage builder · static pages · menu builder · banners · media library · blog with categories, tags and authors · per-entity SEO panel with SERP preview · Product/Offer/AggregateRating, BreadcrumbList, Organization, Article, FAQPage, WebSite+SearchAction schema · slug history with automatic 301s · redirect manager · XML sitemap generation · robots.txt editor · pagination SEO · coupons and coupon builder · promotions engine with priority and stacking · flash sales with countdown · abandoned-cart detection and recovery · GA4 Measurement Protocol · Meta Conversions API · browser/server deduplication by shared `event_id` · consent gating · tracking diagnostics screen.

**Phase 8 — Reporting & Automation (25d).** Dashboard with date-range filtering · sales analytics · courier performance · customer analytics and LTV · invoice templates for customer and supplier, PDF, bulk print, numbering, company snapshot · nightly financial rollups · scheduled report emails · CSV/Excel export · WhatsApp Business templates · review-request automation · birthday reminders.

**Phase 9 — Testing & Optimisation (22d).** Includes a bilingual regression sweep of every MVP screen in both locales at both widths. Coverage completion including the full 403 matrix and every error path · query profiling and N+1 elimination · index verification under volume · caching · image optimisation · Lighthouse budgets met on every template · OWASP security pass · authorisation audit · webhook verification review · upload handling review · dependency audit · secret-handling review · SEO crawl and index-coverage audit · real mid-range Android QA over throttled 4G · axe plus manual keyboard and screen-reader passes in both languages · load test of concurrent checkout, flash-sale burst and bulk courier booking.

**Phase 10 — Deployment & Launch (10d).** Production provisioning and hardening · domain, SSL, DNS, SPF/DKIM/DMARC · production CI/CD with rehearsed rollback · encrypted off-host backups with a verified restore · Sentry, uptime checks, business alerts, log aggregation · live payment and courier credentials with production webhooks and a real low-value end-to-end order · GA4, GTM, Search Console, Bing, Meta CAPI, sitemap submission · content and catalog load · final UAT · launch checklist.

---

## 5. First Week After Approval

| Day | Work | Who |
|---|---|---|
| 1 | Gate 1 decisions. **Start payment-gateway onboarding and request courier API credentials the same day** — these have the longest external lead times. Resolve the Figma blocker. | Owner + lead |
| 1–2 | P3-SET-01…04 — monorepo, Docker, Laravel, domain structure, deptrac | Senior |
| 2–3 | P3-SUP-01…04 — Money, PhoneNumber, DhakaDate, Slug, with full unit tests | Senior |
| 2–4 | Phase 2 brand foundations and Tier 1 primitives in Figma | Designer |
| 3–4 | P3-DAT-01…04 — users, roles, BD geography, demo seeder | Senior |
| 4–5 | P3-API-01…04 — route groups, error handler, idempotency, rate limits | Senior |
| 4–5 | P3-ADM-01…02 and P3-STO-01…02 — frontend scaffolds on Phase 2 tokens | Mid frontend |
| 5 | P3-CI-01 — PR pipeline green. Week review and re-estimate against actuals. | Both |

Re-estimate at the end of week 1 and at every gate. The numbers in `DEVELOPMENT-ROADMAP.md` are a plan, not a commitment, until the first week's actual velocity is known.
