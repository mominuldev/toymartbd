# 04 — Architecture, scalability and backend performance

**Auditor:** 4 of 5 (independent, read-only) · **Date:** 2026-12-20 · **Branch:** `phase-10/deep-surfaces` @ `daf390ee`
**Scope:** `app/Domain/{Catalog,Content,Fulfilment,Inbox,Notification,Ai,Seo,Search,Tracking,Monitoring,Customer,Reporting}`, `app/Support`, `app/Console` + schedule, `app/Providers`, `config/{queue,horizon,cache,database,scout,filesystems}`, `routes/console.php`, `ops/`, `deploy/`, `docker/`, `docker-compose.yml`. Architecture-level crossings into other domains are noted where they matter.

**Method.** Static reading and shell counting (grep/wc/find). No code was changed. The full test suite, deptrac and phpstan were **not** run (owned by other auditors). Nothing was executed against MySQL. No load test was run.

**Evidence labels.**
- **Verified** — I read the code or config at the cited line, or counted it with a command.
- **Suspected** — inferred from code, not reproduced at runtime.
- **Measured (prior)** — a figure from `docs/audits/PERFORMANCE.md` or `LOAD-AND-CONCURRENCY.md`. I checked that the code those figures describe still matches. I did not re-run them.
- **Estimate** — an extrapolation, with its assumption stated. It is not a measurement.

---

## 1. Coverage checklist

| Area | Status | Notes |
|---|---|---|
| `CLAUDE.md`, `docs/SYSTEM-ARCHITECTURE.md` §1–4 | Read | Topology, rendering decision, caching model |
| `deptrac.yaml` (layers + ruleset) | Read | Not run |
| Size census (2,695 PHP files, 193,482 lines in `app/`) | Counted | Per-domain file/line counts in §2 |
| Top-25 largest PHP files | Listed and judged | §2.4 |
| Domain → Http imports | Grepped | 0 hits |
| Support → app imports | Grepped | 0 hits |
| `DB::transaction` outside Actions | Grepped | 20 files; 19 are `transactionLevel()` guards; 1 real (§4, A-17) |
| Cross-domain writes (rule 2) | Sampled 25 files across Inbox, Notification, Seo, Catalog | All sampled cases were reads, not writes |
| Queued listeners and after-commit | All 14 queued listeners without `$afterCommit` traced to their events | All events are `ShouldDispatchAfterCommit` |
| `config/queue.php`, `config/horizon.php`, job `$timeout`/`$tries` | Read and grepped | A-1 |
| `routes/console.php` (34 schedules) | Read | A-8 |
| `ops/provision/*` (env template, Redis, FPM, cron, Supervisor) | Read relevant parts | A-6, A-9, A-12 |
| `config/filesystems.php`, `config/media.php`, `config/cache.php`, `config/database.php` redis, `config/scout.php` | Read | |
| `composer.json` dependencies vs usage | Grepped each package namespace | A-14 |
| Catalog: `ProductListing`, `RebuildProductCopurchases`, media services | Read | A-2, A-10 |
| Content: `RevalidateStorefrontTags`, `RevalidateStockPages`, `HomeLayoutCache`, `LayoutResolver` (rails) | Read | A-3 |
| Search: `SyncProductSearch`, `ReindexAffectedProducts`, `ReindexSearchCommand`, Scout wiring | Read | |
| Seo: `RedirectMap`, `ProductSubjects`, `GenerateSitemaps`, `SitemapBuilder` | Read | A-7 |
| Fulfilment: driver layout, `CourierGateway` contract, Redx/Carrybee clients, `CourierCircuitBreaker`, `PollCourierStatusesCommand`, shipments indexes | Read | A-15 |
| Inbox: webhook ingress, `ConversationList`, `SendBroadcastChunk`, admin polling | Read | |
| Notification: `RunRetargetingCampaigns`, `RetargetingAudienceQuery`, `SendBirthdayMessages`, WhatsApp/SMS drivers | Read | A-5 |
| Ai: drivers, timeouts, synchronous controller use | Read | A-11 |
| Tracking: `tracking_events` schema, dispatch job, retention | Read | A-4 |
| Reporting: query-class list, `PlacedOrders` ×2, `VisitorAnalytics`, `LiveAnalytics` | Partially read | A-6 |
| Customer: aggregates listener | Read | A-13 |
| Monitoring: `SystemHeartbeat`, alert schedule | Skimmed | |
| `app/Support` (18 files) | Listed; `Money`, `PhoneNumber`, `DhakaDate` skimmed | Clean |
| `app/Providers` (18 providers) | `AppServiceProvider`, `ApiServiceProvider`, `SearchServiceProvider`, `FulfilmentServiceProvider` read | |
| `tests/TestCase.php` N+1 guard; `phpunit.xml` DB driver | Read | |
| `docs/audits/PERFORMANCE.md`, `LOAD-AND-CONCURRENCY.md`, `tests/Load/README.md` | Read; claims cross-checked against code | §3 |

**Not inspected** (out of time or scope; I make no claim about these):
- Line-by-line review of the Inbox drivers (`WhatsAppCloudDriver`, `InstagramDriver`, `MessengerDriver`).
- `SearchConsoleClient`.
- `LaunchChecks` internals.
- Most Reporting query bodies (`MarketingAnalytics`, `CustomerAnalytics`, `ProductAnalytics`).
- `Monitoring/Alerts/*` bodies.
- The storefront repository (`../toymartbd-storefront`). The ISR conclusions below rely on `docs/api/revalidation.md` and the API code that sends the tags.

---

## 2. Architecture assessment

### 2.1 Shape

The app is a modular monolith with 24 domains under `app/Domain`. Each domain has `Actions/`, `Services/`, `Queries/`, `Models/`, `Events/`, `Listeners/`, `Jobs/`, `Drivers/` and `Contracts/`. This is the right shape for a one- or two-developer team, and it is mostly applied consistently:
- 400 Action classes, 386 of which expose `handle()`.
- 0 Domain → Http imports.
- 0 Support → app imports.
- The concurrency work behind rule 9 is real. Deadlocks were found and fixed on MySQL, and race tests run in the `--group=mysql` CI step (`LOAD-AND-CONCURRENCY.md` F-1, F-2 and F-6).

Size by domain (verified, PHP files / lines):

| Domain | Files | Lines |
|---|---|---|
| Inbox | 218 | 16,296 |
| Catalog | 161 | 11,753 |
| Fulfilment | 122 | 10,596 |
| Notification | 138 | 9,703 |
| Content | 138 | 7,883 |
| Ordering | 117 | 7,054 |
| Finance | 89 | 6,819 |
| Reporting | 48 | 6,506 |
| Ai | 56 | 4,917 |
| Inventory | 67 | 4,635 |

The two largest domains, Inbox and Notification, are messaging. Together they hold more code than Ordering, Cart, Payment and Inventory combined (about 15.3k lines). Inbox is effectively a product inside the product. That is a coupling and maintenance risk: Inbox depends on Customer, Ordering and Catalog, and Ai depends on 14 layers (`deptrac.yaml` ruleset).

### 2.2 Boundaries

**What works.**
- Events carry ids, not models.
- All 57 domain events were checked. Every event with a queued listener is `ShouldDispatchAfterCommit`, either directly or through `OrderStatusChanged` (`app/Domain/Ordering/Events/OrderStatusChanged.php:14`).
- Every listener that writes to another domain (Finance `RecordCourierCodFee`/`RecordCourierCharge`) uses `$afterCommit = true`.
- Rule 4 (no HTTP inside a transaction) holds in every driver I read. Booking, polling, revalidation and search sync all run as after-commit jobs.

**What does not.**

1. **deptrac cannot see reads versus writes.** Each domain may import `Catalog`, `Customer` and others wholesale, `Models` included. So "cross-domain writes go through events" (rule 2) is enforced only by convention. My 25-file sample found no violation. However, nothing stops one from being added.
2. **Raw table names bypass deptrac.** For example, `app/Domain/Catalog/Actions/RebuildProductCopurchases.php:23` says: *"Catalog may not depend on Ordering (deptrac), so it reads `orders` and `order_items` by table name."* Raw `DB::table('orders'|'order_items'|'products'|'stock_levels'|…)` reads appear in Ai (7), Catalog (6), Finance (13), Content, Fulfilment, Risk and Search. The dependency still exists. It has only become invisible to the tool and to refactors, such as a column rename (A-10).
3. **Business read models live in the Http layer:**
   - `app/Http/Integrations/IntegrationHub.php` (474 lines). Its doc comment at lines 40–44 is stale: it says RedX and bKash have no driver, but `RedxGateway` and `BkashGateway` exist.
   - `app/Http/Controllers/Api/V1/Admin/BookingQueue/BookingQueueReadModel.php` (362 lines).
   - `OrderProblems`.
   - The three PDF renderers in `Controllers/`.
   - `app/Http/Inbox/SettingsReplyShopFacts.php` and `app/Http/Imports/FormRequestProductRowWriter.php`, which are bound to Domain contracts in `AppServiceProvider.php:60,74`.

   These cannot be reused from a job, a command or an AI tool without importing Http.

### 2.3 Driver abstractions (rule 5)

- **Couriers.** `CourierGateway` (`app/Domain/Fulfilment/Contracts/CourierGateway.php`) has 8 methods, plus optional capability interfaces (`ChecksConnection`, `LooksUpByMerchantRef`, `ReportsUncertainBooking`, `ShapesWebhookResponse`, `VerifiesWebhookQuery`). Four drivers exist plus a Null driver, behind a `CourierRegistry` and a cache-backed `CourierCircuitBreaker`. The abstraction is good and proven: adding RedX and Carrybee did not touch order code.
- **Payments** follow the same pattern (`PaymentGatewayRegistry`).
- **AI** has an `AiDriver` contract with Anthropic, OpenAI, Gemini and Fake drivers.
- **Messaging** has driver classes for SMS, WhatsApp, Messenger and Instagram.
- **Inconsistencies.**
  - There are two unrelated `ChecksConnection` interfaces. Fulfilment's returns a `ConnectionCheck` DTO; Payment's returns `array` (`app/Domain/Payment/Contracts/ChecksConnection.php:19`).
  - Some drivers inject `HttpFactory` (the courier and payment drivers) and others call the `Http` facade (`CloudWhatsAppGateway.php:65`, `WhatsAppTemplateDirectory.php:89`).
  - Courier HTTP clients are copy-paste (A-15).
  - Only couriers have a circuit breaker. SMS, WhatsApp, BD Courier, AI and Meilisearch have none (A-16).

### 2.4 The 25 largest PHP files (verified `wc -l`)

| # | Lines | File | Judgement |
|---|---|---|---|
| 1 | 900 | `Console/Commands/Launch/LaunchChecks.php` | A checklist of 46 functions. Acceptable, but should be split into one check class per item, like `Monitoring/Alerts`. |
| 2 | 766 | `Fulfilment/Drivers/Steadfast/SteadfastGateway.php` | Acceptable for a driver, but it has its own inline HTTP code (`:643`) instead of a `SteadfastClient` like the other three couriers. |
| 3 | 665 | `Fulfilment/Drivers/Carrybee/CarrybeeGateway.php` | Driver; OK |
| 4 | 579 | `Fulfilment/Drivers/Pathao/PathaoGateway.php` | Driver; OK |
| 5 | 521 | `Payment/Gateways/Sslcommerz/SslcommerzGateway.php` | Driver; OK |
| 6 | 514 | `Fulfilment/Drivers/Redx/RedxGateway.php` | Driver; OK |
| 7 | 480 | `Providers/ApiServiceProvider.php` | **God provider.** About 25 rate limiters, more than 40 constants and the OpenAPI transformers. Split into `RateLimitServiceProvider` and `OpenApiServiceProvider`. |
| 8 | 479 | `Payment/Gateways/Bkash/BkashGateway.php` | Driver; OK |
| 9 | 474 | `Http/Integrations/IntegrationHub.php` | Domain read model in Http; stale doc. Move it to a Domain query. |
| 10 | 472 | `Catalog/Services/ProductListing.php` | Cohesive, but it is the scalability hot spot (A-2). |
| 11 | 462 | `Seo/SearchConsole/SearchConsoleClient.php` | Not reviewed |
| 12 | 445 | `Finance/Reconciliation/OrderProfitBreakdown.php` | Other auditor |
| 13 | 426 | `Reporting/Queries/Marketing/MarketingAnalytics.php` | A large single query class. Acceptable. |
| 14 | 420 | `Content/Blocks/Services/LayoutResolver.php` | One resolver for every block type. Split by block (strategy per `BlockType`) before more blocks arrive. |
| 15 | 416 | `Fulfilment/Reports/ShipmentsBoard.php` | Read model; OK |
| 16 | 409 | `Catalog/Services/VariantMatrix.php` | OK |
| 17 | 400 | `Notification/Queries/RetargetingStats.php` | OK |
| 18 | 390 | `Marketing/Services/PromotionEngine.php` | Other auditor |
| 19 | 389 | `Catalog/Recommendations/RecommendationResolver.php` | OK (rule 25c lives here, by design) |
| 20 | 380 | `Reporting/Queries/Products/ProductAnalytics.php` | OK |
| 21 | 377 | `Http/Resources/Admin/OrderResource.php` | A large resource. Consider sub-resources. |
| 22 | 377 | `Reporting/Queries/Customers/CustomerAnalytics.php` | OK |
| 23 | 377 | `Finance/Reports/ProfitAndLoss.php` | Other auditor |
| 24 | 368 | `Http/Resources/Storefront/StorefrontOrderResource.php` | Large resource |
| 25 | 362 | `Http/Controllers/Api/V1/Admin/BookingQueue/BookingQueueReadModel.php` | Read model in the Controllers folder. Move it to Fulfilment/Queries. |

There is no true god class. The largest classes are drivers, which are legitimately large. The real maintainability risks are elsewhere:
- the breadth of the Inbox and Notification domains;
- Http-layer read models;
- the single-file provider and resolver.

### 2.5 YAGNI and over-engineering

- The domain count (24) and the abstraction depth are heavy for a shop whose own target is 500 orders a day (`tests/Load/README.md`).
- The heaviest YAGNI candidates relative to the core commerce flow:
  - Inbox (Messenger, Instagram and WhatsApp DMs and comments, broadcasts, follow-ups, saved replies, AI auto-reply): 16k lines.
  - Retargeting and automations.
  - AI Growth Advisor.
  - The Visitor and Live analytics that duplicate GA4.
- These are owner-requested features, so this is a cost observation rather than a defect. They multiply the maintenance surface: 34 scheduled tasks, 7 queues and 36 `*Settings` classes.

---

## 3. Verification of prior performance claims

| Claim (`PERFORMANCE.md`) | Check | Verdict |
|---|---|---|
| N+1 guard on every test, empty allowlist | `tests/TestCase.php:20,28` | **True.** Note that it only catches *lazy relation loads*. Explicit queries inside a loop are invisible to it (A-5, A-7). |
| Listing p1 80–122 ms, 19–20 queries | Measured on **SQLite, 5,016 products**. Code unchanged (`ProductListing.php:200-217`). | Valid at 5k products only. SQLite plans are not MySQL plans, as the doc itself says. See A-2. |
| "Storefront API responses cached by ISR … events revalidate the affected tags" | `RevalidateStockPages.php:28` sends the `products` tag on **every** stock change | True. The doc itself warns about this ("If that shows up in cache hit rates…"). At scale it is the main risk (A-3). |
| Admin sales analytics 365 d = 2.8 s on 50k orders | Measured on SQLite | At 1M orders, roughly 20× more rows streamed into PHP (A-6, estimate) |
| Load harness proves concurrency | Harness runs **database** queue/cache/session (`tests/Load/README.md` step 3) | The Redis/Horizon production topology is not exercised, so A-1 cannot be caught by it |

---

## 4. Findings

Severity is the impact on a production shop at the stated growth targets (100k products, 1M orders, 10M ledger/stock/inbox rows).

| ID | Sev | Location | Evidence | Root cause | Impact | Fix | Status |
|---|---|---|---|---|---|---|---|
| **A-1** | **CRITICAL** | `config/queue.php:73`; `config/horizon.php:41-45`; `Catalog/Import/Jobs/ProcessProductImport.php:27-29,47-53`; `Fulfilment/Jobs/SyncCourierLocations.php`; `Reporting/Jobs/SendScheduledReport.php:26-28`; `Ai/Advisor/Jobs/WriteScheduledBrief.php:28-30`; `Search/Jobs/SyncProductSearch.php:31-33`; `Catalog/Media/Jobs/GenerateMediaRenditions.php`; `Catalog/Jobs/GenerateImageRenditions.php`; `Ai/Inbox/AutoReply/AutoReplyToConversation.php:56-58` | `REDIS_QUEUE_RETRY_AFTER` defaults to **90 s**. No override exists anywhere: grep across repo, `.env.example` and `ops/provision/templates/env.production.example` found none. Horizon supervisor timeouts are 120, 300 and 600 s. Job timeouts are 1800 (import), 900 (courier locations), 300 (scheduled report, AI brief) and 120 (search sync, renditions, AI auto-reply). | Laravel requires `retry_after` to be greater than the longest job timeout. Otherwise Redis re-reserves a job that is still running. | Any job still running at 90 s is handed to a **second worker**. With `$tries = 1` the second worker throws `MaxAttemptsExceeded` and calls `failed()`. For `ProcessProductImport` that runs `RunProductImport::abort()` **while the first worker is still importing**: a long import is marked failed mid-run. `SendScheduledReport` can fail spuriously. `SyncProductSearch` and the rendition jobs (`tries` 3–5) run **twice concurrently**. On launch day (a big catalogue import, a slow courier zone sync) this appears as phantom failures. | Set `REDIS_QUEUE_RETRY_AFTER` above the longest job timeout (e.g. 1900) and keep every supervisor `timeout` below it. Better: a dedicated `long` connection or queue with its own `retry_after` (1900) for import, location sync and reports, and keep the default at 150. Add a config test asserting `max(job timeouts) < retry_after`. | **Verified** by config reading. Runtime not reproduced. |
| **A-2** | **HIGH** | `Catalog/Services/ProductListing.php:55-64,98-110,200-217`; `Inventory/Services/StockAvailability.php:103-109`; `Content/Blocks/Services/LayoutResolver.php:263,314,341` | Every listing request builds a derived table that runs `GROUP BY product_variants.product_id` over **all active variants**, left-joined to `SUM(on_hand-reserved) GROUP BY variant_id` over **all** `stock_levels`. Filters apply only *outside* the derived table, because the category filter is a correlated `EXISTS` on the outer alias. One listing request runs it 10 times: `paginate`, `count` and 8 disjunctive facets. Home rails and the `age_band` chip call the same base. | Listing price and in-stock are computed per request instead of being stored. Facets come from SQL instead of Meilisearch. The class header says Meilisearch would "take over search and facets in P4-CAT-14", but listing never moved. | **Measured (prior):** 80–122 ms at 5k products (SQLite). **Estimate:** the cost is linear in catalogue size. At 100k products (about 120k variants) expect roughly 1.5–2.5 s and 10 full aggregations per uncached listing, and more on filter combinations that ISR cannot cache. Combined with A-3 this is the shop's ceiling. | Denormalise `products.listing_price_min`, `products.in_stock` and `products.rating_avg` as projections, updated by the existing `ProductChanged`/`StockLevelChanged` listeners. Then the listing is a plain indexed query. Serve facets for category and brand listings from Meilisearch, which already indexes these fields (`SearchFacets`). Keep the SQL path only as the outage fallback. | Code **verified**; timing **estimate** |
| **A-3** | **HIGH** | `Content/Listeners/RevalidateStockPages.php:20-28`; `RevalidateProductPages.php:18`; `RevalidateCopurchasePages.php:18`; `docs/api/revalidation.md:42`; `Content/Jobs/RevalidateStorefrontTags.php` | Every `StockLevelChanged` event sends `['products', 'product:{slug}']`. Every reservation, release, delivery and adjustment fires it. Per the contract, **every product page, every listing, the home rails and search results carry `products`**. Each event also dispatches one un-debounced HTTP job on the `index` queue, plus one `SyncProductSearch` job. | Coarse global tag; no coalescing. | **Estimate:** every order purges the whole storefront cache. With N orders per hour the ISR hit rate tends to zero during trading hours. Every crawler or visitor hit becomes an origin hit on A-2's expensive queries. This invalidates the core thesis of SYSTEM-ARCHITECTURE §3 ("crawlers always hit cached HTML"). At 1,000 orders/day × about 3 lines × 2–3 movements, that is roughly 6–9k Vercel revalidation calls and about as many index jobs per day. | Send `products` only when a product's **in-stock flag or listing price flips**. Remove `products` from PDPs: tag each PDP with its own `product:{slug}` and the tags of the products it embeds. Debounce with a `ShouldBeUnique` job keyed by tag with a short `uniqueFor` delay, so several tags are merged into one request every N seconds. Move price and stock freshness to the small uncached price/stock endpoint §3 already prescribes. | Code **verified**; impact **estimate** |
| **A-4** | **HIGH** | `database/migrations/2026_11_29_100000_create_tracking_events_table.php:27-51`; `Http/Controllers/Api/V1/Storefront/TrackingController.php:43`; `routes/console.php` | One row per browser event (`page_view`, `view_item`, `add_to_cart`…) with JSON `payload`, `ga4_response` and `meta_response`, plus one queued job per event. **No pruning schedule** exists for `tracking_events`: grep found only the contexts prune. Other tables without retention: `notification_logs`, `recommendation_events`, `ai_requests`, `inbox_messages`/media metadata, `failed_jobs`. `activitylog:clean`, `queue:prune-failed`, `sanctum:prune-expired` and `horizon:snapshot` are **not scheduled** (grep found none). | No data-lifecycle policy. | **Estimate:** at 20k sessions/day × 5 events, about 100k rows/day, which is about 36M rows per year. This would be the largest table in the database, sharing a 25%-of-RAM buffer pool (`provision.sh`) with orders. `VisitorAnalytics` streams it per request (`VisitorAnalytics.php:222-260`). Backups grow without bound. Horizon's metrics page stays empty without `horizon:snapshot`. | Define retention per table in DATABASE-DESIGN. Make `TrackingEvent` `MassPrunable` (for example 90 days, after dispatch) and roll visits into a daily summary table for Visitor analytics. Schedule `activitylog:clean`, `queue:prune-failed --hours=720`, `sanctum:prune-expired` and `horizon:snapshot` (every 5 min). | **Verified** (absence by grep); volumes **estimate** |
| **A-5** | **HIGH** (correctness at scale) | `Notification/Retargeting/RetargetingAudienceQuery.php:39,108,134,156`; `Notification/Actions/RunRetargetingCampaigns.php:67,83-85`; `Notification/Actions/SendBirthdayMessages.php:83-96` | Audiences are `orderBy(id)->limit(20000)->get()` (full models), then filtered in PHP. Birthday retargeting loads the **first 20,000 `customer_children` by id** and filters birthdays in PHP, so children with higher ids are **never** considered. Each run (every 10 min, per live campaign) also loads **every** `retargeting_sends` row of the campaign into an array, with no bound. `SendBirthdayMessages` (hourly) loads all consenting children, then runs one `exists()` and one `find()` per child (an N+1 the lazy-load guard cannot catch). | Filtering in PHP "for SQLite portability"; a fixed window instead of a keyset cursor. | Silent starvation: once more than 20k customers qualify, customers beyond the window are never messaged, or always the same 20k are re-evaluated. Memory grows with campaign history. **Estimate:** 20k hydrated `Customer` models is roughly 60–100 MB per run. | Push the date window into SQL (store `birth_month`/`birth_day`, or a computed next-birthday column). Use a keyset cursor persisted per campaign (`last_customer_id`). Replace the `$done` array with `whereNotExists(retargeting_sends …)`. Batch the `exists` checks with `whereIn`. | **Verified** (code reading) |
| **A-6** | **HIGH** | `phpunit.xml:41-42` (SQLite `:memory:`); `Reporting/Queries/Sales/PlacedOrders.php` header; `Reporting/Queries/Dashboard/PlacedOrders.php` header; `VisitorAnalytics.php:250-260`; 29 `DhakaDate`/`bucketer` uses in Reporting | Reports stream every row in the range into PHP (`cursor()`) and bucket by Dhaka day in PHP, "because … the SQL to shift it differs between MySQL and SQLite". There are **two `PlacedOrders` classes** (207 and 293 lines) with different rules: Dashboard counts cancelled orders in value; Sales excludes them from the mixes. `DailyFinancialSummary` rollups exist but Reporting never reads them. | The production query design is constrained by the test database. There is no shared reporting fact source. | **Measured (prior):** 365-day sales analytics took 2.8 s at 50k orders (SQLite). **Estimate:** about 1M orders would make this roughly 20× the rows, about 50 s+, which approaches FPM `request_terminate_timeout = 120s` (`php-fpm-pool.conf:21`). The two definitions of "placed orders" can disagree on screen. | Store `placed_on_local DATE` (Dhaka date, written at placement) with an index. Aggregate with `GROUP BY` in SQL, which is portable because no timezone shift is needed. Build daily sales/product rollups, like `DailyFinancialSummary`, for ranges over 31 days. Merge the two `PlacedOrders` into one query with explicit `includeCancelled` semantics. Run Reporting tests on MySQL (the `--group=mysql` job exists). | Code **verified**; timings **estimate** |
| **A-7** | MEDIUM | `Seo/Services/RedirectMap.php:38-75`; `Seo/Subjects/ProductSubjects.php:26-30`; `Http/Controllers/Api/V1/Storefront/Seo/SeoController.php:60` | `build()` iterates all `slug_history` and calls `subjects->for(type)->find(id)` per distinct subject. That is 3 queries per product (product + images + variants eager-load), i.e. an explicit N+1. It is cached only 300 s, `Cache::remember` without a lock (stampede), and forgotten on every redirect or slug save. The whole map is served as one JSON document. | Per-row lookup; the full map is computed on demand. | **Estimate:** 10k renamed products means about 30k queries per rebuild, on the storefront request path, every 5 min. A WooCommerce migration import of thousands of redirects makes the JSON payload very large. | Batch the subject lookup (`whereIn` per type, select only `id,slug,path` columns). Persist the resolved map to a `resolved_redirects` table on write (A→C collapsing already happens in `SaveRedirect`). Serve per-path lookups (`GET /seo/redirect?path=`) or a versioned map, and use `Cache::flexible` or a lock. | **Verified** |
| **A-8** | MEDIUM | `routes/console.php` (34 schedules, 0 `runInBackground`) | `schedule:run` executes due events **sequentially**. At 02:00 `toymart:backup` (overlap window 120 min) runs first. At 03:30 inventory reconcile and co-purchases both start; at 04:30 video lengths and `search:reindex` (a full rebuild). The every-minute tasks declared later (`inbox:follow-ups`, `inbox:broadcasts`) wait behind them in that minute's run. | Default foreground scheduling. | Nightly batches delay minute-level customer messaging and promotion boundaries. **Estimate:** a full reindex at 100k products is minutes long. Single scheduler host. | `->runInBackground()` on every long command (backup, reconcile, copurchases, reindex, sitemaps, location sync), or convert them to queued jobs on a `long` queue (see A-1). Stagger the start times. | **Verified** |
| **A-9** | MEDIUM | `ops/provision/templates/env.production.example:68-71`; `config/filesystems.php`; `Seo/Services/SitemapBuilder.php:57`; `Support/MpdfCache.php:23`; `ops/provision/provision.sh:303-309` | `FILESYSTEM_DISK=local`, `MEDIA_DISK=public` (local), `MEDIA_ORIGINALS_DISK=local`. Sitemaps are written to `Storage::disk('local')`. Meilisearch, MySQL and Redis are all bound to 127.0.0.1 on the **same VPS** (a "2–4 GB VPS" per `provision.env.example`). `BACKUP_DISK=backups` is local by default; the template's own comment says "NOT off-host". | Single-box topology. | A second app node would serve different media and sitemaps. The box is a single point of failure for DB, cache, queue, search and media, and backups share its fate. Vertical scaling only. | Move media and sitemaps to S3/R2 (`league/flysystem-aws-s3-v3` is already installed; Inbox already uses R2). Make off-host backups a launch gate. Document the path to a 2-node plus managed-DB topology in SYSTEM-ARCHITECTURE §2. | **Verified** |
| **A-10** | MEDIUM | `Catalog/Actions/RebuildProductCopurchases.php:36-69` | The self-join of `order_items` over 180 days is filtered with `COALESCE(o.placed_at, o.created_at) >= ?`, which is non-sargable, so the orders index is unused. All pairs are materialised in PHP. Then `DELETE` everything and re-insert in **one transaction**. It reads `orders` by raw table name to evade deptrac. | Full recompute; no incremental path. | **Estimate:** pair count grows with basket size squared. At 1M orders, millions of pairs: a long transaction, undo-log growth, and a purge of `products` (A-3) every night. | Filter on `placed_at` (set it on every order) with the index. Compute incrementally per day. Swap via `RENAME TABLE` on a shadow table. Keep the top-K per product only (the resolver caps at 1 anyway, rule 25b). | **Verified** |
| **A-11** | MEDIUM | `Ai/Drivers/AnthropicDriver.php:82` (`timeout 120`, `maxRetries 2`); `GeminiDriver.php:45`; `OpenAiDriver.php:44`; `Http/Controllers/Api/V1/Admin/Ai/ProductCopyController.php:33`; `GrowthAdvisorController.php:53,79`; `php-fpm-pool.conf:21` (`request_terminate_timeout = 120s`) | AI calls run **synchronously inside admin HTTP requests**. The worst case is 120 s × 3 attempts. FPM kills the request at 120 s, after the provider may already have billed. | Synchronous design for long LLM calls. | Tied-up FPM workers on a small box (`PHP_FPM_MAX_CHILDREN` is computed from RAM). Lost results and possibly unlogged spend when killed. | Queue the AI jobs and poll, or stream. At minimum, set HTTP-path timeouts to about 45 s with 0 retries, and keep 120 s only for queued jobs. | **Verified** (config) |
| **A-12** | MEDIUM | `ops/provision/provision.sh:308-309` | Redis runs `maxmemory-policy noeviction` at `RAM/8` for queue, cache, session and locks together. | One Redis serves both a cache (evictable) and a queue (must never evict). | When the cache fills, **all** writes fail with OOM, including queue pushes (checkout's after-commit jobs) and session writes. | Use `volatile-lru`: queue and session keys have no TTL, cache entries do. Or run separate Redis DBs/instances with their own policies. Alert on `used_memory`. | **Verified** config; failure mode **suspected** |
| **A-13** | MEDIUM | `config/horizon.php:40-47`; `Customer/Listeners/RefreshAggregatesOnOrderChange.php:20`; `ProcessProductImport` (`reports`, 1800 s); `SendScheduledReport` (`reports`, 300 s); `Content/Jobs/RevalidateStorefrontTags.php:47`; `MEDIA_QUEUE=index` | The `reports` queue (max 2 processes) mixes customer aggregate refreshes, which are user-visible and run on every order, with 30-minute imports. The `index` queue (max 3) mixes storefront revalidation, search sync and image renditions (120 s each). | Queues are grouped by kind of work, not by latency class. | During an import or bulk image upload, customer aggregates and storefront freshness stall for minutes. | Use latency-class queues: `realtime` (revalidate, aggregates), `index` (search), `media` (renditions), `long` (imports, reports, AI briefs) on its own connection (A-1). | **Verified** |
| **A-14** | LOW | `composer.json` | Grep of `app config routes database` found 0 uses of `barryvdh/laravel-dompdf` (the code deliberately uses mPDF; see `OrderInvoicePdf.php:25`), `spatie/laravel-medialibrary` (the app has its own `Media` model) and `propaganistas/laravel-phone` (rule 30 says not to rely on libphonenumber). Both `predis` (configured `REDIS_CLIENT=predis`) and the `php8.4-redis` extension are installed. | Leftover dependencies. | Attack surface, install size, confusion. predis is slower than phpredis. | Remove the three packages (check `resources/views` and `tests` first). Switch to `REDIS_CLIENT=phpredis`, since the extension is already provisioned. | **Verified** by grep |
| **A-15** | LOW | `Fulfilment/Drivers/Redx/RedxClient.php:30-73` ≈ `Carrybee/CarrybeeClient.php:30-77` ≈ `PathaoClient.php:219`; `Steadfast` inline `:643` | `send()`/`request()` are line-for-line identical apart from the exception class and config key. | Copy-paste per driver. | Fixes (e.g. a new 429 rule) must be made four times. | Use an `AbstractCourierClient` (or a trait) parameterised by exception factory and config prefix. Extract `SteadfastClient` for symmetry. | **Verified** |
| **A-16** | LOW | `Fulfilment/Services/CourierCircuitBreaker.php:36-47` | The circuit breaker exists only for couriers. Its failure count is a non-atomic `get`+`put` (a race between workers). Each success writes a `system_heartbeats` row (`SystemHeartbeat::beat`). | Feature-local implementation. | SMS, WhatsApp, BD Courier, AI and Meilisearch outages are retried into the queue without back-pressure. Undercounting under concurrency. | Promote it to `App\Support\CircuitBreaker` (keyed, `Cache::increment`). Reuse it in the Notification, Risk (BD Courier), Ai and Search drivers. | **Verified** |
| **A-17** | LOW | `Catalog/Media/Services/ProductImageMediaBackfill.php:53` | `DB::transaction` inside a Service (rule 3). The other 19 non-Action hits are `transactionLevel()` guards. | One-off backfill code. | Rule drift. | Move it to an Action or a command. | **Verified** |
| **A-18** | LOW | `Inbox/Queries/ConversationList.php:115-133`; `counts()` `:61-71` | Leading-wildcard `LIKE '%…%'` across `customers.name`, `customers.phone` and `orders.number`, plus 7 `COUNT` queries per inbox load. The admin polls every 15–30 s (`resources/js/admin/features/inbox/api.ts:78,102`). | No search index for admin lookups. | **Estimate:** full scans of `customers` per keystroke at 1M customers. Small staff count limits the blast radius. | Use the phone digits suffix column/index for phone search, a prefix match for order numbers, and a cached counts query (or a single `SUM(CASE…)`). | **Verified** |
| **A-19** | LOW | `Models/Setting.php:39-44`; 36 `*Settings` classes, 15 querying `Setting::query()` directly | Settings are read uncached, one query per key. Each `*Settings` class reimplements group/key/default/validation handling. | No shared typed-settings base. | Repeated queries per request. Duplicated code. | A `SettingsGroup` base class that loads a group with one query, is memoised per request and cache-busted on `Setting::put`. | **Verified** |
| **A-20** | LOW | `Domain/Payment/Actions/VerifyPayment.php`, `Domain/Inventory/Actions/ReserveStock.php`, `Domain/Loyalty/Services/LoyaltyInvariant.php`, `Domain/Tracking/Destinations/LogTrackingDestination.php`, `Domain/Payment/Gateways/NullGateway.php` | Referenced only by tests, never by `app/` or `config/` (class-name grep). | Superseded code kept alive by its tests. | Dead weight; misleading for readers. NullGateway is intentional (rule 33a). | Delete VerifyPayment and ReserveStock (or document them as public use cases). Keep NullGateway. LoyaltyInvariant may belong in a build check. | **Suspected** (container string resolution not ruled out) |

### Positive findings (verified, kept as-is)

- **Webhook ingress** stores a receipt and queues processing. The order is verify signature → `insertOrIgnore` by body hash → dispatch (`Inbox/Actions/ReceiveInboxWebhook.php:44-73`). It is idempotent and does no work in the request.
- **Courier status polling** is capped (`max_per_run` 300), chunked, grouped per provider, skips open circuits, and is queued (`PollCourierStatusesCommand.php:30-63`).
- **Search sync** is after-commit, chunked and retried with backoff. Scout auto-sync is disabled in favour of explicit jobs. A nightly swap-rebuild repairs drift.
- **Every external HTTP client has explicit `timeout`**, and most also have `connectTimeout` (16 Http-facade files checked; all courier, payment, AI and Meta drivers).
- **Every schedule is `onOneServer()`**, and every long one is `withoutOverlapping()`, so multi-node cron is already safe once a shared cache exists.
- **Revalidation job**: HMAC signing, 4xx not retried, 5xx backoff, after-commit.
- **N+1 guard** in every test, with an empty allowlist.

---

## 5. Scalability assessment by growth axis

| Axis | Current behaviour | Breaks first at (estimate) | Evidence |
|---|---|---|---|
| 100k products | Listing and facet aggregation over the whole catalogue, ×10 per request | Listing latency in seconds; home-rail resolution | A-2 |
| High order rate | Each stock change purges `products` and with it the whole storefront ISR | ISR hit rate falls during trading hours, and A-2 is exposed to all traffic | A-3 |
| 1M orders | Reports stream rows into PHP; co-purchase rebuild does a full self-join | 365-day reports approach the FPM timeout | A-6, A-10 |
| 10M stock movements / ledger rows | Not reviewed in depth (other auditors). Invariant checks (`inventory:reconcile`, `finance:verify`) run nightly. | Sum-based invariant checks over all rows grow linearly | — |
| 10M inbox messages / tracking events | No retention; analytics read raw events | Table and backup growth; buffer-pool pressure | A-4 |
| Concurrent checkout | **Measured (prior):** 50 and 100 simultaneous checkouts on MySQL 9.3, 0 deadlocks, no oversell | Hot rows: per-variant stock and order counter (by design) | LOAD-AND-CONCURRENCY F-1, F-2, F-6 |
| Horizontal scale | Schedules are `onOneServer`; Redis-backed cache, session and locks | Local media and sitemap disks, single-box services | A-9 |
| Queue throughput | 7 single-queue supervisors, 1–5 processes | `retry_after` duplicates; latency classes mixed | A-1, A-13 |

---

## 6. Reusable-service opportunities

Only those with at least two existing consumers are listed.

1. **`App\Support\CircuitBreaker`**: generalise `CourierCircuitBreaker` with atomic increments. Consumers: couriers, SMS/WhatsApp gateways, `BdCourierClient`, AI drivers, Meilisearch (A-16).
2. **`AbstractCourierHttpClient`**: shared `send()`/`request()` with transport/auth exception mapping. Consumers: Pathao, RedX, Carrybee, Steadfast (A-15). The AI side already has `Ai/Drivers/HttpErrors.php`, so the same idea could make one `Support\Http\ProviderResponse` helper for both.
3. **`SettingsGroup` base**: one query per group, memoised per request, a typed default map. Consumers: 36 `*Settings` classes (A-19).
4. **One `ChecksConnection` contract and one `ConnectionCheck` DTO** for Fulfilment and Payment, and for Inbox/AI, which have their own test-connection Actions.
5. **`DebouncedRevalidation`**: a unique-by-tag job with a short delay, replacing direct `RevalidateStorefrontTags::dispatch` in 6+ listeners (A-3).
6. **`ReportingFacts`**: a single placed-orders and delivered-lines fact source on `placed_on_local`, used by Dashboard, Sales, Customer, Marketing and Visitor analytics (A-6).
7. **`Prunable` policy per append-only telemetry table**, through `model:prune`, which is already used for two models (A-4).
8. **`maskEmail` duplication**: `Notification/Actions/QueueOrderNotification.php:197` and `Http/Resources/Admin/Customers/CustomerProfileResource.php:161`. Move it to `App\Support\Logging\RedactSensitiveData` or `Support\Masking`.

### Proposed folder changes (justified only)

- Move `app/Http/Integrations/IntegrationHub.php` to `app/Domain/Monitoring/Queries/IntegrationStatus.php`.
- Move `app/Http/Controllers/Api/V1/Admin/BookingQueue/BookingQueueReadModel.php` to `app/Domain/Fulfilment/Queries/`.
- Move `OrderProblems` to `app/Domain/Ordering/Queries/`.

  This lets jobs, commands and AI tools reuse them without depending on Http (§2.2 point 3).
- Move the PDF renderers (`OrderInvoicePdf`, `CourierLabelPdf`, `ProductLabelPdf`) to `app/Domain/Invoicing/Pdf/` (or `Fulfilment/Labels/`). They are services, not controllers.
- Split `ApiServiceProvider` into `RateLimitServiceProvider` and `OpenApiServiceProvider`.
- No domain re-split is proposed. The modular-monolith layout is appropriate. A package-per-module split is not justified at this size.

---

## 7. Scores

| Dimension | Score | Evidence |
|---|---|---|
| **Architecture** | **7/10** | Strengths: clean domain layout; 0 Domain→Http and 0 Support→app imports; Actions own transactions (19 of 20 exceptions are guards); driver pattern proven by four couriers; all queued cross-domain effects after-commit; idempotent webhook ingress. Deductions: deptrac cannot see reads vs writes, and raw table names bypass it; Http-layer read models; messaging domains outweigh the core. |
| **Scalability** | **4/10** | Strengths: concurrency correctness measured on MySQL. Deductions: the cache strategy (A-3) and the listing query (A-2) undermine each other; single-box topology with local media (A-9); no data retention (A-4); PHP-side report bucketing (A-6); `retry_after` duplicates (A-1). |
| **Performance (backend)** | **6/10** | Strengths: measured endpoint profile with lazy loads at 0; indexes reviewed; explicit timeouts everywhere. Deductions: per-request whole-catalogue aggregation; explicit N+1s outside the guard's reach (A-5, A-7); synchronous AI in FPM (A-11); serial scheduler (A-8). |
| **Maintainability** | **7/10** | Strengths: strong doc comments explaining *why*; consistent naming; strict types; tests per race. Deductions: 34 schedules, 7 queues, 36 settings classes; two `PlacedOrders` with different semantics; stale doc comments (IntegrationHub); three unused composer packages. |
| **Reusability** | **6/10** | Strengths: `Support` is small and pure (`Money`, `PhoneNumber`, `DhakaDate`, `StorefrontUrl`); registries for drivers. Deductions: copy-paste courier clients; circuit breaker, settings access and connection checks reimplemented per area; business read models trapped in Http. |

---

## 8. Recommended order of work

1. **A-1.** A config-only fix plus a guard test. Do it before any production import.
2. **A-3 and A-2 together.** Narrow the `products` tag and debounce it; denormalise the listing projection, or move listing facets to Meilisearch.
3. **A-4.** Retention policy and the missing housekeeping schedules.
4. **A-6.** `placed_on_local` column, SQL aggregation, one `PlacedOrders`.
5. **A-5.** Fix the retargeting starvation, which is silent today.
6. **A-9, A-12, A-13.** The infrastructure items for the deployment-readiness checklist.
7. The LOW items, opportunistically, alongside the reuse extractions in §6.
