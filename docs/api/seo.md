# SEO plumbing (Phase 7 — S-01…S-04, P-06c)

Owner of this contract: the SEO module (`app/Domain/Seo`, `toymartbd-storefront/lib/seo/**`,
`resources/js/admin/features/seo/**`). Every storefront template and every content entity uses
these helpers; nothing builds its own `<head>`, JSON-LD, sitemap entry or redirect.

## 1. Entity types

`seo_meta.seoable_type` and `slug_history.sluggable_type` hold a short morph key, never a class name:

| type | storefront path (locale-independent) | provider (`app/Domain/Seo/Subjects/`) |
|---|---|---|
| `product` | `/products/{slug}` | `ProductSubjects` — live = active, published, online-store channel |
| `category` | `/categories/{slug}` | `CategorySubjects` — live = active |
| `brand` | `/brands/{slug}` | `BrandSubjects` — live = active |
| `page` | `/{slug}` (site root) | `PageSubjects` (CMS `CmsPage::MORPH`) — live = published, `published_at` reached. A slug may not be a storefront route's first segment (`CmsPage::RESERVED_SLUGS`); the old `/pages/{slug}` URLs redirect permanently (storefront `next.config.ts`) |
| `blog_post` | `/blog/{slug}` (article) · `/guides/{slug}` (buying guide) | `Content\Blog\Seo\BlogPostSeoSubjects` (`BlogPost::SEO_TYPE`) |
| `blog_category` · `blog_tag` · `blog_author` | `/blog/category/{slug}` · `/blog/tag/{slug}` · `/blog/author/{slug}` | `Content\Blog\Seo\Blog{Category,Tag,Author}SeoSubjects` — live = at least one live post |
| `home` | `/` (singleton: id `1`, slug `home`) | `Invoicing\Seo\HomeSeoSubjects` — always live, no sitemap rows (the builder lists `/` itself). Defaults are Site & branding: title `{site name}{separator}{tagline}` (absolute), the branding description, the branding share image — the storefront's head before the document existed. A branding save purges `home:home` |

Blog archives are in the SEO panel (admin Blog → Categories / Tags / Authors, when editing one),
the `blog` sitemap partition (both locales, hreflang) and the storefront archive `<head>`.

**One write path.** `seo_meta` is written only by `Seo\Actions\SaveSeoMeta` (`handle()` for the
panel, `write()` for SaveProductWithSeo / SaveCmsPageWithSeo, and the `Seo\Contracts\SeoMetaStore`
contract — `merge()` / `forget()` — for the blog editor). `slug_history` is written only by
`RecordSlugChange` (directly, or via the `SlugChanged` event). Content depends on Seo only
through `SeoContracts` and Seo events (deptrac), so there is no Content ↔ Seo cycle.

**Title separator.** `config/seo.php` `title_separator` (default `" | "`, owner decision open) ends
every server default title (`SiteTitle::of()`); the storefront reads the same value from
`GET /storefront/seo/settings` for its layout template, so a title never carries two suffixes.
Bangla serves the path at the root and English the same path under `/en` (rules 35, 37; owner decision 2026-11-25 — `App\Support\StorefrontUrl`). The path a provider returns is the truth;
the table is the default.

### Plugging a new entity in (pages, posts, guides)

`App\Domain\Seo\Contracts\*` is its own deptrac layer (`SeoContracts`) that every domain may use.

```php
use App\Domain\Seo\Contracts\SeoSubject;          // readonly DTO
use App\Domain\Seo\Contracts\SeoSubjectProvider;  // interface

final class PageSeoSubjects implements SeoSubjectProvider
{
    public function type(): string { return 'page'; }
    public function find(int $id): ?SeoSubject { ... }            // any status (admin panel)
    public function findBySlug(string $slug): ?SeoSubject { ... } // any status
    public function live(): iterable { ... }                      // published only — feeds the sitemap
    public function liveSlugs(array $slugs): array { ... }        // which of these slugs are live now
}

// SeoSubject(type, id, slug, path, name, nameBn, description, descriptionBn, image, isLive, updatedAt)
```

Register it in a service provider: `$this->app->tag([PageSeoSubjects::class], SeoSubjectProvider::TAG);`

**Slug changes.** Dispatch `App\Domain\Seo\Events\SlugChanged($type, $id, $oldSlug, $newSlug, $wasLive, $actorId)`
from your Action when a slug changes (it implements `ShouldDispatchAfterCommit`). The Seo listener
writes `slug_history` (only when `$wasLive`), re-points older rows so a redirect is always one
hop, and deletes any row whose `old_slug` is now live again. Products keep writing it in their own
transaction (`SaveProductWithSeo`); categories and brands are recorded from `CategoryChanged` /
`BrandChanged` (`previousSlug`).

## 2. Admin API (`/api/v1/admin/seo/*`, `seo.view` to read, `seo.manage` to write)

| Method | Path | |
|---|---|---|
| GET | `/seo/meta/{type}/{id}` | `SeoDocument`: stored overrides (null = unset), server defaults, both-locale SERP previews, URLs, and `checklist` — the SEO score (`SeoDocuments::checklist`: both titles and descriptions fit, focus keyword in title/description, share image, indexable), computed on the saved document |
| PUT | `/seo/meta/{type}/{id}` | save the whole document (`SaveSeoMetaRequest`); returns `SeoDocument`; revalidates the page |
| POST | `/seo/serp-preview` | `{title, description, url, locale}` → measured + truncated preview for unsaved text |
| GET | `/seo/redirects` | manual redirects; `filter[q]`, `filter[status_code]`, `filter[is_active]`, `sort` ∈ `from_path,-hit_count,-last_hit_at,-created_at` |
| POST | `/seo/redirects` | create (conflict-checked, chain-collapsed) |
| PATCH | `/seo/redirects/{id}` | update |
| DELETE | `/seo/redirects/{id}` | delete |
| POST | `/seo/redirects/import` | CSV `from_path,to_path,status_code[,note]` (multipart `file`, ≤ 2,000 rows); all-or-nothing. 200 `{created, updated, errors: []}`, or a 422 `validation-error` problem whose `errors[]` are `{line, field, message}` with `created: 0, updated: 0` alongside (audit S-10) |
| GET | `/seo/slug-history` | automatic redirects from slug changes (read-only); `filter[type]` |
| GET | `/seo/sitemap` | last build: files (type, locale, part, url count), generated_at, errors |
| POST | `/seo/sitemap/regenerate` | queue a rebuild (202) |
| GET | `/seo/robots` | `{content, default_content, sitemap_url, served}` |
| PUT | `/seo/robots` | `{content}` — validated directive by directive |
| GET | `/seo/search-console/settings` | `SearchConsoleSettings` (never the key itself) |
| PUT | `/seo/search-console/settings` | save property, verification code, service-account JSON (encrypted), `demo_mode` |
| POST | `/seo/search-console/test` | `{success, message, reason}` — `message` is a fixed translated sentence, never Google's text; `reason` ∈ `connected, demo_mode, no_credentials, no_property, auth_failed, no_access, provider_error, unreachable` |
| GET | `/seo/search-console/performance` | `?days=` 7–90 (clamped, default 28), `?refresh=1` skips the 1-hour cache at most once a minute store-wide. Demo mode → made-up figures with `is_demo: true`. Otherwise Google's figures, `clicks_change`/`impressions_change` against the previous period of the same length; **409 `search-console-not-connected`** when not connected, **503 `search-console-unavailable`** (`errors[0].message` = reason) when Google fails — never demo figures in their place (audit S-3) |
| POST | `/seo/search-console/submit-sitemap` | `{status: submitted (demo) \| success \| error, message, reason, submitted_at}`; 409 `search-console-not-connected` when not connected and demo mode is off |

`SeoDocument` fields: `type, id, slug, path, urls{en,bn}, is_live`, the stored overrides
(`title, title_bn, description, description_bn, og_title, og_title_bn, og_description,
og_description_bn, og_image, canonical_url, robots, sitemap_exclude, twitter_card,
focus_keyword`), `defaults{title,title_bn,description,description_bn,og_image}`,
`serp{en,bn}` (each `{title, title_display, title_px, title_max, title_truncated, description,
description_display, description_px, description_max, description_truncated, url_display}`).
Truncation is computed on the server at Google's desktop pixel metric (`SerpMeasure`), never in the client.

### Redirect rules (enforced in `App\Domain\Seo\Actions\SaveRedirect`)

- Paths are locale-independent: `/en/x` (and a legacy `/bn/x`) is stored as `/x` and the redirect applies in both locales.
- `from_path` must start with `/`, no query or fragment, ≤ 512 chars, and must not be a **live** URL
  (a live product/category/brand/page/article/guide, or a reserved route such as `/`, `/cart`, `/checkout`).
- `to_path` is a path starting with `/` or an absolute `https://` URL; `from_path ≠ to_path`.
- **No loops:** following the target through existing redirects must not reach `from_path`.
- **No chains:** a target that is itself redirected is stored as its final target, and redirects
  that pointed at the new `from_path` are re-pointed to the new target. A → B → C is stored A → C.
- `status_code` ∈ 301 | 302. `hit_count` / `last_hit_at` count storefront hits.

**Share image.** `og_image` is an absolute URL; the admin panel fills it from the Media Library (the image's `large` rendition) or takes a pasted one. `https` only in production; `http` is accepted elsewhere because local media is served over http.

## 3. Storefront API (`/api/v1/storefront/*`, `storefront:read`)

| Method | Path | Cache tags (storefront) |
|---|---|---|
| GET | `/seo/{type}/{slug}` | `seo`, `{type}:{slug}` (e.g. `product:x`, `page:x`, `blog_post:x`) — effective SEO for **both** locales (404 when not live) |
| GET | `/seo/settings` | `seo`, `seo-settings` — `{site_name, title_separator}` (config/seo.php) for the layout title template |
| GET | `/redirects` | `redirects` — the whole collapsed map `{redirects: [{id, from, to, status}]}` |
| POST | `/redirects/{id}/hit` | — counts one hit (fire-and-forget from the proxy) |
| GET | `/sitemaps/{file}` | `sitemaps` — `sitemap.xml` (index) or `sitemap-{type}-{en|bn}-{n}.xml` |
| GET | `/robots` | `robots` — `text/plain` |

`GET /seo/{type}/{slug}` →
```json
{ "type": "product", "slug": "lego-city-fire-truck", "path": "/products/lego-city-fire-truck",
  "robots": { "index": true, "follow": true }, "canonical_url": null, "sitemap_exclude": false,
  "twitter_card": "summary_large_image", "og_image": "https://…/1200.webp",
  "en": { "title": "…", "description": "…", "og_title": "…", "og_description": "…" },
  "bn": { "title": "…", "description": "…", "og_title": "…", "og_description": "…" },
  "updated_at": "2026-11-28T10:00:00+06:00" }
```
Every text value is already the effective one (override, else the server default). `title` is a
complete `<title>` (it already carries the site name) — use it as `title.absolute`.

## 4. Storefront helpers (`toymartbd-storefront/lib/seo/`)

- `metadata.ts` — `buildMetadata(input)` plus one function per template: `homeMetadata`,
  `listingPageMetadata` (category / brand / toys, pagination + facets), `productMetadata`,
  `contentMetadata` (page / article / guide — all `blog_post` posts share one type), `searchMetadata` (noindex), `privateMetadata`
  (cart / checkout / account / order pages — noindex), `trackMetadata`. Every result carries
  canonical, `hreflang` bn + en + `x-default` (the Bangla URL), robots, Open Graph (per-locale title/description,
  `og:locale` `en_US` / `bn_BD` + alternate) and Twitter.
- `jsonld.ts` — `productJsonLd`, `breadcrumbJsonLd`, `organizationJsonLd`, `websiteJsonLd`
  (with `SearchAction`), `articleJsonLd`, `faqPageJsonLd`, and `JsonLd` (`components/seo/JsonLd.tsx`)
  to render them. `validate.ts` checks Google's required/recommended properties per type and is
  run against every template in the unit tests.
- `fetch.ts` — `getSeo(type, slug)` (server-only, tag-cached).
- `redirects.ts` — pure `resolveRedirect(map, pathname)` used by `proxy.ts` (301/302 in both locales).

Pages that are not wired yet carry a `// SEO: agent 4` marker.

## 5. Sitemaps and robots

- `App\Domain\Seo\Jobs\GenerateSitemaps` runs daily at 03:00 Asia/Dhaka, on demand from
  the admin, and **automatically after a content change**: `QueueSitemapRebuild` listens to
  `ProductChanged`, `CategoryChanged`, `BrandChanged`, `CmsPageChanged`, `SitemapStale` (raised by
  every blog purge) and `SeoPagesStale` carrying `seo` (a changed SEO document), and queues the job
  120 s later. The job is unique until it starts, so a burst of edits makes one build and an edit
  during a build queues the next; `WithoutOverlapping` keeps two builds from swapping files at once.
  Stock changes do not trigger it (they add or remove no URL). The nightly, on-change and admin
  rebuilds need a queue worker on `index` (on Hostinger: the cron `queue:work`, `DEPLOYMENT.md`
  §11). **The index never waits on that worker:** when the storefront asks for `sitemap.xml` and
  the file is missing (never built, or deleted), the API builds it inside the request under a cache
  lock (`seo:sitemaps:inline`; a concurrent request waits up to 30 s and reads the result), purges
  the storefront's copies and answers 200 (2026-12-06: with the queue not running, the live sitemap
  answered 503 for days). It writes `storage/app/private/sitemaps/` atomically: an index `sitemap.xml` and
  `sitemap-{partition}-{locale}-{n}.xml` — the partition is the path's first segment (`static,
  products, categories, brands, blog, guides`), and `pages` for a one-segment CMS page path (`/about`) × `en, bn`, chunked at 50,000 URLs. Every `<url>` has `<lastmod>` and `xhtml:link`
  alternates for `bn`, `en` and `x-default` (the Bangla, unprefixed URL). In the `bn` files `<loc>` is the
  root path (`/products/x`), in the `en` files `/en/products/x`; the file names keep their `-bn-`/`-en-`
  partition. Excluded: not live, `robots` noindex,
  `sitemap_exclude`, a `canonical_url` override (the page canonicalises elsewhere), products not in
  the online store channel.
  The `static` partition lists `/`, the listing roots (`/toys`, `/categories`, `/brands`, plus
  `/blog` and `/guides` when they have posts) and the storefront's own indexable routes
  (`SitemapBuilder::STATIC_PAGES`: `/delivery-charge`, `/flash-sale`, `/track`, and `/about`
  while no live CMS `about` page lists it in `pages`). **A URL the served robots.txt blocks is never
  listed** (`RobotsTxt::allows()`, Google's longest-match rules, checked per locale path).
- The storefront serves `/sitemap.xml`, `/sitemaps/{file}` and `/robots.txt` from these
  endpoints (cached, tags `sitemaps` / `robots`). `robots.txt` always ends with
  `Sitemap: {STOREFRONT_URL}/sitemap.xml`; the admin editor accepts only `User-agent`, `Allow`,
  `Disallow`, `Sitemap`, `Crawl-delay`, `Content-Signal` and comments.
- **Content-Signal** (contentsignals.org): the served robots.txt always declares how agents may use
  the pages, in the `User-agent: *` group — by default
  `Content-Signal: search=yes, ai-input=yes, ai-train=no` (owner decision 2026-12-06:
  search and AI answers yes, model training no; `RobotsTxt::CONTENT_SIGNAL`). An edited file that
  declares its own line keeps it; one without gets the default after the `*` group's agent lines,
  or a new `User-agent: *` / Content-Signal / `Allow: /` group at the top when there is no `*`
  group (the `Allow: /` keeps it from merging into the next group). The editor validates the value:
  `search`, `ai-input`, `ai-train`, each once, `=yes` or `=no`.

## 5a. llms.txt and Markdown for AI agents

- `GET /api/v1/storefront/llms` (`App\Domain\Seo\Services\LlmsTxt`) renders a Markdown summary
  of the shop per llmstxt.org: the site name, the homepage's effective English description as the
  quote, a fixed line on the two locales, then **Shop** (listing roots), **Categories**,
  **Brands**, **Buying guides**, **Blog**, **About the shop** (CMS pages), **Help** and
  **Optional** (the sitemap). Pages come from the same SEO subjects as the sitemap and pass the
  same `inSitemap()` test, so nothing noindex, excluded, canonicalised elsewhere or blocked is
  linked. Links are English (`/en/…`); products are not listed one by one (the sitemap has them);
  each section is capped at 40, newest first.
- The storefront serves it at `/llms.txt` (text/plain) and `/index.md` (text/markdown), cached
  under tags `llms` **and** `sitemaps`, so the automatic sitemap rebuild after a content change
  (§5) refreshes it too. If the API cannot answer, a minimal fallback is served, never a 5xx.
- **Content negotiation:** a request for `/` or `/en` whose `Accept` prefers `text/markdown`
  (q ≥ that of `text/html`; a wildcard never counts) is rewritten by the proxy to `/index.md`.
  Both answers carry `Vary: Accept`. Only the homepage negotiates so far.
- **Link header:** the homepage (HTML, both locales) sends RFC 8288
  `Link: </index.md>; rel="alternate"; type="text/markdown", </llms.txt>; rel="describedby"; type="text/plain", </sitemap.xml>; rel="sitemap"; type="application/xml"`.

## 5b. MCP server, WebMCP and agent readiness (storefront, 2026-12-06)

From an agent-readiness audit of smartjunior.com.bd. All in the storefront repo:

- **MCP server** — `POST {STOREFRONT_URL}/api/mcp` (`lib/mcp/`): Streamable HTTP, stateless, one
  JSON-RPC message per request, JSON answers, no sessions or SSE (`GET` is 405). Read-only tools
  `search_products`, `get_product`, `list_categories`, `get_store_info`, over the same server-side
  reads the pages use (the API token never leaves the server; search forwards the caller's IP, so
  Laravel's per-IP limits apply per agent). Prices are the API's BDT strings; a contact value still
  a design sample is never returned. CORS `*`, no credentials — the data is public.
- **MCP Server Card** (SEP-2127, final schema `…/schemas/v1/server-card.schema.json`: top-level
  `name`/`version`/`description`, endpoint in `remotes[]`) at `/.well-known/mcp/server-card.json`
  and `/api/mcp/server-card`. It also carries the SEP-1649 draft's `serverInfo`, `protocolVersion`,
  `transport` and `capabilities` (the same capabilities `initialize` returns), because audit tools
  still check the draft (2026-12-06: the card failed for "missing capabilities" without them).
- **WebMCP** — a page whose browser exposes `document.modelContext` (or the older
  `navigator.modelContext`) loads `public/webmcp.js`, which registers the same tools from
  `tools/list` and calls `/api/mcp`. Every other visitor runs one inline check and downloads
  nothing, so the JS budgets are untouched. The loader is a `next/script` (runtime-injected, which
  the nonce pages' `'strict-dynamic'` allows).
- **Structured data** — the home page adds an `ItemList` per product rail; `Organization` carries
  `email` and `sameAs` from the Business settings' social profile URLs (store-info
  `facebook_url`, `instagram_url`, `youtube_url`, `tiktok_url`). `telephone`/`address`/`email`
  appear only once the owner sets real values (samples are never emitted).
- **Page weight** — repeated icons come from a per-document SVG sprite; the route-level not-found
  boundary (Next embeds it in every page's RSC payload) is hero-only; the product card's long
  class lists are `@utility` bundles. Home on local data: 1,928 KB → 1,153 KB.

## 6. Revalidation tags added

`seo` (any SEO document), `{type}:{slug}` for every type (`page:x`, `blog_post:x` alongside the catalogue's `product:x`), `redirects`, `sitemaps`, `robots`, `llms` (the storefront's llms.txt copy; it is purged with `sitemaps` too). Categories and brands keep their `category:`/`brand:` tags.
