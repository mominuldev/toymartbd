# Smart Junior — Storefront Rebrand Design

**Status:** Design complete in Figma; not yet built · **Recorded:** 2026-11-23
**Owner decision (2026-11-23):** the storefront is being **rebranded to Smart Junior** using this design. It replaces the Toy Mart storefront look; it is not a second store or a theme.

**Figma file:** [Smart Junior](https://www.figma.com/design/2b6PVOOapPbcaKYIdHWZup/Smart-Junior?node-id=14-292) · file key `2b6PVOOapPbcaKYIdHWZup` (Decent Themes team)

This is a **separate file** from the Toy Mart design file `PWZp5VzEgEEf5N2Y38lGIh`. For the storefront, this file is now the source of truth. The admin keeps its existing design (Theme B, in the Toy Mart file) unless the owner says otherwise.

---

## 1. Identity

| | |
|---|---|
| Name | **Smart Junior** |
| Tagline | Play • Learn • Grow |
| Range | Kids' products, educational toys, soft toys, essentials |
| Tone | Pastel, premium, not childish |
| UX reference | Khel Napati (khelnapati.com): we took its patterns, not its look |
| Logo | A smiling squircle with a two-leaf sprout. Variants: Full Light, Full Dark, Mark, Stacked (component `5:51`) |
| Icons | Phosphor (bold / fill), 24 px (`4:2`). This matches the existing rule: Phosphor, never Lucide |
| Photography | **Product photos in the file are AI placeholders.** The Product Card tints them with a pastel MULTIPLY fill. Real photos replace them at build time |

### 1.1 Typography

| Role | Family | Styles (Figma `SJ/...`) |
|---|---|---|
| Display, headings, prices | **Bricolage Grotesque** | `Display/L` 52/800 · `Heading/H1` 40/700 · `H2` 32/700 · `H3` 24/700 · `H4` 20/600 · `Price/M` 18/700 |
| UI and body | **Plus Jakarta Sans** | `Body/L` 16 · `Body/M` 14 · `Body/S` 13 · `Label/L` 16/700 · `Label/M` 14/600 · `Label/S` 12/600 · `Title/Card` 15/600 · `Caption` 12/500 · `Overline` 12/800, +8 tracking |
| Bangla | **Anek Bangla** | The `৳` sign is its own Anek Bangla text node |

The CLAUDE.md rules still apply in code. Bangla gets about 1.15× the line-height through `.lang-bn` (rule 38). Numerals are Western in both locales (rule 36).

### 1.2 Colour (light, from the Figma variables)

| Token | Hex | Use |
|---|---|---|
| `action/primary` | `#12806f` | **Lagoon teal**: the action colour |
| `action/primary-soft` | `#e7f6f3` | Soft button and selected fills |
| `action/accent` · `brand/play` | `#ff7a59` | Coral accent |
| `brand/learn` | `#4a9bf0` | Sky |
| `text/primary` · `bg/inverse` | `#1e2140` | Navy ink |
| `text/secondary` | `#3a3f63` | |
| `text/muted` · `icon/muted` | `#676c8e` | |
| `text/brand` | `#0c6457` | |
| `text/success` | `#1e7a48` | |
| `text/on-butter` | `#7a5600` | |
| `bg/canvas` | `#fffcf7` | Warm off-white page |
| `bg/surface` | `#ffffff` | Cards, panels |
| `border/default` | `#d4d6e3` | |
| `border/subtle` | `#ecebf2` | |
| `icon/star` | `#ffc94a` | Ratings |

**Pastels.** Each pastel has three tones: a base, a `-strong` version and an `-ink` version for text on it.

| Pastel | base | strong | ink |
|---|---|---|---|
| coral | `#fff1ec` | `#ffddd0` | `#b63d20` |
| sky | `#ebf5ff` | `#d4e8ff` | `#1f5fa8` |
| butter | `#fff9e5` | `#fff0bf` | — (`text/on-butter`) |
| lilac | `#f4f0ff` | `#e6deff` | `#5b45c2` |
| blush | `#fff1f5` | `#ffdde7` | `#a8355a` |
| mint | `#ecf8f0` | `#cff0db` | `#1e7a48` |
| lagoon | `#e7f6f3` | `#c9ede5` | `#0c6457` |

The primitive ramps are `coral`, `sky`, `butter`, `mint`, `lagoon` and `ink`, at 200–700. The full set is in the variable collections below. This table is a reading aid, not the export.

### 1.3 Space, radius, elevation

- **Space** (`SJ · Space`): 4 · 6 · 8 · 10 · 12 · 16 · 20 · 24 · 32 …
- **Radius** (`SJ · Radius`): `xs` 6 · `sm` 10 · `md` 14 · `lg` 20 · `xl` 28 · `2xl` 36 · `full` 999
- **Effects:** `SJ/Elevation/e1…`, `SJ/Focus`, `SJ/Glow`
- **Desktop frame:** 1440 wide, content 1200, 120 px side margin

### 1.4 Variable collections

`SJ · Primitives`, `SJ · Color`, `SJ · Space`, `SJ · Radius`. Text styles are `SJ/...`. Effect styles are `SJ/Elevation|Focus|Glow`.

---

## 2. File map

| Page | id | Contents |
|---|---|---|
| Cover | `2:2` | |
| Smart Junior | `0:1` | All screens, one row per flow |
| Foundations | `2:3` | Colour, type, space, radius, effects |
| Components | `2:4` | The component library (§4) |

---

## 3. Screens (page `0:1`)

| Flow | Desktop 1440 | Tablet 834 | Mobile 390 | Notes |
|---|---|---|---|---|
| 01 · Home | `14:2` | `19:2038` | `17:1314` | |
| 02 · Category listing | `20:2659` | — | `21:3347` | Mobile filter sheet `21:3861` |
| 03 · Product detail | `22:3828` | — | `24:4382` | Mobile has a sticky buy bar |
| 04 · Cart | `25:4628` | — | `25:5223` | One cross-sell rail, no upsell (rule 25b) |
| 05 · Checkout | `26:5238` | — | `27:5295` | Focused, no recommendations (rule 25b) |
| 06 · Order confirmed | `27:5418` | — | `27:5692` | |

### 3.1 Home sections (desktop `14:2`, top to bottom)

| Section | id | Mobile | Tablet |
|---|---|---|---|
| Header | `14:3` | `17:1315` | `19:2039` |
| Hero | `14:159` | `17:1377` | `19:2076` |
| Trust strip | `14:245` | `17:1418` (scroller) | `19:2113` |
| **Shop by category** (the linked node) | `14:292` | `17:1446` | `19:2139` |
| Flash deals | `15:289` | `17:1529` | `19:2219` |
| Shop by age | `15:531` | `17:1751` | `19:2366` |
| Bestsellers | `15:594` | `18:1695` | `19:2414` |
| Promo banners | `16:901` | `18:1905` (gift banner) | — |
| New arrivals | `16:932` | — | — |
| **Gifts & combos** (§11) | `57:18557` | `57:18747` (after the gift banner) | — |
| Why Smart Junior | `16:1124` | `18:1918` | `19:2717` |
| **Video reel** (replaced Reviews, §10) | `54:5625` | `54:5747` | — |
| Play & learn journal | `16:1255` | — | — |
| Help CTA | `16:1306` | `18:1978` | `19:2737` |
| Footer | `16:1324` | `18:1993` | `19:2747` |
| Bottom tab bar | — | `18:2086` | — |

Home is section-based, so each section maps to a CMS block in the homepage builder (rule 34a). The sections that have no block today are gaps to fill.

### 3.2 Other screens, by section

- **Category, desktop:** Header · Category hero `20:2776` · Body (filters and grid) `20:2859` · About category `20:3449` · Footer
- **Category, mobile:** Header · Category hero `21:3385` · Filter bar `21:3404` · Grid `21:3415` · Footer · Tab bar. Filter sheet: Scrim `21:3862` + Sheet `21:3863`
- **Product, desktop:** Breadcrumb `22:3945` · Product main `22:3956` · Details `23:4008` · Reviews `23:4090` · Frequently bought together `23:4210` · You may also like `23:4279`
- **Product, mobile:** Top bar · Gallery `24:4402` · Thumbnails · Info `24:4424` · Accordions `24:4494` · You may also like `24:4517` · Sticky buy bar `24:4718`
- **Cart:** Title row · Body `25:4764` · Cross-sell rail `25:4945`. Mobile has a sticky checkout bar `25:5491`
- **Checkout:** Checkout header `26:5239` · Body `26:5261`. Mobile: Order toggle `27:5306` · Form `27:5313` · Sticky place order `27:5407`
- **Order confirmed:** Content `27:5535` (desktop), `27:5730` (mobile)

---

## 4. Components (page `2:4`)

| Component | Set id | Variants |
|---|---|---|
| Icons | `4:2` | 55 Phosphor icons, `Icon/<Name>` |
| Logo | `5:51` | Full Light · Full Dark · Mark · Stacked |
| Button | `5:124` | Primary · Secondary · Accent · Soft · Outline · Ghost × L 52 / M 44 / S 36. Corners: `radius/md` 14 for L and M, `radius/sm` 10 for S. These were pills (`radius/full`) until §12 |
| Icon Button | `5:161` | Surface · Soft · Primary · Ghost × 48 / 40 / 32. Rounded squares: `radius/md` for L and M, `radius/sm` for S. These were circles until §12 |
| Badge | `5:176` | Sale · New · Bestseller · Age · Stock · Gift · Low |
| Price | `7:59` | L / M / S × Default · Sale · Was |
| Eyebrow | `7:80` | Coral · Sky · Mint · Lilac · Butter |
| Rating | `7:109` | M · S |
| Search | `7:120` | Desktop 560 · Mobile 358 |
| Qty Stepper | `7:137` | M · S |
| Chip | `7:146` | Default · Selected |
| Selection Control | `7:162` | Checkbox / Radio × Off / On |
| Input | `7:178` | Default · Focus · Error |
| Trust Item | `7:214` | Sky · Mint · Butter · Coral · Lilac |
| Product Card | `9:146` | Desktop 272 × 450 · Mobile 171 × 321 |
| Category Tile | `9:159` | Desktop 136 × 187 · Mobile 80 × 100. Circle tile with 3D art (§13) |
| Age Card | `9:176` | Desktop · Mobile |
| Section Header | `9:213` | Desktop 1200 · Mobile 358 |
| Header | `10:289` | Desktop 1440 × 205 · Mobile 390 × 159 |
| Bottom Tab Bar | `10:290` | 390 × 108 |
| Footer | `11:376` | Desktop · Mobile |

---

## 5. What the rebrand touches (when building)

The design is done. Nothing below has been built yet.

1. **Tokens.** Export the `SJ · *` collections into `packages/tokens` and run `npm run tokens:build`. Then run `npm run sync:storefront` and commit the result in `../toymartbd-storefront` (rule 25). Components use semantic tokens only (rule 26), so most of the rebrand should be a token swap. Where it isn't, a component is binding a primitive, and that is a defect.
2. **Fonts.** Bricolage Grotesque and Plus Jakarta Sans replace the current storefront Latin faces. Anek Bangla stays.
3. **Storefront components.** Rebuild Header, Footer, Product Card, Category Tile and Age Card, plus the home sections, to match §3–4. The work is in the storefront repo.
4. **CMS blocks.** Any home section without a block (for example Shop by age, Play & learn journal, Why Smart Junior) needs a block type in Laravel (rule 34a).
5. **Brand strings.** Store name, logo, favicon, OG images, email/invoice templates in `resources/views/`, and the SEO titles all need to change. Some of these may be settings (Branding) rather than code.
6. **Rules that still hold:** no recommendations on checkout and only one cross-sell rail in the cart (25b). Both are already reflected in the design.

## 6. Open questions for the owner

- **Domain and business name.** Does the domain change from toymartbd, and does the legal/trading name on invoices change too?
- **Admin.** Does the admin keep Theme B and the Toy Mart name, or does it take the Smart Junior logo and name?
- **Dark mode.** The Smart Junior file defines light values only. Does the storefront ship with a dark mode?
- **Babur Gallery / Themes proposal** (`docs/global-site/`, the `global-site` branch). Does it still stand, with Smart Junior as the default theme?
- **Real assets.** We need logo source files (SVG) and real product photography in place of the AI placeholders.

---

## 7. Variation 2 — "Vivid · বাংলা" (2026-11-23)

A second look for the same storefront. The colour change is made entirely in the tokens. Type, pattern and footer were changed only for this variation. Owner requests: a Coolors palette, a Bangla-first copy with **product names kept in English**, rounded kid-friendly type, the pattern only in specific sections, a fancier footer, and buttons in `#F15BB5`.

**Figma page:** `Smart Junior — Vivid · বাংলা` (`34:5658`). It holds all 14 screens, duplicated from page `0:1`. Each screen frame sets `SJ · Color` to the **Vivid** mode explicitly. The original page is untouched and still renders in **Light**.

### 7.1 Colour: the Vivid mode on `SJ · Color` (mode id `34:0`) — values superseded by §15 (2026-11-24)

Source palette: [coolors 9b5de5-f15bb5-fee440-00bbf9-00f5d4](https://coolors.co/palette/9b5de5-f15bb5-fee440-00bbf9-00f5d4). Five new primitive ramps sit in `SJ · Primitives`: 50 / 100 / 300 are tints, 500 is the palette colour, and 600 / 700 are darkened for contrast.

| Ramp | 500 | 600 (white text ≥ 4.6:1) | 700 (on its 100 tint ≥ 6:1) | Replaces in Vivid |
|---|---|---|---|---|
| `grape` | `#9b5de5` | `#9350e3` | `#6d20c9` | lagoon, lilac |
| `bubblegum` | `#f15bb5` | `#dd138c` | `#a30e67` | coral, blush |
| `lemon` | `#fee440` | `#867301` | `#655701` | butter |
| `splash` | `#00bbf9` | `#007ea7` | `#005d7c` | sky |
| `aqua` | `#00f5d4` | `#008271` | `#006456` | mint |

Neutrals (ink, cream, white) are the same in both modes.

**Button colour (owner, 2026-11-23):** `action/primary` = `bubblegum/500` **#F15BB5**. White text on #F15BB5 is only **3.0:1**, which fails WCAG AA, so primary labels and icons now use the new **`text/on-primary` / `icon/on-primary`** tokens. These are white in Light and `ink/900` in Vivid (navy on #F15BB5 = 5.1:1). Every Button, Icon Button, checkbox and badge on a primary fill was rebound to them. Light looks the same as before. Other Vivid action colours:
- `action/primary-hover` = `bubblegum/300`
- `action/primary-soft` = `bubblegum/50`
- `action/accent` = `aqua/500`, so accent buttons stay distinct from primary.

**Effects follow the mode too.** `SJ/Focus/ring`, `SJ/Glow/lagoon` and `SJ/Glow/coral` were raw hex. They are now bound to `effect/focus-ring`, `effect/glow-primary` and `effect/glow-accent`. Before this change, every fill and stroke on the screens was already token-bound (4,699 bindings, zero raw).

### 7.2 Type (Vivid only): `SJ Vivid/*` text styles

| Role | Font |
|---|---|
| Bangla titles: Display, H1–H3 | **Hind Siliguri** Bold |
| Bangla text, buttons, labels, prices, H4 | **Anek Bangla** (weights as in `SJ/*`) |
| Latin words, product names, digits | **Fredoka** (rounded), set per character range inside mixed strings |

- Bangla line-height is about 1.15× the Latin value (CLAUDE.md rule 38).
- Numerals stay Western (rule 36).
- Tracking is 0 and Overline is not uppercased in Bangla.

Rejected along the way (owner): Baloo Da 2, Nunito, Noto Sans Bengali, Mina, Atma, and Galada for titles. Hind Siliguri was first rejected for body text, then chosen for titles.

### 7.3 Copy

All UI copy is in Bangla. These stay in English:
- product names, the brand name and the logo lockup
- payment brands (bKash, Nagad, Visa, Mastercard, SSLCommerz), WhatsApp, STEM
- phone numbers, the email address, SKUs and order numbers

The translations were done in the design. They are not yet strings in the i18n layer.

### 7.4 Pattern: component `Pattern / Confetti` (`39:252`, Components page)

A 480×480 seamless tile of stars, hearts, rings, plus signs, squiggles, triangles and dots. Its colours are the brand tokens (`brand/play|learn|sun|grow|lagoon`) at 9–28% opacity per shape (halved on owner request), so it follows the mode: pastel in Light, vivid in Vivid.

Owner: **sections only, not the whole page.** It appears in:
- Home: Flash deals, the "Why Smart Junior" band, the Help CTA card, and the gift banner (mobile)
- the Category hero
- the Order-confirmed content
- the footer

Cart and checkout carry no pattern, following `03-storefront-spec.md` §0 rule 9: nothing playful below a decision.

### 7.5 Footer: Concept E `Footer — Vivid · বাংলা · Concept E (Simple playground)` (`201:2882`) is live

**Live footer since 2026-11-25 (owner): Concept E, below.** The night-sky set described next, `41:9166` (Desktop `41:8217`, Mobile `41:8832`), is now `Footer — Vivid · বাংলা (backup 2026-11-25, night sky)` on the Components page and no screen uses it. Its notes are kept as history.

- scalloped wave top
- brand-colour blobs and the confetti layer, also inside the club card
- column headings in lemon / aqua / pink / blue
- colourful social buttons
- the logo mark peeking over the wave
- a five-colour rainbow stripe at the bottom

The Bangla copy is baked into this set, so it is a Vivid-only component. Until 2026-11-25 every footer instance on the Vivid page used it; the tablet used the Mobile variant stretched to 834.

**Redesign, "night-sky playground" (owner request 2026-11-23: more creative and kid-friendly).** The earlier version is kept as `Footer — Vivid · বাংলা (backup 2026-11-23)` (`102:1042`) on the Components page. No instance uses it.

- **Newsletter removed** (owner). The "Smart Junior ক্লাব" WhatsApp sign-up card is gone from both variants.
- **Sky.** The four dim blobs are replaced by a `brand/sun` crescent moon and four-point sparkles in the brand colours. The confetti layer stays, at 50% layer opacity in the footer (owner, 2026-11-23), so it sits further back than in other sections.
- **Mascot** says "আবার এসো!" in a speech bubble beside it on the wave.
- **Desktop column headings** are tilted sticker pills (±2–3°): শপ `brand/sun`, সহায়তা `brand/grow`, প্রতিষ্ঠান `brand/play`, যোগাযোগ `brand/learn`, with `text/primary` labels. Contact icons sit in rounded squares in the same four colours, with `icon/default` glyphs.
- **Mobile accordion rows** start with a tilted colour tile, and their "+" icons take the row colour.
- **"Toy town" band** (new frame between the columns and the bottom bar): aqua and blue hills, an A-B-C block stack, a ball, a kite and balloons tied to the hill. The front hill is `bg/brand-strong` and runs into the bottom bar, which now sits on that colour with `text/inverse` text and white-outlined payment chips (white on grape/700 ≥ 7:1).
- **Stretching.** The band's hills scale with the frame. Blocks pin to the left; balloons, kite, moon and bubble pin to the right, so the tablet (Mobile variant at 834) keeps its layout.
- Every new fill and stroke is bound to an `SJ · Color` token (no raw hex).

**Code note:** the band and sky are decorative. Ship them as one inline SVG per breakpoint with `aria-hidden="true"`, not as images, and don't animate them unless `prefers-reduced-motion` allows it.

**Concept B, "Toy blocks" (2026-11-23, alternative for the owner to choose).** It is component set `Footer — Vivid · বাংলা · Concept B (Toy blocks)` (`109:1796`: Desktop `108:1660`, Mobile `109:1689`) on the Components page. **No screen uses it.**

- **Light footer.** The background is `pastel/lilac`, with a party-bunting edge: flags in the five brand colours on a sagging string.
- **Blocks.** Each link group is a chunky toy block. Blocks have `text/primary` 2.5 px outlines, Lego studs on top and a hard, zero-blur 6 px shadow, whose colour is bound to `text/primary`:
  - brand on `bg/surface`
  - শপ on `pastel/butter-strong`
  - সহায়তা on `pastel/mint-strong`
  - প্রতিষ্ঠান on `pastel/blush-strong`
  - যোগাযোগ on `pastel/sky-strong`
  
  On desktop the blocks have different heights and stand on a `bg/brand-strong` shelf. The mascot sits on the Contact block. Links use `text/secondary`, never `text/muted`, because of the -strong pastel rule (§11).
- **Mobile.** The four link groups are accordion blocks, each with a white "+" button.
- **Wordmark.** A giant "Smart Junior" in Fredoka Bold: 200 px on desktop, 61 px on mobile. Each letter takes a brand colour, with an ink outline and a hard shadow. It is a logotype, so it is exempt from text contrast.
- **Bottom bar.** `text/primary` (navy) with `text/inverse` text.

**Concept C, "Toy train" (2026-11-23, alternative for the owner to choose).** It is component set `Footer — Vivid · বাংলা · Concept C (Toy train)` (`111:1959`: Desktop `110:1718`, Mobile `111:1747`) on the Components page. **No screen uses it yet.**

- **Day sky.** The background is `pastel/sky`. Its top edge is a row of `bg/canvas` cloud bumps, so the page above appears to melt into clouds. There is a `brand/sun` sun and white outlined clouds.
- **Headline.** "চলো খেলার দেশে!", with the subline "খেলনা, বই আর শেখার মজা — সব এক ট্রেনে।"
- **Train.** All content rides in a train with `text/primary` roofs, wheels with `brand/sun` hubs, and couplings. Each car body is a brand colour with a white window, so every link sits on `bg/surface` and contrast is the same as a plain card:
  - **engine:** `action/primary`, with a chimney, smoke and a lamp. It carries the logo, blurb and socials.
  - **carriages:** শপ `brand/sun`, সহায়তা `brand/grow`, প্রতিষ্ঠান `brand/learn`, যোগাযোগ `brand/lagoon`.
  
  The mascot rides on the last carriage.
- **Track and ground.** The train runs on a rail with `pastel/mint-ink` sleepers, over a `brand/grow` grass strip with small flowers. The bottom bar is `text/primary` (navy).
- **Mobile.** The engine runs on its own track. The four link groups are two two-carriage trains, each carriage an accordion with a "+" button.

**Concept D, "Treasure map" (2026-11-24, alternative for the owner to choose).** It is component set `Footer — Vivid · বাংলা · Concept D (Treasure map)` (`115:1932`: Desktop `114:1805`, Mobile `115:1805`) on the Components page. **No screen uses it yet.**

- **Sea.** The footer is a sea (`pastel/sky-strong`). Its top edge is a wavy `bg/canvas` shoreline, and white wave doodles are scattered over it.
- **Banner.** A ribbon reading "Smart Junior দ্বীপে স্বাগতম!" (`action/primary`, with `action/primary-hover` tails).
- **Map scrolls.** Brand info (logo, blurb, socials) and contact details sit on two parchment scrolls (`pastel/butter` paper, `pastel/butter-strong` rolls). The mascot peeks over the Contact scroll.
- **Islands.** The link groups (শপ, সহায়তা, প্রতিষ্ঠান) are islands: `pastel/butter-strong` sand on a `brand/grow` grass rim. They are drawn as organic squircle blobs, so the text never leaves the sand. Each island has a flag in its group colour (`brand/sun`, `brand/grow`, `brand/learn`).
- **Trail.** A dotted `action/sale` treasure trail runs from "শুরু এখান থেকে" under the brand scroll, past each island, to an **X** and "এখানে আমরা!" below the Contact scroll.
- **Extras.** A compass rose (top right) and a little sailing ship (bottom left).
- **Mobile.** The brand scroll comes first. Below it, the four groups (Contact included) are accordion islands that zigzag left and right, joined by the trail, which ends at the X.
- **Contrast.** All text sits on the parchment or sand fills, using `text/primary` and `text/secondary` (never muted).

**Concept E, "Simple playground" (2026-11-25, alternative for the owner to choose).** Owner request: "update the footer design with simple and kids friendly animated element". It is component set `Footer — Vivid · বাংলা · Concept E (Simple playground)` (`201:2882`: Desktop `200:2724`, Mobile `201:2753`) on the Components page, at x 10400 beside Concept D. The set and both variants set `SJ · Color` to Vivid. Preview instances, each in a wrapper frame that owns a 12 s timeline: Desktop `201:3401` (instance `201:2883`), Mobile `201:3402` (instance `201:3033`). **Live on every Vivid screen (owner, 2026-11-25); night-sky set kept as backup `41:9166`.** 59 instances swapped on `34:5658` (see below).

- **Simple first.** The background is `pastel/butter-strong`. Its top edge is a soft two-hump wave melting from `bg/canvas`. There are no stickers, tilts or pattern.
- **Columns (desktop).** Plain columns on a 1200 content width with a `space/40` gap:
  - brand (320): the Logo `Full, Light`, the blurb (`Body/M`, `text/secondary`) and four 40 px `bg/surface` social circles (Facebook, Instagram, YouTube, WhatsApp) with an `icon/default` glyph
  - শপ, সহায়তা, প্রতিষ্ঠান (fill): a `Label/L` `text/primary` heading over a 24 × 4 accent bar (`brand/sun`, `brand/learn`, `brand/play`), then `Body/M` `text/secondary` links. The labels are the live footer's.
  - যোগাযোগ করুন (260, `brand/lagoon` bar): four rows, each with a 36 px `bg/surface` icon tile. The values are the §7.0 placeholders in `placeholder:*` frames, with no outline since §17.5: `placeholder:hotline` [হটলাইন নম্বর] with `placeholder:hours` [সময়সূচি], "WhatsApp-এ অর্ডার" (no number), `placeholder:email` [ইমেইল] and `placeholder:address` [ঠিকানা].
- **Play strip** (desktop 1440 × 150, mobile 390 × 112). A `pastel/mint-strong` back hill and a `brand/learn` grass band run into the bottom bar. On it:
  - the mascot (Logo `Mark`, 56 px desktop and 44 px mobile) with a `bg/surface` speech bubble "আবার এসো!" (`SJ/Elevation/e1`)
  - two balloons (`brand/grow`, `brand/lagoon`) tied to the hill
  - a `brand/play` kite with `bg/surface` spars and two bows (desktop only)
  - sparkles (four-point stars in `brand/sun`, `brand/lagoon`, `brand/play`, `brand/grow`): five on desktop, three on mobile
  
  The strip sits under the columns, so no decoration crosses any text. The hills scale with the frame. The mascot pins left, the kite to the centre and the balloons to the right.
- **Bottom bar.** `bg/brand-strong` with `text/inverse`, as today: "© 2026 Smart Junior. যত্ন নিয়ে তৈরি, ঢাকায়।", "আমরা গ্রহণ করি" and five outlined chips: ক্যাশ অন ডেলিভারি, bKash, Nagad, Visa, Mastercard. The brand names are in Fredoka.
- **Mobile.** The brand block comes first, with 44 px social circles. The four groups are accordion rows (56 px or more, `border/strong` divider, a 10 px brand-colour dot, `Icon/Plus`). যোগাযোগ is drawn open (`Icon/Minus`) so the placeholders show. The strip has the mascot and bubble, the balloons and three sparkles. The bottom bar stacks, wraps its chips and keeps `space/120` bottom padding for the fixed tab bar (raised from `space/96` on 2026-11-25: the 110 px tab bar covered the second chip row).
- **Tokens.** All 150 fills and strokes in the set are bound to `SJ · Color` (0 raw). Padding, gaps and radii bind `SJ · Space` and `SJ · Radius`, and text uses `SJ Vivid/*` styles. The exceptions are the four Latin payment chips: their text is set entirely in Fredoka, so it binds no style (the §5.4 known limit). The top-level overlap audit on `2:4` found no intersections (50 nodes).
- **Contrast (Vivid).**

  | Pair | Ratio |
  |---|---|
  | `text/secondary` #334155 on `pastel/butter-strong` #FEF3C7 | 9.3:1 |
  | `text/primary` on the same | 13.1:1 |
  | `text/inverse` on `bg/brand-strong` #0369A1 | 5.9:1 |
  | `icon/default` and the bubble text on `bg/surface` | 14.6:1 |

  In Light, `text/secondary` on butter-strong is about 8.9:1. The social circles and icon tiles are white on butter (1.1:1). That is fine, because each glyph carries the meaning.

**Motion (Figma).** Real manual keyframes sit on the decorative layers of both variants, and instances inherit them. Every loop divides the 12 s timeline, so the timeline repeats seamlessly. An export at 5 fps confirmed the motion: the mascot tilts, the kite sways, the balloons bob out of phase and the sparkles twinkle. A footer instance placed inside a screen frame plays on that frame's timeline. Set the frame's timeline to 12 s; an instance alone stays at the default 2 s.

**Motion spec (code).**

| Element | Property | Range | Duration | Easing | Delay | Loop |
|---|---|---|---|---|---|---|
| Mascot | `rotate` (origin bottom centre) | 0 → 8° → −6° → 6° → −4° → 0 in the first 2.5 s, then still | 6 s | ease-in-out | 0 | infinite |
| Balloon 1 | `translateY` | 0 → −6 px → 0 | 4 s | ease-in-out | 0 | infinite |
| Balloon 2 | `translateY` | 0 → −5 px → 0 | 4 s | ease-in-out | −2 s (half a cycle out of phase) | infinite |
| Kite (desktop) | `rotate` (origin at the string tip) | 4° → −4° → 4° | 6 s | ease-in-out | 0 | infinite |
| Sparkles | `opacity` and `scale` | opacity 1 → 0.35 → 1, scale 1 → 0.7 → 1 | 3 s | ease-in-out | 0 / 0.6 / 1.2 / 1.8 / 2.4 s desktop; 0 / 1 / 2 s mobile | infinite |

Rules:
- Only `transform` and `opacity` animate. Nothing flashes: the fastest cycle is one twinkle every 3 s, well under 3 flashes a second.
- Under `prefers-reduced-motion: reduce`, everything is static (`animation: none`), in the resting pose shown in Figma.
- Ship the strip as inline SVG with `aria-hidden="true"`. Use CSS `@keyframes` only, with `animation-iteration-count: infinite`, and no JS animation library.
- The strip has a fixed height per breakpoint, so the animation causes no layout shift. Set `transform-box: fill-box` on each animated group so it pivots on itself.

**Swap onto the Vivid screens (done 2026-11-25).** The owner asked to make Concept E live.
- **59 instances** of `41:9166` on `34:5658` swapped with `swapComponent`: 29 desktop → Desktop, 29 mobile → Mobile, and the Home tablet → Mobile, filling 834. They render Vivid (the set carries the mode). The English page `0:1` keeps its own `Footer` `11:376`.
- **500 page stays phone-free** (owner, 2026-11-15). Desktop `182:35056` hides the four `Rows` children of Contact (the "যোগাযোগ করুন" heading stays). Mobile `182:35620` hides the যোগাযোগ `Panel` and swaps its `Icon/Minus` to `Icon/Plus`, so the row reads as closed. The 22 · Maintenance frames have no footer.
- Every changed frame hugs its content and has a **12 s timeline**, so the footer motion loops seamlessly.
- The absolute Bottom Tab Bar on Home and Category mobile is re-pinned to the frame bottom (vertical constraint MAX). Other mobile screens keep the tab bar in flow after the footer.
- Rows from 06 · Order confirmed down moved down (a frame grew or the gap fell under 300) so every row clears the tallest frame above it by at least 300, labels moving with their rows. The `34:5658` overlap audit is clean (94 nodes).
- `41:9166` is renamed `Footer — Vivid · বাংলা (backup 2026-11-25, night sky)`, kept on `2:4`, unused.

### 7.6 Not done / open

- **Hero and product photos** are still the AI placeholders from the Light design.
- **Code.** Nothing is built yet. Building this variation means adding the Vivid mode to `packages/tokens` as a second storefront theme. It also needs the three web fonts (Hind Siliguri, Anek Bangla, Fredoka; all on Google Fonts, OFL), and the Bangla strings added to the storefront's i18n files.
- **Light-mode buttons.** These still use white labels on lagoon (4.6:1), which is unchanged.

## 8. Contrast audit — both storefront pages (2026-11-23)

The audit was scripted in Figma and covered every visible text segment and icon:
- Light page `0:1`: 2,058 text segments and 1,021 icons
- Vivid page `34:5658`: 2,579 text segments and 1,021 icons

Each colour was resolved in its screen's mode and composited against the real background stack (parent fills, sibling shapes underneath, opacity). It was then checked against WCAG 2.2 AA: 4.5:1 for normal text, 3:1 for large text (≥ 24 px, or ≥ 18.66 px bold), and 3:1 for icons and control boundaries (1.4.11).

**Result after fixes: 0 failures on both pages.**

| Found | Was | Fix |
|---|---|---|
| Rating stars (yellow), 380+ instances | 1.3 Vivid / 1.5 Light | New `icon/star-outline` stroke on every star in `Rating` (`butter/700` Light, `lemon/700` Vivid). The fill stays yellow; the outline is ≥ 6:1 |
| Text-input, search, select, coupon and note borders (`border/default`) | 1.45 | New primitive `ink/400` = `#8388a6` → new `border/input` (3.48 on white, 3.40 on canvas, 3.23 on cream/100). Applied to `Input`, `Search` and the local fields on both pages |
| Checkbox and radio "off" borders (`border/strong`) | 2.22 | `border/input` |
| Focus ring (`effect/focus-ring`) | 1.75 Light / 1.86 Vivid | Light `lagoon/700` (7.1), Vivid `bubblegum/700` (7.5) |
| Order-confirmed ✓ (`brand/grow` on mint) | 1.94 / 1.26 | `pastel/mint-ink` |
| "Sold out" label (`text/disabled`) | 2.22 | `text/muted` |
| Inactive checkout step numbers (`text/muted` on `bg/muted`) | 4.31 | `text/secondary` |

**Exempt by WCAG and left as they are:**
- the coloured "•" in the logo tagline (logotype)
- the "|" dividers and review quote marks (decorative)
- the disabled "150 pcs" option (inactive control)
- buttons, chips and option cards: they are identified by their labels, which pass, so their borders don't need 3:1

**Rule going forward:**
- New form controls use `border/input`, never `border/default`.
- Text on a coloured fill is checked in **both** modes. `brand/*` tokens are fills and accents, never body text on white.

## 9. Vivid hero and add-to-cart colours (2026-11-23)

- **Home hero (Vivid, all three sizes).** The main card moves to a new token, **`bg/brand-strong`** (Light `lagoon/700`, Vivid `grape/700`). On it:
  - headline and body in `text/inverse`
  - the word "খেলনা" accented in `brand/sun`
  - a lemon eyebrow chip
  - confetti plus soft `brand/sun` and `brand/grow` blobs

  The flash-sale card is now `pastel/coral-strong` and the STEM card `pastel/mint-strong` (was baby blue), both with white eyebrow chips. The hero now reads as one grape / pink / aqua palette. Every hero text passes AA.
- **Add to cart.** There is a new **`action/cart`** token (Light `butter/500`, Vivid `lemon/300` #FEF096; Vivid was `aqua/500` until §12), with labels and icons in `text/primary` / `icon/default` (11.1:1). It is used on all 67 add-to-cart controls on the Vivid page: the product-card cart buttons, the product-page button, the "add all 3" bundle button and the mobile cross-sell "যোগ করুন". "Buy now" stays `action/primary` pink, so the two actions never look alike.

## 10. Home: the video reel replaces the reviews (2026-11-23)

**Owner request:** replace the home page's testimonial section ("Parents are talking", three review cards) with a video reel, on a section background. Product-page reviews (`23:4090`) are not affected.

**Where it is:**

| Page | Desktop | Mobile |
|---|---|---|
| Light `0:1` | `54:5625` | `54:5747` |
| Vivid · বাংলা `34:5658` | `55:12790` | `55:12912` |

The tablet home never had a reviews section, so it has no reel.

**Structure:**
- A transparent wrapper, `Video reel`, keeps the section rhythm: top padding 96 on desktop, 36 on mobile.
- Inside it, a full-width `Band` uses `pastel/lilac` as the section background, the same way Flash deals uses `pastel/coral`. Padding is 64/120/72 on desktop. On mobile it is 28/16, with the reel bleeding off the right edge like the Flash deals scroller.
- The section header reuses `Section Header` with View all and prev/next arrows. Copy:
  - eyebrow "Watch & play" / "দেখুন ও খেলুন"
  - heading "Toys in action" / "খেলার মুহূর্ত"
  - subheading
- `Reels`: five cards, which fill the row on desktop. On mobile they are 156 px wide and scroll sideways.
- Each `Reel` card is `bg/surface` with radius 24 (20 on mobile). Inside it:
  - A **9:16** `Video` thumbnail, which carries:
    - a duration chip (`bg/inverse` with ▶ and time)
    - a centred play button (`bg/surface` with `icon/brand`)
    - a "shop this" product chip (`bg/surface`, product name and arrow), which links to the product page
  - Below the thumbnail, a `Caption`: a two-line title (`Title/Card`) and a view count (`Caption`, `text/muted`). Caption heights are equalised across the row.
- **Vivid:** `SJ Vivid/*` styles. Product names, durations and counts are set in Fredoka per character range (§7.3).

**Contrast on lilac** (§8 method): the lowest value is `text/muted` at 4.56 (Light) and 4.64 (Vivid), which passes AA.

**Open:**
- Thumbnails reuse the AI placeholder photos from the journal and hero, so they don't match the captions yet.
- The view counts and durations are placeholder values.
- Video hosting is undecided: self-hosted, YouTube Shorts, or Facebook/Instagram Reels. It decides the player, the poster images and the privacy and performance cost. That makes it an owner question before code.
- The section needs a CMS block in the homepage builder (rule 34a). Each reel is a video, a poster, a caption and a linked product.
- Recommendation attribution (rule 25d) may apply if the product chip counts as a placement.

## 11. Home: Gifts & combo sets (2026-11-23)

**Owner request:** add a gift and combo-set product row, from a reference screenshot.

**Where it is:**
- **Desktop:** after New arrivals.
- **Mobile:** after the Gift banner.
- **Tablet:** not added.

| Page | Desktop | Mobile |
|---|---|---|
| Light `0:1` | `57:18557` | `57:18747` |
| Vivid · বাংলা `34:5658` | `57:12772` | `57:12962` |

**Structure:**
- The same wrapper-and-band pattern as the video reel (§10). The wrapper keeps the page's section top padding (80 on desktop, 36 on mobile).
- The `Band` uses **`pastel/blush-strong`** as the section background (Light #FFDDE7, Vivid #FCDEF0), with padding 56/120/64 on desktop and 28/16 on mobile. On mobile the cards bleed off the right edge. The owner rejected `pastel/butter`: in Vivid it is #FFFAD9, which reads as off-white.
- The header is `Section Header` with View all and prev/next arrows. Copy:
  - eyebrow "Gift ideas" / "গিফট আইডিয়া"
  - heading "Gifts & combo sets" / "উপহার ও কম্বো সেট"
  - subheading "জন্মদিন বা যেকোনো উপলক্ষে প্রিয় শিশুর জন্য সেরা উপহার"
- The cards are `Product Card` instances, with the sale badge and was-price on:
  - **desktop:** four across at 282, the same grid as every other product row
  - **mobile:** the Flash deals card scroller
- Every card has the cart button and Buy now ("এখনই কিনুন").

**Contrast on blush-strong:** `text/muted` is only 4.07–4.10 here, which fails AA. So the subheading uses `text/secondary` (8.1:1). Headings and View all pass easily.

**Rule:** muted text never sits on a `-strong` pastel. Every `-strong` pastel puts `text/muted` below 4.5:1, in the range 3.95–4.61.

**Open:**
- The reference shows **five** cards per row. We kept four so the cards match the 282 product grid. At five across (≈221 px), the cart and Buy now buttons don't fit side by side.
- The reference has a dotted background. It is not added, because the owner limits patterns to specific sections (§7.4). Adding one is a single layer if wanted.
- The combo names, prices and discounts are placeholders. The photos are the existing AI product placeholders, matched to the titles.
- **Code:** the section is a product rail driven by a "gift"/"combo" collection or tag. That needs a CMS block that takes a product source (rule 34a), and the server sets the prices (rule 1).

## 12. Buttons, cart colour and card shadows (2026-11-23)

Owner requests:
- **Rounded buttons, not pills or circles.** Every `Button` and `Icon Button` variant now binds its corners to `radius/md` (14) at L and M, and `radius/sm` (10) at S. Instances inherit this, so all screens on both pages follow. Chips, badges, the duration and product chips in the video reel, and the eyebrow keep `radius/full`.
- **Add-to-cart colour.** The Vivid value of `action/cart` changed from `aqua/500` to **`lemon/300` #FEF096**. That gives a pale yellow button with a navy icon, as in the owner's reference. It still reads clearly against the pink Buy now. Light is unchanged. On the Vivid page, 75 cart paints were refreshed to the new base colour (gotcha 1).
- **Product-card shadows were being cut off.** The rows, scrollers and sections that hold product cards clipped their content, so the `SJ/Elevation` shadow was cropped at the row edge. These were the Flash deals, Bestsellers, New arrivals, Gifts, category grid, You may also like and cross-sell containers, on both pages. Clipping is now off on every container between a card and its screen frame. The screen frame still clips, so a mobile scroller still runs off the edge. Layers inside component instances were left as they were.

**Rule:** a container that holds elevated cards never clips its content. Let the screen frame do the clipping.

## 13. Category tiles: 3D art instead of icons (2026-11-23)

The owner asked for 3D category art in place of the Phosphor icons and supplied a reference: a pastel circle holding a glossy, saturated 3D object that nearly fills it.

- **Tile shape.** The `Tile` frame in both `Category Tile` variants now binds its corners to `radius/full`, so it is a circle. The tint fill is unchanged.
- **Art.** Nine components, `Category 3D/<Name>` (Components page, frame `77:1051`): Educational `77:1052`, Soft Toys `77:1054`, Books `77:1056`, Montessori `77:1058`, Art & Craft `77:1060`, STEM `77:1062`, Baby Care `77:1064`, Birthday `77:1066`, Gifts `77:1068`. Each holds one AI render (Figma `generate_image`), cut out to a **transparent 512 px PNG**: the near-white background is removed with an edge flood-fill and a feathered edge. The art used to be white-background renders with a MULTIPLY blend. Off-white showed as a faint square once the art popped out of the tile on hover, so they were replaced.
- **Size.** The `Icon` instance-swap property (`Icon#9:18`) now points at the 3D art. In the Default state it is 94 px on desktop (in a 128 px circle) and 56 px on mobile (in a 76 px circle). The cut-outs have no white margin, so the earlier 112 / 68 px sizes touched the circle and were cropped. On hover it grows to 136 / 82 px. All 48 tile instances on both pages (Light `0:1` and Vivid `34:5658`) were set by label. "Birthday Gifts" and "Gifts" now have their own art (cake, and gift boxes); before, both used the cake icon.
- **Caveats.**
  - The renders are placeholders, like the product photos. Production needs real transparent PNG or WebP files, which the CMS or the storefront would serve.
  - The cut-outs are transparent, so they also work on a dark background.
- **Name and count spacing.** The name and the count now sit in their own `Text` stack (desktop `78:1034`, mobile `78:1035`) with a 2 px gap bound to `space/2`. The gap from the tile to the name stays 12 px on desktop and 8 px on mobile. The desktop tile is now 136 × 177.
- **Hover state ("pop & go": the owner asked for something of our own, not a copy of the reference).** `Category Tile` has a `State` variant with the values `Default` and `Hover`: Desktop Hover `79:1034`, Mobile Hover `79:1041`. On hover:
  - **The circle morphs into the brand squircle.** This is the logo's shape: `radius/2xl` on desktop, `radius/lg` on mobile. The tint stays the same.
  - **The 3D toy pops out.** It becomes absolutely positioned, a little larger (136 px on desktop, 82 px on mobile) and lifted out of the top of the shape (−22 px desktop, −14 px mobile). The tile does not clip.
  - **Two sparkles pop in.** They use `Icon/Sparkle` and stand for "Play".
  - **A white "go" chip appears at the bottom-right.** It is `bg/surface` with `SJ/Elevation/e1` and an `Icon/ArrowRight`, and it says the tile is a link.
  - The name and subtitle do not change. There is no card and no shadow on the tile.

  **Per-category colour comes from a variable mode, not from fill overrides.** The collection `SJ · Category tint` (`87:1036`) has the modes Sky, Butter, Lilac, Mint, Blush, Coral and Lagoon. Its variables are:
  - `tint/fill`, which aliases `pastel/<x>-strong`; the tile uses it in both states;
  - `tint/ink`, which aliases `pastel/<x>-ink`; the sparkles and the chip arrow use it.

  Each tile instance sets its mode, and the mode carries across the variant swap. The variables alias `SJ · Color`, so Vivid resolves them automatically.

  The Default variants have a prototype interaction: while hovering, change to Hover with Smart Animate, ease-out, 200 ms. Clipping is off on the home category rows and their section wrappers on both pages, so the popped art is not cropped: Light `14:327`, `14:292`, `17:1446`, `17:1470`, `17:1500`, `19:2139`, `19:2162`; Vivid `34:5706`, `34:5708`, `34:5915`, `34:5917`, `34:5922`, `34:6041`, `34:6043`.

  **For the storefront:**
  - Tint: deliver it per category as a CSS custom property, `--tile-tint` / `--tile-ink`.
  - Shape: animate `border-radius` from 50 % to the squircle radius.
  - Art: move it with `transform: translateY(-14px) scale(1.06)` and a spring-like ease.
  - Sparkles and chip: fade and scale them in.
  - Keep everything under 250 ms and respect `prefers-reduced-motion`; under reduced motion, drop the lift and keep the shape change.
- **Reference categories and Bangla subtitles.** The home category row now uses the owner's reference set, in this order (tint in brackets):
  1. Educational Toys (butter)
  2. Learning Books (lilac)
  3. Montessori (mint)
  4. Birthday Gifts (blush)
  5. Gifts & Combos (coral)
  6. STEM & Science (sky)
  7. Art & Writing (lilac)
  8. Stock Clearance (blush)

  Stock Clearance has new art, `Category 3D/Clearance` (`83:1036`), a % price tag. The `Count` line is now a Bangla subtitle set in Anek Bangla Regular, on both locales; for example "শেখা ও খেলা" and "বই ও অ্যাক্টিভিটি". The item counts are gone. Names are now Bold: Plus Jakarta Sans Bold on the English page, Anek Bangla Bold on the Bangla page, with Fredoka SemiBold for Latin runs such as "STEM".

  Mobile and tablet tiles use the Mobile variant. It hides the subtitle and uses short names: Educational, Books, Montessori, Birthday, Combos, STEM, Art, Clearance.

  On the Bangla page, two reference subtitles would have repeated the title, so they were replaced:
  - "জন্মদিনের উপহার" has the subtitle "জন্মদিনের সারপ্রাইজ";
  - "আঁকা ও লেখা" has the subtitle "রং, পেন্সিল ও খাতা".

  **Open:**
  - The Bangla subtitle on the English page is a deliberate bilingual touch from the reference. In code it is still an i18n string per category, not hardcoded.
  - The category list itself, including Stock Clearance as a category or a sale collection, needs to match the real catalogue.

## 14. Product Card: no hover state (2026-11-23)

A hover state was designed (lift, brand border, photo zoom, Quick view chip) and then **removed at the owner's request**.

- `Product Card` (`9:146`) is back to a single `Size` variant (`Desktop` `9:60`, `Mobile` `9:103`). It has no `State` property, no prototype hover, and no `Quick view` property.
- **The card has no border at rest.** The old 1 px `border/default` stroke is gone; the card is set off by `SJ/Elevation/e1` alone. The stroke overrides that all 72 screen cards carried were cleared. Cards are 2 px shorter than before (desktop 448, mobile 319), because the old stroke counted in layout.
- **Kept from that work:** `SJ · Type` (`94:17161`), with the modes Light and Vivid. It holds:
  - `font/card-title`: Plus Jakarta Sans in Light, Fredoka in Vivid;
  - `line-height/card-title`: 21 / 24.15 px, at 15 px text;
  - `line-height/card-title-s`: 18.2 / 20.86 px, at 14 px text.

  Both card title layers are bound to these, and the Vivid page's 20 top-level frames set the Vivid mode. The values are in px on purpose, because a bound FLOAT is read as pixels (Figma rule 7).
- **For the storefront:** no hover effect on product cards. Keyboard focus still needs a visible `SJ/Focus/ring` on the card link.
- **Superseded in code (owner, 2026-11-24/25):** the storefront card does have a hover. Its shadow steps from e1 to e2 and the photo zooms 4% inside its frame. When the product has a second photo (API `hover_image`, the next gallery photo after the card's own), that photo fades in over the first. The card itself does **not** lift (no translate). Keyboard focus inside the card shows the same state. Under reduced motion the photo still swaps, but nothing zooms or animates. The Figma `Product Card` is unchanged and still has no `State` variant.
- **Site-wide motion (owner, 2026-11-25), CSS only:** links, buttons and fields ease their colour, border, shadow and opacity changes over 120 ms. In-page jumps scroll smoothly. The page's `<main>` rises 8 px into place on load. Each page section and product card fades up as it scrolls into view (`animation-timeline: view()`). All of this is off under `prefers-reduced-motion`. See `app/tailwind.css` in the storefront repo.
- **Every card is the same height (owner, 2026-11-23).** One-line titles used to make cards shorter: 427 instead of 448 on Light desktop, 301 instead of 319 on Light mobile, and similar gaps on Vivid. Prices and buttons then didn't line up across a row. The title is now a fixed **two-line box**: text auto-resize "truncate", ending in an ellipsis. Its height is bound to two new `SJ · Type` tokens:
  - `size/card-title-h`: 42 px in Light, 50 px in Vivid;
  - `size/card-title-h-s`: 36 px in Light, 42 px in Vivid.

  Measured on all 144 instances, every card is now one height per size and page:
  - Light: desktop 448, mobile 319;
  - Vivid: desktop 458, mobile 327.

  **For the storefront:** clamp the title with `line-clamp: 2` (`-webkit-line-clamp`) and give it `min-height: calc(2 * line-height)`. Give the card `height: 100%` inside a grid row, so a translated title that wraps differently never changes the card height.

**Superseded 2026-11-24 (owner):** the product card now has a hover state — a 2 px lift, the next elevation step and a 1.04 image zoom inside its frame, on motion tokens; pointer devices only (`@media (hover: hover)`), the same lift on keyboard focus, and no movement under `prefers-reduced-motion`. Storefront: `components/listing/ProductCard.tsx`, `app/tailwind.css`.

## 15. Vivid repalette: the Smart Junior brand colours (2026-11-24)

The owner gave the Smart Junior brand palette and asked for it to **replace the Vivid values**. Light is unchanged. Section 7.1's Coolors ramps (`grape`, `bubblegum`, `lemon`, `splash`, `aqua`) and the owner's #F15BB5 button choice (§7.1, §12) are superseded for Vivid. The ramps stay in `SJ · Primitives`, but no `SJ · Color` token references them any more.

| Colour | Hex | Purpose (owner) | Ramp in `SJ · Primitives` |
|---|---|---|---|
| Bright Blue | `#0EA5E9` | Primary brand | `blue/500` |
| Sunshine Yellow | `#FBBF24` | Highlights | `sunshine/400` |
| Playful Pink | `#F43F5E` | Promotions | `pink/500` |
| Fresh Green | `#22C55E` | Learning | `green/500` |
| Creative Purple | `#8B5CF6` | Creativity | `purple/500` |
| Energetic Orange | `#FB923C` | Call to action | `orange/400` |
| White | `#FFFFFF` | Neutral | `white` |
| Light Blue | `#F0F9FF` | Neutral | `blue/50` |
| Gray | `#64748B` | Neutral | `slate/500` |
| Dark Navy | `#1E293B` | Neutral | `slate/800` |

Every hex is an exact Tailwind value (sky, amber, rose, green, violet, orange, slate), so each ramp is that Tailwind ramp, steps 50–800 (slate to 900). Sixty-four primitives were added. The palette colour is at the step where Tailwind has it, so it is **not** always 500 (yellow and orange are `/400`).

**Owner decision (2026-11-24):** the main buttons use the orange CTA, and blue is the brand colour for surfaces, the hero and links.

Vivid aliases:
- **Action.**
  - `action/primary` → `orange/400`, hover → `orange/500`, soft → `orange/50`.
  - `text/on-primary` and `icon/on-primary` → **`white`** (owner, 2026-11-24; first set to `slate/800`, which is 6.5:1). White on #FB923C is **2.2:1, which fails WCAG AA** for text (4.5:1) and for the large-text and icon minimum (3:1). This is a known, accepted gap. It closes if `action/primary` moves to `orange/700` #C2410C (white 5.2:1), or `orange/600` #EA580C (3.6:1, large text only).
  - `action/cart` and `action/accent` → `blue/500`. The navy icon is 5.3:1, and blue stays clearly apart from the orange Buy now.
  - `action/sale` → `pink/600`, because white on `pink/500` is only 3.7:1.
  - `action/secondary` → `sunshine/400`.
- **Brand.** `brand/lagoon` → blue, `brand/play` → pink, `brand/learn` → green (the palette's *Learning*), `brand/grow` → purple (*Creativity*), `brand/sun` → sunshine/400. `bg/brand-strong` (hero) → `blue/700`, where white text is 5.9:1.
- **Neutrals.**
  - `bg/canvas` → `blue/50` (Light Blue), `bg/surface` → white, `bg/subtle` → `blue/100`.
  - `text/primary`, `icon/default` and `bg/inverse` → `slate/800` (Dark Navy). `text/secondary` → `slate/700`.
  - `text/muted` → **`slate/600`, not Gray**: Gray #64748B on the Light Blue canvas is 4.47:1, just under AA. Gray is used for `icon/muted` and `border/input` (≥ 3:1 on both backgrounds).
- **Text on white.** `text/brand` → `blue/700`, `text/sale` → `pink/700`, `text/success` → `green/700`.
- **Pastels.** coral → orange, sky and lagoon → blue (100/200/800, because blue/50 is the canvas and a tile in it would disappear), butter → sunshine, lilac → purple, blush → pink, mint → green (50/100/800).
- **Effects.** focus ring `#0369a1`, glow-primary orange at 28%, glow-accent blue at 28%.

The screens on page `34:5658` re-render through the variables, and nothing on the canvas was repainted. The §8 contrast audit was not re-run for the new values; the ratios above are the ones that were checked.

**White icons on cart and social buttons (owner, 2026-11-24).**
- **Cart.** There are two new tokens, **`icon/on-cart`** and **`text/on-cart`**: Light `ink/900`, Vivid `white`. All 75 add-to-cart controls on page `34:5658` were rebound from `icon/default` / `text/primary` (77 paints, Vivid page only; the Light page is unchanged). White on `blue/500` is **2.8:1**, just under the 3:1 needed for icons.
- **Footer social buttons.** In the Vivid-only footer (`41:8145` desktop, `41:8796` mobile), the icons are now bound to `icon/inverse` instead of `text/primary`. All 9 footer instances follow. White icons on the brand circles:

  | Circle | White icon |
  |---|---|
  | Pink | 3.7:1 |
  | Purple | about 4.2:1 |
  | Green | about 2.3:1, fails 3:1 |
  | Yellow | about 1.7:1, fails 3:1 |

  The owner accepted this.

**Playful Pink carries promotions (owner, 2026-11-24).** Until now #F43F5E itself barely showed in Vivid: only dark shades and pale tints were in use. The following Vivid aliases now point at pink:

| Token | Now | Was |
|---|---|---|
| `action/sale` | `pink/500` | `pink/600` |
| `action/accent` | `pink/500` (header "Offers" button, cart and wishlist count badges) | blue |
| `text/sale` | `pink/600` | `pink/700` |
| `pastel/coral`, `pastel/coral-strong`, `pastel/coral-ink` | `pink/50`, `pink/100`, `pink/700` (Flash deals band, flash-sale promo card, sale eyebrows) | orange tints |
| `effect/glow-accent` | `#F43F5E` at 28% | blue |

- **Sale badges.** The 72 "-NN%" Sale badges on page `34:5658` were bound to the primitive `coral/700`, a rule-26 defect in the Badge component. On the Vivid page they are overridden to `action/sale`. The Light page and the main component still bind `coral/700`; fix the component when it is built in code.
- **Contrast.** White on #F43F5E is **3.7:1**, which passes for large text and icons but not for the small bold badge labels (4.5:1).

**Darkened for the contrast gate (owner, 2026-11-24, before building).** The token build fails on any AA failure, so the owner chose to keep white labels and darken the fills. In Vivid, both here and in code:

| Token | Now | Contrast with white |
|---|---|---|
| `action/primary` | `orange/700` #C2410C (hover `orange/800`) | 5.2:1 |
| `action/cart` | `blue/700` #0369A1 | 5.9:1 |
| `action/sale` and `action/accent` | `pink/600` #E11D48 | 4.7:1 |

The lighter tints, the confetti and the flash-sale band keep the brighter palette.

## 16. Code: the `smart-junior` theme (2026-11-24)

Code follows the plan in §5, with one change: the storefront keeps its existing semantic vocabulary (`bg-brand`, `text-fg-primary`, `bg-tile-*`, `deco-*` …) instead of adopting the `SJ · *` names.

- **Tokens.** The Toy Mart library (`PWZp5VzEgEEf5N2Y38lGIh`) has a fifth `Color` mode, **Smart Junior**. It aliases the new primitives `sj-blue|sunshine|pink|green|purple|orange|red|slate/*` and uses the effect styles `Elevation/Smart Junior/e1–e4`. The export runs through `packages/tokens` as `data-theme="smart-junior"`, and the contrast gate covers it (150 pairs pass). The admin themes are unchanged.
- **Mapping.**

  | Storefront token | Smart Junior colour |
  |---|---|
  | `brand` | orange/700 (the CTA) |
  | `text/brand` and `link` | blue/700 |
  | `teal` | blue |
  | `accent` | sunshine |
  | `grape` | purple/600 |
  | `discount` and `bg/pink` | pink/600 |
  | `tile-*` | the six palette 100 tints |
  | `deco-*` | the palette 400/500 colours |
  | `danger` | a red ramp, kept apart from sale pink |
- **Fonts.** The storefront uses Fredoka for Latin text and digits, Anek Bangla for Bangla text and Hind Siliguri for Bangla titles (§7.2). Hanken Grotesk and Baloo Da 2 are gone. Hind Siliguri stops at 700, so the two 800 styles render at 700.
- **Name.** The storefront fallback copy, SEO titles and the logo say Smart Junior. Invoices, emails, the admin and the legal name in `lib/site-config.ts` still say Smart Junior (owner, 2026-11-24). The site name a visitor sees comes from Admin › Settings › Site & branding. If that is blank, the storefront shows the business name (Smart Junior), so the owner must set Site name = Smart Junior there.
- **Built so far (storefront repo).**
  - The theme and fonts.
  - The header: ink announcement strip with track, help and the EN | বাংলা switch; the logo; the search pill with an orange button; hotline; wishlist and account; and the cart pill, which shows the API's `totals.grand_total` from a readable `tm_cart_total` cookie the cart handlers keep current.
  - The category pills, with icons, "All categories" and a pink "Offers & deals".
  - The mobile header with its search row.
  - The bottom tab bar: Home · Shop · raised cart · Wishlist · Account. Search is now in the header row.
  - The night-sky footer: art exported from Figma and recoloured to tokens, mobile accordions.
  - The home sections, product card, PDP, cart and checkout are still the Toy Mart look.
- **Deviations from Figma, and why.**
  - The announcement strip shows one message, the CMS banner or the COD promise, not three. "Free over ৳1,500" and "7-day returns" are business values the owner has not confirmed.
  - The footer "We accept" shows cash on delivery only, until the online gateways are live.
  - The footer sticker headings on purple and pink use the 600 fill with white text: ink on the 500s fails AA.
  - The footer contact subtitles keep the sample hours and address (`data-placeholder`).
  - The CMS footer and header menus in the database still have Toy Mart wording; that is admin content.

### 16.1 Home sections (2026-11-24)

These blocks are restyled to the Vivid frames on page `34:5658`, and the built-in fallback home matches them:
- **Hero (2026-11-24, exact pass).** The deep-blue card with confetti, the yellow eyebrow chip, the headline with its `accent` words in sun, the orange CTA plus the white outline second button, and photo dots. Copy 440 | photo at 1440, copy 380 | photo from 768, photo on top below. Beside it at 1440 sits a 400-wide column of up to two mini promo cards (eyebrow, title, outline button, image multiplied into a pastel `tone`); below 1024 they sit under the card in two columns (no button; the card is the link). The parents row (avatars, stars, rating, line) shows at 1440 only. All of it is hero-block data (`promos`, `proof`, `accent`, `cta2_*`, docs/api/cms-blocks.md); nothing is defaulted, so the figures appear only when the owner enters them.
- **Trust strip.** Tinted icon chips. On mobile it is a card scroller.
- **Category tiles (2026-11-24, exact pass).** The mint eyebrow chip, the heading and its line (block `eyebrow` / `sub`), no "see all" (switch it off on the block). Pastel circles in the Figma order (Butter, Lilac, Mint, Blush, Coral, Sky, Lilac, Blush) that morph into a squircle on hover; the art is the category's **image**, picked from the Media Library in Catalog › Categories (`image_media_id`, a ~320 px rendition; the legacy `image_path` is the fallback; without either, the icon). Under the name from 1024 sits the category's **short line** (`tagline` / `tagline_bn`, also on the category). One row of 8 from 768, 4-up below. Deviations: Figma's sky tint for this row is `#BAE6FD`, the storefront `tile-sky` is `#E0F2FE`; the eyebrow chip uses `tile-mint` (`#DCFCE7`) where Figma has `pastel/mint` `#F0FDF4`; the heading is 34 px (`t-h1`) where Figma has 32. The 3D art in Figma (`77:1051`) is placeholder AI art; the owner uploads the real images per category.
- **Age tiles.** Tinted cards with a "go" chip.
- **Product card.** No border and no hover; a rating row from the API; a two-line title box; a blue cart square followed by the orange "Buy now"; a pink sale badge. This applies sitewide.
- **Section header.** An optional eyebrow, a subtitle and an orange "see all" pill.
- **Flash deals (2026-11-24, exact pass).** The pink band with confetti; the header with the pink chip, the heading and the block's `sub` line (Figma "প্রতিদিন সকাল 10টায় দাম কমে — স্টক থাকা পর্যন্ত।"; without one, the sale's end time), "See all", the 48 px square prev / next and the countdown pill. From 1024 the cards are a 4-up slider driven by those header arrows (dimmed and disabled when every card fits, as Figma shows them); below 1024 the swipe rail with the countdown under the header. Deviation: the band is `tile-pink` `#FFE4E6`, Figma `pastel/coral` `#FFF1F2` (no storefront token).
- **Journal and blog cards, Help CTA / chat band, Promo banner, Testimonials.** Restyled to the Smart Junior card language.

Hero deviations still open: the page gutter is 80 px at 1440 (Figma 120) and 24 px at 834 (Figma 32) — a sitewide container value, not a hero change; the card radius is 32 (Figma `radius/2xl` 36 has no storefront token). The hero's promo and proof values on the local database are the Figma sample copy; the owner must enter the real promotions and figures in Pages › Home.

### 16.2 Every home section from block content (2026-11-24)

Owner rule: every word, link, image and figure on a home section is a block field edited in Pages › Home; the storefront draws no copy of its own beyond generic controls (arrows, "Play", the "New" badge, a fallback when an optional label is left empty). Contract: `docs/api/cms-blocks.md`.

| Figma section | Block | What the editor sets |
|---|---|---|
| Section header (every rail) | shared fields | `eyebrow`, `eyebrow_tone` (pink · green · blue · yellow · purple · orange), `title`, `sub` |
| Shop by age `34:5735` | `age_tiles` | header; up to 8 photo cards (title, line, link, photo, tone). No cards = the 7 live age bands |
| Bestsellers `34:5742` | `product_rail`, `layout: grid` | header; up to 6 category chips (`chip_category_ids`, first chip `all_label`) — the server runs the rule inside each category; the "more" button text (`see_all_label`) |
| New arrivals `34:5779` | `product_rail`, `layout: slider` | header; see-all + prev/next in the header |
| Gifts & combos `57:12772` | `product_rail` with `band: pink` | any rule (a gift category or a manual pick) on a full-width pastel band |
| Promo banners `34:5763` | `promo_banners` (new) | 1–2 banners: eyebrow, title, line, button, photo, tone |
| Why Smart Junior `34:5786` | `why_band` (new) | eyebrow, title, paragraph, up to 4 figures typed by the owner (never defaulted), photo |
| Video reel `55:12790` | `video_reel` (new) | header, band, see-all; up to 12 reels: video link that plays in a popup on the page — YouTube (via youtube-nocookie.com), Facebook, Instagram, or a hosted .mp4/.webm; the player loads only on play, 9:16 poster, title, length (read from YouTube or the file after save; a typed one overrides; Facebook/Instagram are typed), views caption, optional product chip (listable products only) |
| Journal `34:5851` | `blog_teaser` | header, see-all switch (→ `/blog`) |
| Help CTA `34:5872` | `chat_band`, `tone: yellow` | title, line, WhatsApp button text, hotline button switch (both numbers come from Settings › Store › Business and stay hidden while they are the sample) |
| Product card "নতুন" | API `is_new` | published within `catalog.new_badge_days` (default 30) |

The local database carries the Figma sample copy and AI placeholder photos for these sections (version 8 of the home layout); the owner replaces the figures, videos and photos in Pages › Home. The `testimonials` block is no longer on the home layout; the reel took its place (§10).

Remaining deviations (storefront):
- **Headers.** Section headings are 34 px (`t-h1`) against Figma's 32. The pink eyebrow and the gifts band use `tile-pink` #FFE4E6 against Figma #FFF1F2. Purple text is `grape` #7C3AED against Figma #6D28D9.
- **Age cards.** Titles are 27 px against 24. The sky card uses `tile-sky` #E0F2FE against Figma #BAE6FD.
- **Promo banners.** Radius is 32 against 36. The card grows to fit three-line Bangla titles, where Figma has a fixed 300 px height.
- **Why band.**
  - Stat tiles are `surface/12` on navy; Figma uses ink/700, which has no token.
  - Values use the deco tints.
  - Radius is 32.
- **Reel.**
  - Only the poster is the video link, so it is not nested with the product-chip link.
  - The sub-line stays visible on mobile.
  - Product names follow the page language.
- **Bestsellers on mobile.** The header link shows the editor's `see_all_label`.
- **Help CTA on the phone.** The buttons show the hotline number and the editor's label, not Figma's short "কল করুন" / "WhatsApp".

### 16.3 Category, product, cart, checkout and order confirmed (2026-11-24)

Restyled to the Vivid frames on page `34:5658` (category `34:6106` / `34:6313` / sheet `34:6359`, product `34:6394` / `34:6677`, cart `34:6773` / `34:6922`, checkout `34:7021` / `34:7187`, order confirmed `34:7265` / `34:7307`). Behaviour is unchanged: no-JS forms, idempotency, the address cascade, tracking, JSON-LD, the sticky bars.

**Shared pieces.**
- `components/layout/MobileTopBar` and the `PageShell` `mobileTopBar` slot. Below lg the top bar replaces the site header and carries the page's h1; from lg the site header is back. It is used on the cart ("Your cart (n)"; back to home), the product (product name; back to its category) and checkout (back to the cart, a trailing "Secure" lock).
- The icon set has `lock`, which is used on the cart and checkout CTAs.
- e2e specs find the page title with `getByRole('heading', { level: 1 })`. The DOM holds two h1s and only one is displayed at a time.
- The ListingView restyle also applies to brand, search, all-toys and flash-sale listings.

**Deviations common to all five pages.**
- Hairlines and card borders use `line-default` #E2E8F0, because Figma's `border/subtle` #F1F5F9 has no storefront token.
- Radius 36 (`radius/2xl`) renders as 32 (`xl-plus`).
- Headings run one step larger than Figma: `t-h3` is 21 against 20, `t-h1` is 34 against 32/36, and `t-price-lg` is 30 against 28.
- The butter and mint pastels use the `tile-*` 100 tints, not Figma's 50 tints.

**Category.**
- The hero lead is the category `tagline`, and the About card is built from the category `description`. Its heading is an i18n template ("Choosing {category} in Bangladesh").
- The collage is the first three product photos and is decorative.
- Pagination stays cursor "Show more", where Figma shows numbered pages.
- The price filter uses the API's price bands, not a slider.
- The sheet's Apply button says "Show results", without a count.
- Left out, no data: the average rating and "dispatched in 24 h" facts, the Skill and Rating facets, the "on sale" and "new" availability options, the grid/list toggle and the inline promo strip.

**Product.**
- The tabs include "Age & safety". Reviews is a link beside the tablist.
- "Buy now" has no "— pay on delivery" suffix, because online payment exists.
- The delivery card lists the API's three zones and makes no "Free" claims.
- The sticky bar has no stepper and no heart.
- The free-delivery line comes from the API threshold. There is no progress bar, which would need maths in the client.
- Left out:
  - The bestseller badge, gift chip, sold count and share button. ~~Video tile~~: built 2027-01-01 as the gallery's last slide and thumb (a link or an uploaded file, played in the photo stage; owner, 2027-01-01: no popup).
  - The skills tiles and the "What's in the box" list.
  - ~~Frequently bought together~~: built 2026-11-25, see §16.4.
- The section eyebrow is uppercase in English (`t-overline`); Figma uses sentence case.

**Cart.**
- The coupon field is always open.
- The free-delivery meter uses the API's `delivery.free_shipping`.
- The phone help card is hidden while the hotline is the sample.
- The "Delivery to" district picker is kept, although it is not in Figma.
- The mobile top bar has no "Edit", because the cart has no edit mode. The footer and the tab bar stay on the mobile cart.
- Left out:
  - ~~The cross-sell rail `34:6914`~~: built 2026-11-25, see §16.4.
  - Select-all and save for later, gift wrap, the line age badge, "reserved for 30 minutes" and a separate product-discount row.
- In Bangla the payment chips read বিকাশ / নগদ / রকেট (`payment.channels`), against §7.3, which keeps brands in English.

**Checkout.**
- There is no division select (the API has none) and no Express option (one quote per address).
- The delivery note (`customer_note`) is now on the page.
- On mobile the summary and reassurance cards sit after the form.
- The coupon button keeps the shared pill shape.
- Left out: "Most popular", the gift-wrap row, "incl. VAT" and "cancel free until shipped".
- The Figma copy about WhatsApp updates is not used. The existing call/SMS copy stays until WhatsApp order updates are live.

**Order confirmed.**
- The heading has no customer name.
- The middle fact tile shows "Placed on {date}", because the order has no delivery estimate.
- The account nudge drops "৳100 off your next order", an unconfirmed value.
- The items, delivery details and help cards are kept below the confirmation card.
- The thank-you line keeps "we will call to confirm, then SMS", for the same reason as checkout.

### 16.4 Recommendations on the product page, cart and order confirmed (2026-11-25)

The blocks come from the API's resolver (`docs/api/recommendations.md`), which applies every guardrail server-side (PRD §3.1a, rules 25b–25d). Every price, delta and bundle total is the API's. Each add from a block posts its placement as `recommendation_source`. Views, clicks and add-to-cart submits go to `POST /api/recommendation-events` (a small client island; the rails are server components). Nothing on checkout, and a test asserts it.

**Product page** (`34:6394` / `34:6677`).
- **Upgrade to** (≤ 2, in the buy-box column): no Figma frame. Compact cards with a "+৳delta" chip.
- **Frequently bought together** (`34:6643`): each item's API `unit_price`, the API `bundle_total`, and one "Add all N to cart" form that works without JS (the cart route handler adds up to 3 `variant_id`s in turn).
  - No struck-through total and no "You save" line: the API sends no saving figure. The subtitle drops Figma's "10% off".
  - The ticks are display only; the set is added whole.
  - Items are top-aligned. The border is `line-default`, the radius 32, and the total panel `tile-mint` (100 tint).
  - There is no mobile frame. Below 1024 the items sit three across over the total panel, without ticks.
- **Goes well with** (≤ 4, pink eyebrow) and **Next stage** (≤ 4, purple eyebrow): the related-rail layout. Next stage has no Figma frame.
- "You may also like" leaves out anything shown above it.

**Cart** (`34:6914`).
- The heading is `t-h2`: 27 px from 1024 against Figma's 24.
- The shared ProductCard keeps its age pill.
- 4 cards from 1024. The API sends up to 8; the rest show only in the mobile swipe row.
- The rail sits below the whole cart, so on mobile it comes after the summary, destination and help cards.

**Order confirmed.**
- No Figma frame. Up to 4 cards in the cart rail's language, last on the page, inside the 760 px column.

**Copy to review.** These Bangla strings are drafts: the Upgrade title "আরেকটু ভালোটি নিন" and the order rail title "ওর আরও যা ভালো লাগতে পারে".


### 16.5 Inner pages and the Concept E footer (2026-11-25)

Frames 07–31 (`docs/_design/08-sj-inner/00-shared.md` §6.1, §7.1, §8.1) and the Concept E footer (`201:2882`) are coded. Behaviour is unchanged: the same routes, no-JS forms, API calls, cookies, redirects, JSON-LD and tracking rule (number + phone, a failed lookup never says which field).

**Shared building blocks** are in `components/ui/`: Notice, StatusPill, OrderTimeline (+ TimelineCourier), EmptyState, Breadcrumb, PageHeaderBand, SegmentedLinks / SegmentedRadios, Switch, Select / FieldHelp / FieldError, `field-styles`, Avatar and Card. They are all server components. Token mapping for the pastels without a storefront token:

| Figma | Code |
|---|---|
| `bg/muted` | `bg-subtle` |
| sky | `tile-sky` |
| mint | `success-subtle` |
| blush | `tile-pink` |
| butter | `accent-subtle` |
| lilac | `tile-lavender` / `grape-subtle` |
| coral | `tile-peach` / `brand-subtle` |

**Footer (Concept E).**
- The structure is the wavy butter band, then four link columns with accent bars, then contact tiles, then the play strip, then the deep-blue bottom bar.
- The play strip is inline SVG, `aria-hidden`. Its motion is CSS keyframes only (wave, bob, sway, twinkle) and computes to `none` under reduced motion. It adds no client JS.
- Below 1024 the link groups are `<details>` accordions.
- The night-sky art is removed. `FooterArt` keeps only `Sparkle` and `ConfettiPattern`.
- Deviations:
  - "We accept" shows COD only.
  - The address row is shown only once the owner sets one.
  - The social circles come from the `social` config.
  - Lagoon falls back to `deco-sky`.
  - The 500 page drops the whole contact column (`showContact={false}`).

**Bugs and open questions, as coded.**
- B1: the 500 page and global error show no phone. The header hotline slot hides; there is no call button.
- B2: order detail shows "Pay now" when `payment.retry_allowed`.
- B3: the brands index shows `logo_url`; without one, a monogram tile. The brand page hero carries the same tile (new `logo` slot on ListingView / ListingHero).
- O3: courier names stay English in Bangla (`courierLabel`).
- O4: the account inner pages use the cart-style mobile top bar. Verify keeps the full header.
- O5: confetti appears on list and info headers only.
- O6: the delivery-charge page puts the estimator and the zone table side by side at 1440.
- O7: delivery details on mobile tracking stay hidden.
- O8 / O9: copy and the "forgot" targets are as shipped.
- O10: an unpaid online order reads "Payment pending".
- O11: address cards add the division unless it repeats the district.
- O12: the 404 button goes to `/toys`; the empty-brand button reads "All brands".
- O14: suggestion prices are `fg-primary`, and sale pink only with a `compare_at_price`.

**No-phone copy while the hotline is the sample.** These keys keep error and help text from naming a placeholder: `track.tooManyNoPhone`, `payment.reasonsNoPhone.*`, `notices.failedNoPhone`, `verify.helpBodyNoPhone`, `maintenance.bodyNoPhone`. `order.helpBody` loses the unconfirmed hours. Maintenance shows variant B (no contact) until a real hotline is set.

**Deviations common to the pages** (as §16.3):
- Radius 36 renders as 32.
- Hairlines use `line-default`.
- Headings run one step larger than Figma.
- The container is 1280 with 80 px gutters (Figma: 1200 with 120).
- Fields are 48 tall (Figma 52 on contact).

**Deviations by page.**
- **Sign-in pages.**
  - The phone bottom tab bar still shows; spec §0 says none.
  - The wrong-code boxes render empty, because the code is never echoed.
- **Account area.**
  - The tab bar highlights from the path (Wishlist on `/account/wishlist`).
  - The top-bar title is body-strong.
  - The empty states are a local `AccountEmpty` with a pastel disc per page.
  - Not built (no API): invoice, returns, reorder and back-in-stock.
- **Track and payment.**
  - The help card stays peach, and the items heading has no count. Both are the shared order-confirmed parts.
- **Blog.**
  - No Messenger share: it needs a Facebook app id. Facebook and WhatsApp are plain links; copy-link is a small island.
  - No guide contents list (not drawn).
- **Search and brands.**
  - Recent-search chips keep the ✕ on every chip.
  - No counts on brand or category cards (no API).
- **Static pages and delivery charge.**
  - The estimator still collapses its selects after a quote (shared with the PDP).
  - "More from" on the FAQ page appears only when the route passes the pages.

**Not covered by the mock API**, so checked on fixtures rather than in e2e:
- filled blog and guide pages
- section-built FAQ, Contact and stacked pages
- saving an address (`POST /account/addresses` has no mock handler)
- "Pay now" (every mock order is COD)

## 17. Logo palette (2026-11-25)

The owner added the new Smart Junior logo to the Foundations page: an image layer `SmartJunior 1` (`245:36323`) above `Frame 1` (`245:36322`). It is a raster board (2018 × 4096) showing the logo on cream and on dark navy, plus a colour strip. The colour tokens now follow the logo. Hexes were sampled from a full-resolution render of the strip and wordmark.

| Logo colour | Hex | Ramp | Pinned step |
|---|---|---|---|
| Sunshine yellow | `#FEC303` | `sunshine` | 400 |
| Blue | `#008CF5` | `blue` | 600 (was 500) |
| Navy | `#032360` | `slate` | 800 |
| Night (dark background) | `#000F26` | `slate` | 900 |
| Orange | `#FE611C` | `orange` | 500 |
| Pink | `#FD375A` | `pink` | 500 |
| Green | `#55BB2B` | `green` | 500 |
| Purple ("Smart") | `#591C9D` | `purple` | 800 (was 500) |
| Cream (light background) | `#FFFCF5` | `cream/50` (`#FFFCF7`) | — |

**How the ramps were built.**
- The six brand ramps in `SJ · Primitives` are rebuilt in OKLCH:
  - **Lightness** is the Tailwind step's own value, so a step keeps its contrast with white or navy.
  - **Hue** is the logo's own hue. Only yellow keeps Tailwind's hue drift, so its dark steps don't turn olive.
  - **Chroma** is scaled by the logo colour's chroma.
- Each logo colour replaces the step nearest to it in lightness, so blue lands at 600 and purple at 800.
- `slate/800` and `slate/900` take the logo navy and night. The rest of slate is unchanged. Light mode does not reference these ramps, so it is unchanged.

**Vivid alias changes:**
- `bg/canvas` → `cream/50`
- `brand/lagoon` and `border/brand` → `blue/600`
- `brand/grow` → `purple/800`
- `effect/focus-ring` → `#0264B2`
- `effect/glow-primary` → `#C0440A` at 28%
- `effect/glow-accent` → `#FD375A` at 28%

Every other alias keeps its step and picks up the new hue.

**Key ratios:**
- white on `action/primary` (`orange/700` #C0440A): 5.2:1
- white on `blue/700`: 6.0:1
- navy on cream: 14.5:1

The `SJ/Elevation/*` styles are raw `#1e2140` and were not changed.

**Code.**
- `sj-*` in `packages/tokens/src/figma-variables.json` is re-exported from Figma, and `sj-cream/50` is added.
- In the `smart-junior` mode:
  - `color/bg/canvas` → `sj-cream/50`
  - the logo inks: `deco/coral` → `sj-orange/500`, `deco/sky` → `sj-blue/600`, `deco/grape` → `sj-purple/800`
- The AA gate passes all 150 pairs.

**Not done.**
- The storefront `Wordmark`/`LogoMark` still draws the old squircle mark. The new logo exists only as a raster, so it needs an SVG source before it can replace them (open question §6, "Real assets").
- The Figma header and footer Logo component (`5:51`) is also still the old mark.

### 17.1 Buttons, hero and cart (owner, 2026-11-25)

The first logo pass changed only the dark, readable shades, so the site barely changed. The owner then chose the logo colours themselves, with these readable combinations:

**Buttons are pink** (owner: "change the button color with pink").
- The fill is `pink/600` `#E40F47` with white text, 4.7:1.
- The exact logo pink `#FD375A` fails with both white (3.6:1) and navy (4.2:1).
- Hover is `pink/700`.
- Code: `bg/brand`, `bg/brand-shelf`, `bg/brand-subtle(-shelf)` and `border/brand(-subtle)` → `sj-pink/*`.
- Figma Vivid: `action/primary`, `-hover` and `-soft` → `pink/600`, `/700` and `/50`; `effect/glow-primary` → `#E40F47` at 28%.
- "Buy now" and the "অফার ও ডিল" button are now the same pink.

**The hero, the footer bottom bar and blue cards use the logo-sky blue `blue/500` `#399DFE`, with navy text (5.3:1).**
- The exact logo blue `#008CF5` reaches only 4.3:1 with navy and 3.5:1 with white.
- The headline's accent word is the logo purple (`deco/grape`), because sun yellow on that blue is 1.75:1.
- Code: `bg/teal` → `sj-blue/500` and `text/on-teal` → navy. `HeroBlock`, `HomeHero` and the `SiteFooter` bar now use `text-fg-on-teal`, and the footer's locale switch uses the new `segment-on-teal` variant.
- Figma Vivid: `bg/brand-strong` and `action/cart` → `blue/500`, `text/on-cart` and `icon/on-cart` → navy.

**Cart buttons are an orange tint with an orange border** (owner).
- The background is the logo orange `#FE611C` at 12%, with a 1.5 px `#FE611C` border (3.0:1 on white, which meets the 1.4.11 minimum) and a navy icon and label.
- The hover tint is 20%.
- The border was darkened on request (owner: "border bit light") to the new `border/cart` token: Vivid `orange/700` `#C0440A`, 5.2:1 on white. The other modes alias `border/brand`. The token is in Figma `SJ · Color` and in the code export, and the AA gate checks it.
- This covers the product card square, the PDP cart button and "add all" in Frequently bought together.
- Code: `deco-coral` utilities in `CardCartButton`, `product/buttons.ts` and `FrequentlyBoughtTogether`.

**Button corners are smaller** (owner).
- Regular buttons go from `radius/md-minus` (14) to `radius/sm` (10).
- The card cart square goes from 10, and 14 at `lg`, to 8, and 10 at `lg`.
- Fields, cards and images keep 14.

**Cart button in Figma (2026-11-25).**
- `action/cart` (Vivid) aliases a new primitive, `orange/alpha-12` (#FE611C at 12%). The Light value is unchanged.
- All 129 cart controls on page `34:5658` got a 1.5 px inside stroke bound to `border/cart`: 126 card squares, the PDP cart row button, the mobile sticky-bar button and "add all" in Frequently bought together.
- Their labels and icons already bind `text/on-cart` and `icon/on-cart`, which are navy.

**Contrast.** Each check composites the tint over the background the control actually sits on: `bg/surface` (127 controls), `bg/canvas` (1) and `pastel/mint` (1).

| Pair | Ratio | Needed |
|---|---|---|
| Navy label and icon on the tint | 12.4–13.0:1 | 4.5:1 |
| Border against the page | 4.9–5.2:1 | 3:1 |
| Border against the tint | 4.3–4.5:1 | 3:1 |
| White on Buy now pink | 4.7:1 | 4.5:1 |

**Side by side.** In Product Card (`9:146`), the cart square now matches Buy now:
- 44 × 44 on desktop (was 40) and 36 × 36 on mobile (was 32)
- both bound to `radius/sm`; Buy now on desktop was `radius/md`

All 126 card instances follow, with no height mismatch. Code: `CART_SQUARE` is `size-9 lg:size-11 rounded-sm`, measured at 36 / 44 px and 10 px, the same as Buy now.

**Figma is still behind code on one point:** the Button radius outside the product card is still `md`. The hero and footer-bar text was fixed in §17.2.

**Product card hover border (owner, 2026-11-25).**
- Product Card (`9:146`) has a new `State` property:
  - `State=Hover` (`258:3063` desktop, `258:3079` mobile) adds a 1.5 px inside stroke and `SJ/Elevation/e2`.
  - The stroke binds the new `border/card-hover` variable: Vivid `pink/600`, Light aliases `border/brand`. A new variable is needed because Figma's Vivid `border/brand` is blue, while code's is pink.
- The Default variants carry a prototype `ON_HOVER → CHANGE_TO` Hover, smart-animated over 320 ms on the standard curve.
- Code: the card has a transparent 1.5 px border at rest, so nothing shifts on hover.
  - On hover and keyboard focus: `border-line-brand` and `shadow-e2`.
  - The transition covers `box-shadow` and `border-color` on `--tm-duration-slow` with `ease-standard`. It is off under reduced motion.

### 17.2 Button "toy pop" hover, and the Figma components in the new colours (2026-11-25)

**The Components page (`2:4`) renders in Vivid.**
- The page sets `SJ · Color` to Vivid explicitly. The 44 component sets that were inheriting Light now show the logo palette.
- The mode lives on the page, not on the components, so instances on the Light page (`0:1`) are unchanged.

**The hero and footer bar are navy on blue in Figma too**, matching code.
- **What changed.** On `bg/brand-strong`:
  - `text/inverse` → `text/primary`, and `icon/inverse` → `icon/default` (fills and strokes)
  - the headline accent `brand/sun` → `brand/grow` (purple)
- **Where.**
  - Vivid page: 607 fill paints, 425 strokes and 6 mixed-text ranges, mostly in the per-screen footer and hero instances.
  - Components page: 28 fills and 20 strokes, so the footer main components carry it too.
- **Contrast** on `blue/500`: navy 5.3:1, and the purple accent 3.7:1 (display size only, so the 3:1 large-text minimum applies).

**Icon Button `Variant=Cart`** (L, M and S, each Default and Hover):
- binds `action/cart` (the orange tint), a 1.5 px `border/cart` stroke and an `icon/on-cart` icon, with `Icon/ShoppingCartSimple` by default
- the Product Card uses it, so all 126 card cart squares on the Vivid page are `Variant=Cart`, with no colour overrides needed

**The hover interaction, "toy pop".**
- **What happens:**
  - The button springs up 3 px with a squash-and-stretch wobble onto a toy-brick ledge. The ledge is a deeper shade of the button's colour, with a soft glow.
  - A glint sweeps across once, and two sun-yellow sparkles twinkle at the top-right. They are white on the yellow button.
  - The icon wiggles. The cart icon rolls forward and back instead.
  - Pressing squashes the button onto its ledge. Keyboard focus gets the lift and the ledge.
  - Reduced motion keeps only the colour change.
- **Code:** `components/ui/button-fx.css`, loaded with the footer. It selects `bg-brand`, `bg-accent` and `border-line-cart` buttons and uses token colours only (`color-mix` over `--tm-*`).
- **Every button (owner, 2026-12-19: "add same interaction all button").** Other buttons opt in with `sj-btn-fx`: the white and outline buttons (hero outline, listing reset and load more, product-page outline, section and account outlines, chat outline, the promo banner's white CTA, notify me) and the candy `buttonClass` primary, secondary and outline. They take the brand pink ledge; a navy face takes a navy ledge. The glint stays on the solid faces only, so the gradient primary keeps its image. A link that already uses its `::after` (the hero cards stretch theirs over the card) wraps a `sj-btn-face` span instead, and the link's hover, focus and press drive it, so hovering the card pops its button. Ghost and text links, chips, toggles and pagination keep their own states.
- **Figma:**
  - Button and Icon Button have a `State` property. Hover exists for `Primary`, `Secondary`, `Soft` and `Cart`.
  - Each Hover variant has two drop shadows, both bound to variables: the ledge (y 4, blur 0) and the glow (y 14, blur 22, spread −8).
  - Each Hover variant also has a `Sparkle` instance at the top-right and its icon scaled 1.15 and rotated.
  - Every Default variant smart-animates into its Hover on `ON_HOVER`: 200 ms on the spring curve.
  - Not representable in a variant: the 3 px lift, the moving glint and the wobble keyframes. These are code only.
- **New `SJ · Color` variables**, Figma only. Code derives the same colours with `color-mix`, so none of them is exported:

  | Variable | Vivid value |
  |---|---|
  | `effect/shelf-primary` | `pink/800` |
  | `effect/shelf-secondary` | `sunshine/700` |
  | `effect/shelf-cart` | `orange/800` |
  | `effect/glow-secondary` | `#FEC303` at 45% |
  | `effect/glow-cart` | `#C0440A` at 35% |
  | `border/card-hover` | `pink/600` |

  There is also one new primitive, `orange/alpha-12`.
- **New component:** `Sparkle` (`263:3136`), filled with `brand/sun`.
- **Layout:** the Components page was re-laid-out so nothing overlaps. Everything below Button moved down 144 px, and everything below Icon Button a further 136 px. The overlap audit is clean.

**Product card image zoom (owner, 2026-11-25).**
- On hover and keyboard focus, the photo scales to **1.07** (was 1.04). The zoom and the alternate-photo fade both run **0.45 s on CSS `ease`** (was 320 ms on the standard curve). Reduced motion still drops the zoom.
- Code: `.product-card-media` and `-alt` in the storefront's `app/tailwind.css`. 0.45 s is a one-off value from the owner and is not a motion token.
- Figma: the Hover variants' `Photo` is 1.07× about its centre, inside the clipping `Media` frame. Default → Hover smart-animates over 0.45 s on `cubic-bezier(.25,.1,.25,1)`, which is CSS `ease`.

**Shop-by-age cards hover like the product card (owner, 2026-11-25).**
- **Code:** `AgePhotoCard` in the storefront's `AgeTilesBlock.tsx`.
  - At rest the card has a transparent 1.5 px border. On hover and keyboard focus it turns `border-line-brand` with `shadow-e2`, eased over `--tm-duration-slow` on `ease-standard`.
  - The photo zooms to 1.07 over 0.45 s on `ease`, inside its rounded crop.
  - Reduced motion drops the motion. The card size does not change.
- **Figma:** Age Card (`9:176`) has a new `State` property, with Hover variants `265:3138` (desktop) and `265:3146` (mobile).
  - Hover adds a 1.5 px `border/card-hover` stroke and `SJ/Elevation/e2`, and its photo is cropped at 1.07.
  - The Default photos moved from FILL to an exact cover CROP, which looks identical, so the two can smart-animate. Default → Hover runs 0.45 s on CSS `ease`.

### 17.3 Shop by age: five layout variations, B1 built (2026-11-25)

**Owner requests.** A second layout for the "বয়স অনুযায়ী কিনুন" section, then "the other options also" and "another version with a different concept". Two drafts were rejected and deleted: a growth-steps staircase and wide age rows.

**The age cards have no hover border in any version** (owner). Hover is the lift (e2/e3) and the photo zoom only. The product card keeps its border (§17.2).

The variations sit on page `34:5658`, desktop and mobile, at the right of the screens:

| Variation | Component | Pattern |
|---|---|---|
| **B1 Photo overlay grid** (built) | `Age Card · Overlay` `274:3195` | full-bleed photo, a gradient in the card's tone, white age and theme, tone tag, white arrow |
| B2 Bento grid | `Age Tile · Bento` `275:3208` (Tall, Wide) | one tall feature tile, one wide and two small |
| B3 Circle portraits | `Age Card · Circle` `274:3250` | round photo on a tone ring, text centred below |
| B4 Polaroid scrapbook | `Age Card · Polaroid` `275:3243` | white print, tape in the tone, alternating tilt |
| B5 Toy-road journey | `Age Stop · Journey` `277:3244` (Above, Below, Right, Left) | a winding road with a toy car (Phosphor CarProfile, fill), stops along it, a "বড় হও!" finish |

Every component has Default and Hover states, and a 0.45 s CSS-`ease` smart-animate between them.

**B1 is built on the site** (owner: "Implement the overlay age card"). It is `AgePhotoCard` in the storefront's `AgeTilesBlock.tsx`.
- **The card:** 236 / 320 / 380 px tall (mobile / md / lg). The title is split into a number and a unit with `leading-none`, so the age and the line sit 2–4 px apart (owner: "reduce the age and subtitle between space"). The arrow is pinned bottom-right.
- **Each card's gradient is its own tone** (owner: "multiple gradient color for each card"):
  - **Colours:** the tone's deepest ink at 95% → 85% at 55% → clear, over the **lower half** of the card (owner: "reduce it"; it was the lower 75%). The inks are `text/ink-butter`, `-pink`, `-sky`, `-mint` and `-coral`; purple uses `deco/grape`.
  - **Contrast**, over a pure-white photo: the line and the age are both at least 5.1:1 for every tone.
- **Hover and focus:** `shadow-e3` and the photo at 1.07 over 0.45 s `ease`. Reduced motion keeps the card still.
- **Tests:** `tests/age-overlay-card.test.ts`.

**Figma follows the site.**
- **Home screens:** the 12 Age Card instances on the Vivid home screens (desktop, tablet and mobile) now use `Age Card · Overlay`. Their overrides were reset, then the content and tone were re-applied.
- **The scrim** covers the lower half. It is a gradient, `bg/scrim-clear` → `pastel/*-ink` at 45% and 100%, with the layer at 90%.
- **New variables:**
  - primitives `slate/800-alpha-0` and `-alpha-88`
  - `SJ · Color` `bg/scrim-clear` and `bg/scrim`
- **Gotcha:** when a paint or gradient stop is bound to the same variable as the main component's default, Figma renders the fallback colour you pass. Always pass the resolved colour as the fallback.
- **Overlap audit:** clean on both pages.

### 17.4 Button icons go after the label, except Buy now (owner, 2026-11-26)

**Rule.** A button with a label and an icon shows the icon **after** the label. **Buy now** is the one exception: its lightning icon stays **before** the label. Icon-only buttons, chips, nav pills, list rows and plain text links are not affected.

**Figma** (Button `5:124`, all 24 variants):
- Each variant has a trailing `Icon end` layer after `Label`. It is bound to the `Icon` swap and to `Show icon`, so `Show icon` now means the trailing icon.
- The leading `Icon` layer is behind a new boolean, `Leading icon` (default off). It uses the same `Icon` swap.
- Buy now instances (`এখনই কিনুন`, `Buy now`, and the PDP's `এখনই কিনুন — ডেলিভারিতে পেমেন্ট`) that had an icon now have `Leading icon` on and `Show icon` off. That covers 78 on the Vivid page, 2 on the Light page and 2 on Components (including the Product Card main component).
- Vivid page after the change: 101 other buttons show a trailing icon and 90 show none. Smart-animate to Hover is unaffected because Default and Hover have the same layer names.

**Code** (storefront): in 42 buttons across 27 files, the `<Icon>` moves after the label. Buy now in `ProductCard`, `PurchasePanel` and `AddToCartBar` keeps the icon first. The button helpers use symmetric padding, and `button-fx.css` selects `> svg` without regard to position, so no styles changed.

### 17.5 Placeholder values lose the dashed outline (owner, 2026-11-26)

- Every `placeholder:<what>` frame had a dashed stroke (4/3, `border/default`). That stroke and its dash pattern are now removed on all pages.
- Edited directly: 19 frames on Components (mainly the footer and header main components) and 100 on the Vivid page. The other ~490 instances followed their main components. A final pass found none left on any page.
- Placeholders are still marked by the `placeholder:*` layer name and the bracketed `[…]` text. They are still never real-looking values and never tel:/mailto:/wa.me links.
- Not changed: the order-detail `Details` frames (dash 6/4) and the delivery-lane lines, which are design dashes, not placeholder marks.
- **Code:** the footer's `placeholderFrame` (SiteFooter.tsx) drops `border border-dashed … px-1`. `data-placeholder` stays.

### 17.6 Footer menu links: hover without an underline (owner, 2026-11-26)

- **No underline.** The menu links and the contact links (WhatsApp, Messenger) no longer underline on hover.
- **Hover and keyboard focus:**
  - The link turns from `text/secondary` to `text/primary`.
  - It slides 6 px right on the spring curve.
  - A 6 px dot in its column's accent pops in at its left. The colours are the heading bars': Shop `brand/sun`, Help `brand/learn`, Company `brand/play`; contact uses `brand/lagoon`.
  - The dot is absolutely positioned and the slide is a transform, so nothing reflows.
  - Reduced motion keeps the colour change and the dot, with no slide and no pop.
- **Figma:**
  - New component set `Footer Link` (`286:3195`) on Components, with `State=Default` (`286:3189`) and `State=Hover` (`286:3192`) and a `Label` text property.
  - Default smart-animates into Hover `ON_HOVER`: 200 ms on the spring curve, the same as the Button.
  - In Default, the `Dot` is 2 px at 0 opacity; in Hover it is 6 px at full opacity and sits at x −4. The label is padded 6 px in Hover.
  - The 17 desktop links in the footer main component (`200:2724`) are now instances, with each column's `Dot` fill bound to its accent. All 39 screen footers on the Vivid page follow, at an unchanged 619 px height.
  - The mobile footer has no visible links, because its sections are closed accordions.
- **Code:** `.sj-foot-link` in `components/layout/footer/footer.css`. `SiteFooter.tsx` sets `--sj-foot-dot` per column.

### 17.7 Toys in action (খেলার মুহূর্ত): four reels across on desktop (owner, 2026-11-26)

- **Desktop (≥ 1024):** 4 columns, not 5. The header's prev/next arrows page to the rest. Tablet and mobile keep the sideways 156-px scroller.
- **Figma:** in `Reels` (`55:12811`) on the Vivid desktop home, the fifth card (`55:12892`) is hidden and kept as the "next" slide. The four visible cards fill the row at 282 px, which makes the band about 110 px taller. The home frame is auto-layout, so it grew to 8,976 px with no overlap.
- **Code:** in `VideoReelBlock.tsx`, the no-JS grid is `lg:grid-cols-4`, which hides from the 5th item, and the slider track is `*:w-1/4`. At 1440, measured: 4 reels of 326 px each.

### 17.8 Listing grid: three columns on every desktop width (owner, 2026-11-26)

- The product grid on `/toys`, category, brand and search pages (`ListingView`) is now 2 columns on mobile and 3 from `md` up. The `2xl:grid-cols-4` step is gone. It used to switch to 4 columns at 1536 px and wider.
- Figma already drew 3 columns (rows of 3 × 280 inside the 888-px results column) on Category `34:6106`, Search `209:24225` and Brand `214:27508`, so only the code changed.
- Measured with Playwright: 3 columns at 1440 and at 1920 on `/toys` and `/categories/building-blocks`.
- Not changed: the flash-sale page grid and the home rails (`railRowClass`), which are not listing pages.

### 17.9 Filtering without a page reload, with skeleton cards (owner, 2026-11-26)

**Behaviour.**
- On `/toys`, category, brand and search pages, changing a filter no longer reloads the page.
- What updates in place:
  - the desktop sidebar's auto-apply (400 ms debounce, unchanged) and the mobile sheet's Apply
  - removing a chip, Clear all, Reset, sort, load more, numbered pages
  - the category facet links
- The URL, history and the back button work as before, and the filter ticks follow the back button.
- Filter changes keep the scroll position. A new page of results (`cursor` or `page`) scrolls to the top.
- The mobile sheet and the sort menu close after applying, as before.
- Without JavaScript, every control is still a plain GET form or link (progressive enhancement), and the page is still server-rendered from the URL.

**Loading state: skeleton product cards.**
- If the answer takes more than 150 ms, the grid, the empty state and the paging are replaced by 6 skeleton cards: two rows on desktop, three on mobile. The result count dims.
- The filters stay usable during loading.
- The skeleton has the card's exact shell, so nothing jumps when the results arrive: image, rating, two title lines, price, then the cart square and the Buy now bar.
- It pulses only when motion is allowed. It is `aria-hidden`; the count line is the `aria-live` region.

**Figma.**
- New component set `Product Card Skeleton` (`289:3280`) on Components, beside Product Card, in `Size=Desktop` (272 × 448) and `Size=Mobile` (171 × 319). It uses the same padding, gap, radius and `SJ/Elevation/e1` as Product Card.
- New `SJ · Color` variable `bg/skeleton` (`289:3257`): Vivid → `slate/200`, the same `#E2E8F0` as the code's `bg-skeleton`; Light → `ink/100`.

**Code** (storefront):
- `components/listing/ListingSoftNav.tsx`: intercepts GET form submits and same-page link clicks inside `#listing-root` and calls `router.push`. A MutationObserver keeps uncontrolled inputs in step with `defaultChecked`, and `aria-busy` is set after 150 ms.
- `ProductCardSkeleton.tsx`, and `.listing-skeleton` in `listing.css`.

**Verified** with Playwright against the dev server, using a marker on `window` that a full reload would wipe. With no page reload, all of these work:
- ticking a filter (focus stays on the checkbox), a second filter, Clear all (no ticks left) and back (ticks restored)
- sort (the menu closes)
- the skeleton (shown while a delayed request is in flight, hidden after)
- mobile sheet Apply (the sheet closes)

No console errors.

### 17.10 The real logo and its exact palette (owner, 2026-11-26)

The owner added the real logo as vectors, with its colour swatches, on Foundations: `Logo And Branding color` (`291:3396`), with `Main Logo` (`291:3395`) and eight swatches (`291:3399`). It replaces the raster board from §17. The §17 hexes were sampled from that raster. These swatches are exact, so the ramps are re-pinned to them.

| Swatch | Hex | Pinned at | Was |
|---|---|---|---|
| Purple ("Smart") | `#581C9C` | `purple/800` | `#591C9D` |
| Yellow (bulb) | `#FDC403` | `sunshine/400` | `#FEC303` |
| Blue ("n") | `#00A1D8` | `blue/500` | `#008CF5` at `blue/600` |
| Green ("r") | `#48B123` | `green/500` | `#55BB2B` |
| Red (rocket) | `#F6312B` | `red/500` | Tailwind `#EF4444` |
| Orange ("J") | `#FD5E03` | `orange/500` | `#FE611C` |
| Amber ("u") | `#FDB801` | `sunshine/500` | `#F2A00A` |
| Deep purple | `#521D93` | not pinned: it sits between `purple/800` and an unused 900 | — |

The pink ramp keeps its hue. Its 500 is pinned to the gear's `#FC3C59` (was `#FD375A`), because the gear is in the logo and the swatches have no pink.

**How the ramps were rebuilt.** The §17 method was reused. Every step keeps its OKLCH lightness, so contrast with white and navy barely moves. Each step takes the swatch's hue, and its chroma is scaled by the swatch's chroma. The swatch replaces the step nearest to it in lightness. This moved blue's pin from 600 to 500, because the real blue is lighter than the sampled one. The blue ramp is now a slightly more cyan sky.

**Where the values were written:**
- Figma `SJ · Primitives`: 60 values.
- The raw effect colours in `SJ · Color`: focus ring `#036C92`, glow-primary `#E21945` at 28%, glow-accent `#FC3C59`, glow-secondary `#FDC403`, glow-cart `#BF4502`, and `orange/alpha-12` (now `#FD5E03` at 12%).
- The `sj-*` primitives in the Toy Mart library: 60 values.
- `packages/tokens/src/figma-variables.json`.

**Key ratios.** The AA gate passes all 155 pairs.

| Pair | Ratio |
|---|---|
| Navy on `blue/500` `#00A1D8` (hero, footer bar) | 5.0:1 |
| White on `pink/600` `#E21945` (buttons) | 4.7:1 |
| White on `orange/700` `#BF4502` (cart border) | 5.2:1 |
| White on `blue/700` `#036C92` (links) | 5.9:1 |

**The dummy logo is gone** (owner: "remove the dummy logo").
- **Figma.** The Logo component (`5:51`) now holds the real vector logo, with `constraints: SCALE`, so instances scale cleanly:
  - `Full, Light`: 118.5 × 56
  - `Full, Dark`: the logo on a `bg/surface` plate, 159 × 76. It was a navy plate, but the purple "Smart" disappears on navy.
  - `Mark`: the logo's rocket alone, 18 × 44. The footer mascots use it.
  - `Stacked`: 203 × 96. The logo is already stacked, so this is the same art.
  - 21 instances on Components, 1 on the Vivid page and the Cover logo were resized to the new aspect ratio. The other 270 inherit the new size.
- **Code** (storefront):
  - `public/images/brand/smart-junior-logo.svg` is the Figma export, and `smart-junior-rocket.svg` is the rocket cut out of it.
  - `Wordmark` now renders the logo as a static `<img>` in its own colours: `h-11`, and `h-14` from `lg`. It is brand artwork, so its own hexes are allowed, the same as an uploaded logo.
  - `LogoMark` is the rocket, used as the footer mascot (`PlayStrip`).
  - An uploaded logo in Admin › Settings › Site & branding still wins over this fallback.
  - The `PLAY • LEARN • GROW` tagline is not part of the real logo, so it no longer shows.

### 17.11 Home hero: V2 "Rainbow pop", a more vibrant alternative (owner request, 2026-11-26)

The owner asked for another version of the home hero in vibrant colours. It is a design alternative for the owner to choose; the live hero (`34:5661` / `34:5884`) and the code are unchanged.

**Where:** page `34:5658`, below the Shop-by-age variations: `Hero — V2 Rainbow pop · Desktop 1440` (`314:45061`, x 9780, y 5200) and `· Mobile 390` (`314:45263`, x 11380). Each one is a clone of the live hero in a wrapper that sets `SJ · Color` and `SJ · Type` to Vivid. The overlap audit is clean.

**What changes from the live hero:**
- **Main card:** a linear gradient, `purple/800` → `purple/600` → `pink/600` (left to right on desktop; pink at the top on mobile, behind the photo). The stops are bound to the primitives.
- **Copy:** headline, body and proof in `text/inverse` (white). The accent word "খেলনা" is in `brand/sun`.
- **Primary CTA:** `action/secondary` (sunshine) with a navy label and icon. Pink buttons would disappear on the pink end of the gradient. The outline button and the butter eyebrow stay the same.
- **Decoration:** the two blobs are `orange/500` and `blue/500` at 55%, and the active slider dot is `brand/sun`.
- **Flash-sale card:** solid `pink/600` with white text, and the photo tile in `pink/100`.
- **STEM card:** solid `sunshine/400` with navy text, and the photo tile in `sunshine/100`. A saturated tile multiplies the photo, which turned the teddy red.

**Contrast (estimated from the palette, not re-measured):**
- white on `purple/800` and `purple/600`: ≥ 5.5:1
- white on `pink/600`: 4.7:1
- sun on `purple/600`: about 4.2:1, which passes for large text only, and the accent word is display size
- navy on sunshine: ≥ 9:1

**Not done:**
- **No semantic tokens yet.** The gradient and the promo-card fills bind primitives, which is a rule-26 defect in code. If the owner picks V2, add tokens (for example `bg/hero-gradient-*`, `bg/promo-sale`, `bg/promo-highlight`) before building it in `HeroBlock`/`HomeHero`.
- **No tablet frame.**

### 17.12 Home hero: V3 "Toy blocks", a second alternative (owner request, 2026-11-26)

The owner asked for "another unique concept". V2 recoloured the live layout. V3 changes the layout itself: the hero is a bento of chunky building blocks in the logo colours. Each block has toy studs along its top edge and a darker 6–8 px bottom edge for depth.

**Where:** page `34:5658`, below V2: `Hero — V3 Toy blocks · Desktop 1440` (`317:45394`, x 9780, y 6200) and `· Mobile 390` (`317:45476`, x 11380). It is built from scratch. The overlap audit is clean.

**Layout:**
- **Desktop.** The top row has the headline block (`bg/brand-strong` blue, navy text, accent "খেলনা" in `brand/grow`, three blue studs) and the photo block (yellow studs). A round orange rating sticker, "4.9★ / 12,000+ অভিভাবকের পছন্দ", is tilted 10° and overlaps the seam between the two blocks. The bottom row has four promo blocks with 3D category art:
  - ফ্ল্যাশ সেল: `action/primary` pink, white text
  - STEM সপ্তাহ: `action/secondary` sunshine, navy text
  - 0–3 বছর: `brand/learn` green, navy text
  - গিফট সেট: `brand/grow` purple, white text
- **Mobile.** The headline block has full-width stacked buttons. Then come the photo block with the sticker at its top-right corner, and the promo blocks in a 2 × 2 grid with the art on top.
- **Decoration.** A sunshine star sits on the headline block's top-right corner, and a pink dot near its bottom-right corner.

**Built from:**
- **Components:** Eyebrow (Butter), Button (Primary and Outline, M, with ArrowRight), Icon/ArrowRight.
- **Styles:** `SJ Vivid/*` text styles, with digits in Fredoka. The sticker uses `SJ/Elevation/e2`.
- **Variables:**
  - Fills bind `SJ · Color` semantics.
  - Padding, gaps and radii bind `SJ · Space` / `SJ · Radius` where a variable with that value exists.
  - Primitives are bound directly for the sticker (`orange/500`) and the bottom edges (`blue/700`, `pink/800`, `sunshine/600`, `green/700`, `slate/900`).

**Contrast (estimated from the palette, not re-measured):**
- navy on blue/500: 5.0:1
- white on pink/600: 4.7:1
- navy on sunshine: ≥ 9:1
- navy on green/500: about 5.5:1
- white on purple/800: about 10:1
- navy on orange/500: about 5:1

**Not done:**
- No semantic tokens yet for the sticker or the block edges (rule 26). Add them before building V3 in code.
- No tablet frame.
- No hover states. A natural one is a 2 px "press" that shrinks the bottom edge.

### 17.13 Home hero: V4 "Rocket launch", a third alternative (owner request, 2026-11-26)

The owner asked for another version of the home hero. V4 takes its idea from the logo's rocket. The hero is a night sky, the product photo is a planet, and the four promos are moons on its orbit. Like V2 and V3, it is a design alternative only; the live hero and the code are unchanged.

**Where:** page `34:5658`, below V3: `Hero — V4 Rocket launch · Desktop 1440` (`320:45420`, x 9780, y 7500) and `· Mobile 390` (`320:45579`, x 11380). The wrappers are clones of the V3 wrappers, so they keep the Vivid modes. The overlap audit of the top-level frames is clean.

**Layout:**
- **Sky panel.** A diagonal gradient, `purple/800` → `purple/700` → `purple/600`, with stops bound to the primitives. Small white dots (`text/inverse` at 50–90%) and 4-point sparkles in `brand/sun`.
- **Copy (desktop left, mobile top).** Eyebrow (Butter), the headline "ছোট্ট মনের বড় স্বপ্নের খেলনা" in white with the accent "খেলনা" in `brand/sun`, the body in white, and Buttons Secondary (sunshine) "নতুন এসেছে" plus Outline "বয়স অনুযায়ী কিনুন", both with ArrowRight. On mobile the buttons are full-width and stacked.
- **Trust row.** Under a 20% white divider: Money, Truck and ShieldCheck icons in `brand/sun` on a 14% white badge. The labels are "ক্যাশ অন ডেলিভারি", "সারা দেশে ডেলিভারি" and "নিরাপদ, নন-টক্সিক". It wraps on desktop and stacks on mobile.
- **Orbit (desktop right, mobile middle).**
  - **Planet.** The hero photo, cropped to a circle with an 8 px `brand/sun` ring (5 px on mobile), over a blurred `purple/500` glow.
  - **Orbit line.** A dashed white orbit at 50%.
  - **Rocket.** The logo's rocket (Logo `Type=Mark` instance) rides the orbit at the top, pointing along it, with a `brand/sun` trail arc behind it.
  - **Moons.** Four white discs with the 3D category art, each with a sunshine label pill: ফ্ল্যাশ সেল −40%, STEM কিট, 0–3 বছর, গিফট সেট.
  - **Sticker.** The V3 rating sticker (cloned) sits at the bottom of the planet.

**Contrast (estimated from the palette, not re-measured):**
- white on `purple/800`–`purple/600`: ≥ 5.5:1
- `brand/sun` on purple: display text and icons only
- navy on sunshine (buttons, pills): ≥ 9:1

**Not done:**
- **No semantic tokens yet.** The sky gradient, glow and translucent whites bind primitives or opacity. That is a rule-26 defect in code, so add tokens such as `bg/hero-sky-*` before building V4.
- **"নিরাপদ, নন-টক্সিক" is a placeholder claim.** Confirm it with the owner, or swap it for a verified one.
- **No tablet frame and no motion spec.** A slow orbit or a rocket drift would need a `prefers-reduced-motion` fallback.

### 17.14 Page switches without a reload (owner, 2026-12-06: "instant like the admin, no loading on the browser tab")

**Behaviour.**
- Every internal storefront link swaps the page in place (`next/link` through `AppLink`): no document load, no spinner on the browser tab; the header, consent banner and tags stay mounted. Back and forward work as before.
- Resting the pointer on a catalog link (home, product, category, brand, `/toys`, flash sale, blog, guides, about), a finger landing on it or keyboard focus prefetches that page in full, so the click is usually instant. Pages that show the visitor's own state (cart, checkout, account, orders, tracking, search) are never prefetched: they load fresh on click.
- A page that takes longer than 120 ms shows a thin brand bar across the top until it lands (no creep with reduced motion).
- These stay full page loads: the language switch (`<html lang>`, the Bangla line-height class and fonts come with the document), external links, `/api/…` Route Handlers, files, new tabs, cart restore links, and the maintenance and 500 screens.
- Without JavaScript every link is still an ordinary `<a href>`.
- Analytics: each switch sends a Meta Pixel PageView; GA4 counts history changes through enhanced measurement.

## 18. Live chat widget (2026-11-28, owner: "Now design the Live chat screen")

**Designed; API and admin built 2026-11-29** (`docs/api/live-chat.md`) — the widget itself lives in the storefront repository. The admin side — channel settings and the live-chat Inbox thread — is in the Toy Mart file, page 07, section `713:60396` (`06-admin-feature-checklist.md`, "Live chat").

**Where:** page `34:5658` (Vivid · বাংলা), section `Live chat widget (2026-11-28)` `345:45474` at x 12400, y 0, right of every other frame on the page (5964 × 4444 since the responsive row was added 2026-11-29; overlap audit against all top-level nodes: none). Every frame carries the Vivid modes (`SJ · Color` Vivid, `SJ · Type` Vivid). Colours, spacing and radii are bound to `SJ ·` variables; text uses `SJ Vivid/*` for Bangla and `SJ/*` for English; components are the file's own (Chip, Input, Button, Badge, Price, Status Pill, Notice, Product Card photo).

| Frame | Id | Shows |
|---|---|---|
| LC · 01 Home · Desktop 1440 · launcher | `345:45489` | Home cropped to a 900 viewport; a 64 bubble (`action/primary`, chat icon) 24 px from the bottom right, with the label "প্রশ্ন আছে? চ্যাট করুন" |
| LC · 02 Product · Desktop 1440 · panel open | `345:46168` | Product page with the 380 × 760 panel open (`349:46676`) and the bubble turned into a close button. At 900 high the clamp (below) allows 772, so 760 fits with the top 36 px from the viewport edge |
| LC · 03 Home · Mobile 390 · launcher above tab bar | `345:46830` | 56 bubble, icon only, 16 px above the bottom tab bar |
| LC · 04 Product · Mobile 390 · launcher above buy bar | `345:47339` | 56 bubble 16 px above the sticky buy bar, with an unread badge (sunshine, navy digit) |
| LC · 05 Product · Mobile 390 · panel open (full screen) | `345:47603` | Full-screen sheet (`349:46728`): back = minimise, close, 44 × 44 targets, safe-area padding. Since 2026-11-29 it shows a chip-tap question and an **AI reply signed with the team name only** (`353:46712`) |
| LC · 06 Panel · Welcome · বাংলা | `346:46552` | Navy header (team name, online status, EN switch, minimise, close), the Bangla greeting, four quick-question chips |
| LC · 07 Panel · Welcome · English (toggle) | `346:46607` | The same after the EN switch; the header now offers বাংলা |
| LC · 08 Panel · Before the first message | `346:46661` | Name and mobile number (013–019) both labelled ঐচ্ছিক (optional); the greeting says chatting works without them; **Start chat and Skip are two equal-width buttons** (Skip is now Outline, not a ghost link); the composer invites a direct question instead |
| LC · 09 Panel · Conversation | `346:46723` | Visitor bubble (navy), a **staff** reply signed "রিনা · স্মার্ট জুনিয়র টিম · 2:27 pm" with no AI label, a product card with **only View** (no Add to cart), and "রিনা লিখছে…" |
| LC · 10 Panel · Order tracking | `347:46612` | Asks for the order number **and** the last 4 phone digits (rule 22), then a result card with the Status Pill and a link to the full tracking page; a mismatch says only "does not match" |
| LC · 11 Panel · Handover | `347:46684` | "A member of our team will reply here" — the same holding line whether a person or the AI handed over — plus "closing this page keeps the chat" |
| LC · 12 Panel · Offline — leave a message | `347:46726` | Grey status "অফলাইন · সকাল 9টায় ফিরব", the offline message ("…সকাল 9টা থেকে আবার উত্তর দেব"), and a name (optional) / mobile (optional — "দিলে আমরা কল বা হোয়াটসঅ্যাপে উত্তর দিতে পারি") / message form |
| LC · 13 Panel · Reconnecting and failed send | `347:46781` | Warning banner with WifiSlash ("your text is kept"), a message "sending…", a failed one with retry |
| LC · 14 Minimised | `349:46662` | Reply preview card above the bubble, titled "রিনা · স্মার্ট জুনিয়র টিম" (a staff reply), with an unread count; minimise vs close explained |
| LC · 15 Accessibility | `349:46759` | Annotated focus order 1–7 on a copy of 09, with notes: launcher button and aria-expanded, `role="log"` + `aria-live="polite"`, the typing indicator announced once, Escape = minimise, non-modal dialog on desktop and modal sheet with focus trap on phones, no Enter-to-send during IME composition, reduced motion, `.lang-bn` line height, Western digits |
| LC · 16 Product · Laptop 1280 × 800 · panel open | `353:46716` | Panel clamped to 672 (`353:46839`, 24 px from the top, 16 above the launcher), launcher 24 from the edges; the message list takes the rest and scrolls |
| LC · 17 Home · Tablet 768 portrait · launcher | `353:47121` | The tablet home (Mobile header, no tab bar) cropped to 768 × 1024; a 56 icon-only bubble 24 px from the bottom right (`353:47478`) |
| LC · 18 Home · Tablet 768 portrait · panel open | `353:47481` | Floating 380 × 760 panel (`353:47617`) — not a sheet — above the 56 close button (`353:47540`) |
| LC · 19 Home · Tablet 1024 landscape · launcher | `353:48868` | 1024 × 768 home: 64 bubble with the label, 24 from the edges. The hero hides its promo column so copy and photo fit |
| LC · 20 Home · Tablet 1024 landscape · panel open | `354:280` | Panel clamped to 640 (`354:661`); the date line has scrolled out of view, the list is bottom-aligned and shows a scroll thumb (`354:713`, `border/strong`) |
| LC · 21 Product · Mobile 360 × 800 · sheet open | `354:1513` | The full-screen sheet (`354:1583`) at 360: header name and status wrap to two lines, 44 × 44 targets kept, bubbles reflow |
| Live chat · new icons | `345:45476` | Components Icon/PaperPlaneRight `345:45479`, Icon/Headset `345:45482`, Icon/WifiSlash `345:45485`, Icon/ArrowClockwise `345:45488` — Phosphor fill paths taken from `@phosphor-icons/react` defs, `icon/default` fill |

**Decisions in the design:**
- **Sender names (owner, 2026-11-29 — replaces "one name for every reply").** The header always shows the team name. A staff reply is signed with the first name and the team: "রিনা · স্মার্ট জুনিয়র টিম" / "Rina · Smart Junior team". An AI reply is signed with the team name only, and the AI is never given a human first name. Admin switch: B · 56 "Show staff first names" (on by default).
- **Name and phone are never mandatory (owner, 2026-11-29).** LC · 08 and LC · 12 mark both fields optional and Skip is a full button.
- **The AI answers live chat (owner, 2026-11-29),** with no AI label for the visitor.
- **Product cards in chat have only View (owner, 2026-11-29).** No Add to cart.
- **Office hours: 9:00 am – 12:00 am (midnight), every day, Dhaka time (owner, 2026-11-29).** Offline copy says "back at 9 am", never "tomorrow" (after midnight it is the same day).
- **No attachment button in stage 1.** It is hidden, not disabled: a greyed paperclip with no explanation reads as broken.
- **Bubble colour is a theme token** (`action/primary` by default); the admin offers only tokens, never a hex (rule 26).
- **Breakpoints (2026-11-29; storefront breakpoints `sm 480 · md 768 · lg 1024 · xl 1280`):**
  - **Below 768 (phones, 360–767):** the open chat is a **full-screen modal sheet** with a focus trap (LC · 05, LC · 21). The launcher is a 56 icon-only bubble, 16 px above the bottom tab bar or the sticky buy bar, never over them (LC · 03, LC · 04).
  - **768–1023 (tablet portrait):** a **floating 380 px panel**, non-modal, like desktop — at 768 a sheet would stretch a phone layout across a tablet and hide the page for no gain (LC · 17, LC · 18). Launcher: 56 icon-only, 24 px from the bottom and right edges (there is no tab bar at this width).
  - **1024 and up (tablet landscape, laptop, desktop):** the floating 380 px panel; launcher 64 with the "প্রশ্ন আছে? চ্যাট করুন" label, 24 px from the edges (LC · 01, LC · 02, LC · 16, LC · 19, LC · 20).
  - **Panel height:** `max-height: min(760px, 100dvh − 2 × 24px − (launcher + 16px))` — 100dvh − 128 with the 64 launcher, 100dvh − 120 with the 56 one. The panel sits 16 px above the launcher; its header and composer stay fixed and only the message list scrolls, opening at the newest message. Results: 1440 × 900 → 760; 1280 × 800 → 672; 1024 × 768 → 640; 768 × 1024 → 760.
  - The panel is always 380 wide; below 428 px of viewport (380 + 2 × 24) it could not fit, which the sheet rule already covers.
- **Visitor bubbles navy, shop bubbles white,** both with text over 4.5:1 on the Vivid tokens.

**~~No backend~~ (2026-11-28; the API now exists, `docs/api/live-chat.md` — transport is polling, the order lookup is `POST /storefront/live-chat/orders/track`). The list as it was:** widget transport (polling vs Reverb); anonymous visitor sessions and the "same browser" resume; a public inbound message endpoint with an origin allowlist, rate limit and bot protection; typing and presence; the settings the widget reads (greeting, team name, show staff first names, chips, office hours, offline text, ask-who mode); the sender label per message (staff first name + team, or team only for the AI); the order lookup inside chat (`POST /storefront/orders/track` already takes the order number plus the last 4 digits or the full number, throttled `order-track`; the widget would reuse it, but nothing wires it into a chat yet); product cards from the server; the leave-a-message intake. A storefront change that needs these ships only after the API release (CLAUDE.md rule 25, deploy order).

**Audits (re-run 2026-11-29):** no overlap between any two frames in the section or with any other top-level node on the page; no raw solid fill or stroke outside instances in the changed and new frames (the scroll thumbs are bound to `border/strong`); 126 cloned structural containers that clipped nothing were unclipped. Still clipped, deliberately: image crops (gallery, thumbnails, photos, hero image, section patterns) and page-background containers whose content overflows at the narrower widths (Product main, Buy box, Info, Set size, Hero, Hero card, Trust strip). They crop the page behind the chat; no chat container clips.

**Not done:**
- The Desktop `Header` component does not fit 1024: its search field squeezes and wraps. LC · 19 and LC · 20 use the Mobile header variant (as the 834 tablet home does) and hide the hero's promo column. Whether the real storefront header switches at 1024 or 1280 is not decided here.
- "Leave a message" with no phone: the design follows the owner's "the visitor can always skip", so the reply can then only wait in the chat on the same browser. Confirm with the owner.
- Hide the bubble on checkout is still the design's assumption (rule 25b); the owner did not answer it.
- No dark mode.
- No motion spec beyond "reduced motion: no slide, still dots".
- Contrast was not re-measured; it is estimated from the token values above.

## 19. Menus: category panel redesign + "All categories" 3-level cascade (owner, 2026-11-29)

Figma section *Menus — All categories dropdown + Mega menu (2026-11-29)* on the Vivid · বাংলা page
(`359:48934`). Built in the storefront (`components/layout/MegaMenu.tsx`, `MegaPanel.tsx`,
`CategoryCascade.tsx`); the two-pane dropdown in the same section (`361:48942`) is **not** built —
the owner asked for the cascade.

- **Category panel** (`364:49202`): a floating card 8 below the bar (radius xl, e4, 20% scrim with
  a light blur) instead of a full-width sheet. Tinted feature column — the category's art
  (`image_url`, else its glyph), tagline, name and the "All in …" button — then the L2 groups, each
  heading with a tinted glyph disc, "Shop by age" chips into the listing's existing `?age=` filter,
  and a trust/"Browse all categories" footer. Counts in the Figma frame are illustrative: the tree
  API sends none, so code shows none.
- **All categories cascade** (`365:49404`): the ink pill opens L1 → L2 → L3 cards, each 4 to the
  right of its parent with its first row aligned to the row that opened it; every card ends with
  "All in …". Menu aim (`lib/menu-aim.ts`): moving diagonally towards an open card does not switch
  rows on the way. Keyboard: ↓/↑, → opens a level, ← or Esc steps back, Esc on L1 closes. Without
  JavaScript the pill stays a plain link to `/categories`.
- **Motion**: cards rise in (200 ms decelerate), moving along the bar with a panel open only
  cross-fades, rows and groups stagger by 18 ms, flyouts slide out from their parent; the global
  reduced-motion rule makes all of it instant.
- **Hover never underlines** anywhere in the menus (owner): links turn brand and an arrow slides in.
  e2e asserts `text-decoration-line: none` on hover.
- **Change and hide** (owner, 2026-11-29): a panel replaced by another stays on top and fades out
  while the new card is solid at once and its content slides in from the direction of travel; a
  closed panel or cascade sinks and fades, and the scrim fades out with it (`EXIT_MS` 220 ms, then
  unmounted; inert meanwhile). A cascade flyout whose parent row changes glides to the new row.
- **"More" (আরও) is a dropdown, not a panel** (owner: "add dropdown menu in one menu item"): it
  opens the same cascade with the overflow categories under its pill. Near the bar's right end it
  opens **leftwards** (`flip`) and ← / → are mirrored to match. Without JavaScript it keeps its
  panel. Any bar item can be made a dropdown by giving it `dropdown` nodes (`lib/category-tree.ts`).

## 20. Deep surfaces: navy + logo purple (owner, 2026-12-19)

The owner asked for a colour combination built on a deep background. The "deep blue" hero and footer bar were in fact the light sky `blue/500` `#00A1D8` with navy text. They now use the brand navy, paired with the logo's deep purple. Owner choices: navy `#032360` as the deep background, on every sky-blue surface plus the header and footer; then (after "both navy colours don't look good") **purple + navy** for the bands that sit next to each other.

**Tokens.**
- `bg/teal` (Smart Junior) → `sj-slate/800` `#032360`, and `text/on-teal` → white (15:1). Every `bg-teal` surface follows: the hero card, the footer body, the active FAQ topic chip and the store bubble on the contact hero.
- New: `color/bg/deep` → new primitive `sj-purple/900` `#3B1170`, and `color/text/on-deep` → white (about 14:1), used for the header announcement strip and the footer bottom bar.
  - It first pointed at the logo purple `#581C9C`. White on it measures 10:1, but the saturated purple made thin white Bangla text flicker, and the owner flagged it as a contrast issue. The 900 step is a darker shade of the same hue. Other modes use `grape/700` / `#5B21B6`. Both are in the contrast gate (160 pairs pass).
- Storefront Figma (`SJ · Color`): `bg/brand-strong` Vivid → `slate/800`, new `text/on-brand-strong` (white) for content that sits directly on it, new `bg/brand-deep` → new `purple/900` `#3B1170`, and new `bg/hill-back` → `purple/600` (in code the back hill uses `bg/grape`, the same `sj-purple/600`).
- The JSON in `packages/tokens/src/figma-variables.json` mirrors the library edits line for line. It was not a full re-export.

**Colour rules on navy.** Text and icons that sit directly on the band are white. Anything inside a white chip, button or tile keeps navy. Purple disappears on navy (1.5:1), so:
- the hero accent word is now `deco/sun`, not grape;
- the hero's grape blob is now sky at 20%;
- the footer's purple balloon and sparkle are now `deco/blob-lavender`;

The logo's purple "Smart" also fails on navy, so the footer logo sits on a white plate (Figma `Type=Full, Theme=Dark`; in code, `bg-surface` around the `Wordmark`).

**Header.** The order is now: purple announcement strip (its language switch track is grape, `brand/grow` #581C9C in Figma `10:149`, `bg-deco-grape` in code), the white main row, then the category menu bar. The category bar was navy for a day and went back to **white** (owner, 2026-12-19: "the header menu background colour should be white"). Its navy "All categories" pill, navy labels and pastel-ink icons are as before.

**Footer.**
- **Wave:** a ribbon in the logo colours, stacked behind the navy wave: sun, pink, sky, then navy, each layer one step lower (4 on desktop, 3 on mobile).
- **Body:** navy. Links rest at white 80% and go full white on hover.
- **Hills, two colours:** the back hill is bright purple (`purple/600`, `fill-grape`). The front hill is the deep purple of the bottom bar (`fill-deep`), so the footer runs from the navy sky through the hills into the bar. They replace the mint hill and the green grass.
- **Bottom bar:** purple.

**Figma.** Header (`10:289`), Footer Concept E (`200:2724`, `201:2753`) and every Vivid hero card, including the V2–V4 alternatives. The screens inherit through instances.

### 20.1 Trust card: T2 "Soft tiles", an alternative (owner request, 2026-12-19)

The owner asked for a more premium version of the trust section (the five promises under the hero). It is a design alternative for the owner to choose. The live section (`34:5699`) and the code are unchanged.

A first, dark navy version was rejected (owner: "don't use the dark background"). This version follows the owner's reference: a light card with pastel icon tiles and a tinted hover.

**Where:** page `34:5658`, below the hero alternatives: `Trust — T2 Soft tiles · Desktop 1440` (`385:49918`, x 9780, y 8700) and `· Mobile 390` (`385:49959`, x 11380). Both use Vivid modes. The overlap audit is clean.

**Design:**
- **Card:** `bg/surface`, a `border/default` hairline, radius 28 (24 on mobile), `SJ/Elevation/e1`.
- **Cells:** five cells separated by dashed `border/default` dividers.
- **Icon tiles:** each tile is 52 px, radius 16, in its promise's pastel: `pastel/{tone}-strong`, with the icon in `pastel/{tone}-ink`. The tones are delivery sky, cash on delivery blush, safe mint, returns butter and gift lilac, as in the reference.
- **Text:** the title in Anek Bangla Bold 15, `text/primary`. The subtitle in Regular 12, `text/secondary`.
- **Desktop layout:** cells hug single-line text and spread with space-between. The live copy is long, so 15/12 is the largest size that fits five promises in 1200 without wrapping.
- **Hover (desktop):** the whole cell fills with `pastel/{tone}` at radius 20, and the dividers on either side hide. The frame shows cash on delivery in its hover state.
- **Mobile:** a stacked list with dashed rules (title 16, subtitle 13) and no hover.

Numerals stay Western (rule 36). The reference's ১০০% and ৭ are not copied.

### 20.2 Category menu: each pill hovers in its own icon's colour (owner, 2026-12-19)

The owner asked for a different hover colour on the header menu. The pills used to share one hover (`bg/subtle`), and an open pill turned `brand-subtle` with brand-coloured text. Now each pill's hover and open tint is the pastel of its own icon, which matches the trust card's hover (§20.1).

| Icon colour | Hover / open tint |
|---|---|
| link blue | `bg-tile-sky` |
| discount red | `bg-tile-pink` |
| grape | `bg-tile-lavender` |
| success green | `bg-tile-mint` |
| brand pink | `bg-brand-subtle` |
| ink pink | `bg-tile-peach` |

The label stays navy (`text/primary`), so text contrast is unchanged. The icon keeps its colour in every state. An open pill's caret rotates and takes the icon's colour.

Code: `pillHover` and `pillOpen` beside `pillInk` in `components/layout/MegaMenu.tsx`. Figma: the Header component (`10:289`) has no hover state, so this lives in code and in this note.

### 20.3 Promo banners: P2 "Sticker pop", an alternative (owner request, 2026-12-19)

The owner asked for a more creative, attractive version of the promo banners. It is a design alternative for the owner to choose. The live section (`34:5763` desktop, `34:5966` mobile gift banner) and the code are unchanged.

**Where:** page `34:5658`: `Promo banners — P2 Sticker pop · Desktop 1440` (`389:49918`, x 9780, y 9300) and `· Mobile 390` (`389:50123`, x 11380). Both use Vivid modes. The overlap audit is clean.

**Placed in the home screens (owner, 2026-12-19).** P2 now sits in `Home — Vivid · বাংলা` in place of the previous promo section, at the same position after Bestsellers: Desktop (`390:50564`) and Mobile (`390:50614`).
- The previous sections are hidden, not deleted (`34:5763` and `34:5966`, renamed "(previous, hidden)"). To revert, show them and delete the P2 copies.
- The home frames grew by 62 px (desktop) and 170 px (mobile). The overlap audit is still clean.
- The code is not built yet: the live storefront still renders the previous design.

**Design:**
- **Cards:** saturated, never dark (the owner rejected dark for the trust card). Gift shop is `action/primary` pink with white text; Montessori corner is `action/secondary` sunshine with navy text. Radius 32, `SJ/Elevation/e2`.
- **Photo:** inside a white disc (`bg/surface`, `SJ/Elevation/e3`) that breaks out over the card's top edge by 40 px. The card does not clip.
- **Price sticker:** a 14-point starburst rotated −12° with a white outline. Gift shows "৳990 থেকে" on `brand/sun`; Montessori shows "1–5 বছর" on `action/primary`. Western numerals (rule 36).
- **Confetti:** `Pattern / Confetti` inside a clipped pattern layer. Its pieces keep their own low opacity.
- **Section background (owner, 2026-12-19):** the same pattern also fills the whole section around the cards. `Section pattern` is a clipped layer behind the cards, with 480 px confetti tiles on `bg/canvas` at the pieces' own 10–28% opacity.
- **Copy:** a white eyebrow chip, an ExtraBold 28 headline, the body text, and a white CTA (pink on the yellow card) with a trailing arrow.
- **Mobile:** the gift card alone, as live. The disc sits at the bottom right and the sticker overlaps its left edge.

**Build notes:**
- The disc and sticker frames must not clip (rule 17). Clipping cut the disc's shadow into a visible square.
- The sticker figures come from the banner data. In code they would be a new optional block field; the price stays a server-supplied value (rule 1).

### 20.4 Hero mini promo cards: confetti and solid buttons (owner, 2026-12-19)

The two small cards beside the hero (Flash sale, STEM week) now carry the brand confetti and a coloured button.

- **Confetti:** `Pattern / Confetti` in a clipped `Pattern layer` behind the copy. Figma: `34:5687`, `34:5693` (desktop), `34:6026`, `34:6031` (tablet) and `34:5900`, `34:5904` (mobile). On the pale pastel the pieces' 10–28% opacity barely showed, so these copies run at twice that (capped at 50%). In code, `HeroPromoCard` stacks two `ConfettiPattern` layers for the same effect.
- **Button (desktop only):** the white outline button becomes solid in the card's own deep ink, with a white label and arrow and no border. Hover goes to navy. Tones: pink → `fg-ink-pink`, green → `fg-ink-mint`, blue → `fg-ink-sky`, yellow → `fg-ink-butter`, purple → `grape`, orange → `fg-ink-coral`. White on each is 5.6–7.4:1. Code: `PROMO_TONE.button` in `HeroBlock.tsx`.

### 20.5 Help CTA: C2 "Expert chat", an alternative (owner request, 2026-12-19)

The owner asked for another version of the call to action ("Ask a play expert"). It is a design alternative for the owner to choose. The live section (`34:5872` desktop, `34:6004` mobile) and the code are unchanged.

**Where:** page `34:5658`: `Help CTA — C2 Expert chat · Desktop 1440` (`394:51509`, x 9780, y 9900) and `· Mobile 390` (`394:51810`, x 11380). Both use Vivid modes. The overlap audit is clean.

**Placed in the home screens (owner, 2026-12-19).** C2 replaces the Help CTA in `Home — Vivid · বাংলা`, at the same position after the journal: Desktop (`395:51859`) and Mobile (`395:51905`).
- The previous sections are hidden, not deleted (`34:5872` and `34:6004`, renamed "(previous, hidden)").
- The frames grew by 137 px (desktop) and 390 px (mobile). The overlap audit is still clean.
- The code is not built yet.

**Idea:** show the service instead of describing it. Next to the pitch sits a small chat in which a parent asks and the expert answers with three toys.

**Design:**
- **Card:** `pastel/sky` with the confetti pattern (clipped pattern layer), radius 32 (28 on mobile), `SJ/Elevation/e1`. Light, never dark.
- **Copy:**
  - a white status chip, "খেলনা-বিশেষজ্ঞ অনলাইন", with a `brand/learn` dot;
  - the live headline (ExtraBold 34, 24 on mobile) and body text;
  - a solid `action/primary` WhatsApp button and a white outlined call button. On mobile they are full-width halves with the short labels.
- **Chat panel:**
  - a white panel, `SJ/Elevation/e3`, tilted −3° (−2° on mobile);
  - a header with a butter avatar showing the logo rocket, "Smart Junior খেলনা-বিশেষজ্ঞ" and "অনলাইন" in `text/success`;
  - the parent's bubble in `pastel/sky-strong`, "আমার মেয়ের বয়স 3, বাজেট ৳1,500";
  - the expert's bubble in `bg/subtle`, "এই তিনটি খেলনা দেখুন:";
  - three product thumbnails multiplied onto blush, mint and lilac tiles;
  - a typing indicator.
- **Mobile:** the chat sits on top, then the copy and the buttons.

**Content notes:**
- The chat text is illustrative sample content, with Western numerals (rule 36). It should stay static design copy, never a real conversation or a real customer's details.
- "Online" should only show when someone is actually available. In code it would follow the store hours setting (`[সময়সূচি]`) and be hidden outside them, so the badge never claims something false.

### 20.6 Hero V5 "Spotlight", an alternative (owner request, 2026-12-19)

A hero alternative with an image-only slider on the left, two highlighted offer cards on the right, and moving decorations across the whole section. The live hero (`34:5661`) and the code are unchanged.

**Where:** page `34:5658`: `Hero — V5 Spotlight · Desktop 1440` (`399:51952`, x 9780, y 10600, 1440×540). Vivid modes. The overlap audit is clean. Desktop only so far.

**Left: image-only slider (owner: "left part should image slider only").** 780×460, radius 28, `SJ/Elevation/e2`. No headline, copy or buttons on the image: each slide is one photo, and the photo is the link. Its controls:
- round white prev/next buttons (48 px, 92% white) at the middle of each side;
- a frosted pill at the bottom centre with four dots and a "1 / 4" counter. The active dot is a 28 px `action/primary` bar that fills over the 5 s autoplay interval.

Because the slide carries no text, its message must live in the image's `alt` text and in an `<h1>` elsewhere on the page (visually hidden is acceptable). An image that has text baked into it is not acceptable: it cannot be translated or read by screen readers.

**Right: two premium cards.**
- **Flash sale:**
  - a white card with a 2 px `action/primary` outline;
  - a solid pink "ফ্ল্যাশ সেল" pill with a lightning icon;
  - a 52 px "40%" in `action/primary` with "পর্যন্ত ছাড়";
  - a countdown in three navy boxes (ঘ / মি / সে);
  - the teddy in a 150 px `pastel/blush-strong` disc.
- **STEM week:**
  - an `action/secondary` (sunshine) card;
  - a white "STEM সপ্তাহ" pill;
  - "সায়েন্স কিট" with a 40 px "৳890 থেকে";
  - a navy "কিট দেখুন" button;
  - the microscope in a white disc with a pink "নতুন" burst sticker.

The countdown must come from the promotion's real end time on the server, never a fake timer that resets. If a promotion has no end time, the countdown is hidden.

**Moving decorations across the whole hero.** A clipped `Animated decor` layer behind the content holds ten brand shapes: stars, rings, dots, triangles and the logo rocket. Each layer's name records its motion. The motion spec for code:

| Element | Motion | Duration |
|---|---|---|
| Stars | twinkle: scale 0.85↔1.1 and opacity 0.6↔1 | 2.4–3 s |
| Rings, dots | float: translateY ±8 px | 4–6 s |
| Triangles | slow spin, 360° | 9–11 s |
| Rocket | float up 12 px with a 4° tilt | 6 s |
| Offer photos (`Spotlight`) | gentle bob, translateY ±4 px | 5 s |
| "নতুন" sticker | wiggle, ±6° | 3 s, with a 2 s pause |
| Active slider dot | fill left to right | the autoplay interval |

All loops use `ease-in-out` and staggered delays so nothing moves in step. Motion is CSS-only (transform and opacity, no layout properties). Under `prefers-reduced-motion: reduce`, everything stops, including slider autoplay.

### 20.7 Hero V6 "Gradient spotlight", an alternative (owner request, 2026-12-19)

V6 is V5 (§20.6) with a gradient section background and colour-filled offer cards. It uses the same image-only slider, card layout, decorations and motion spec. The live hero and the code are unchanged.

**Where:** `Hero — V6 Gradient spotlight · Desktop 1440` (`400:51970`, x 9780, y 11220), directly below V5. The overlap audit is clean.

- **Section background:** a vertical linear gradient, top to bottom: `pastel/lilac-strong` at 0%, `pastel/sky` at 60%, `bg/canvas` at 100%. Every stop is bound to a token. Ending on `bg/canvas` lets the hero blend into the page below without a visible edge. In code this is `bg-linear-to-b` with the matching token stops, never a hex value.
- **Cards highlighted by colour, not by an outline on white:**
  - **Flash sale:** solid `action/primary` with no border.
  - **Flash sale text:** a white pill with pink text and lightning icon; "40% পর্যন্ত ছাড়" and the subtitle in `text/on-primary`; countdown boxes in white with pink numbers.
  - **STEM week:** stays `action/secondary` (sunshine).
  - **Both photo discs:** a soft halo (`bg/surface` at 35%) around the disc so the toy stands out against the colour.
- **Contrast:** white on `action/primary` is the same pairing as the primary button, which the token contrast gate checks. The small subtitle is kept at full opacity.

**Trust card on the same background (owner, 2026-12-19).** The trust card now sits inside V6's gradient, so the hero and the trust card read as one section.
- V6 (`400:51970`, now 1440×670) is a vertical stack: `Hero row` (slider and the two cards, `401:52025`), then a gap of 24, then the `Trust card` (T2 soft tiles, §20.1, `401:52026`).
- The gradient runs top to bottom across both and ends on `bg/canvas` beneath the trust card. The animated decor layer was stretched to cover the full height.
- In code, the gradient belongs on one wrapper around the hero block and the trust block, not on either block alone.
- The overlap audit is clean.

### 20.8 Hero V7 "Playroom scrapbook", an alternative (owner request, 2026-12-19)

V7 has the same layout as V6: image-only slider, two offer cards, and the trust card, all on one gradient. The difference is a playful scrapbook treatment. The live hero and the code are unchanged.

**Where:** `Hero — V7 Playroom scrapbook · Desktop 1440` (`402:51993`, x 9780, y 11970, 1440×670), directly below V6. The overlap audit is clean.

- **Background:**
  - a top-to-bottom gradient: `pastel/butter` at 0%, `pastel/blush` at 55%, `bg/canvas` at 100%;
  - three large blurred blobs (`pastel/sky-strong`, `pastel/lilac-strong` and `pastel/mint-strong` at 75%, with a 90 px layer blur) that drift slowly (12–16 s), behind V5's twinkling and floating shapes.
- **Slider as a pinned photo:**
  - a 10 px white frame;
  - no tape on the corners (owner removed the washi-tape strips, 2026-12-19);
  - no stamp badge (owner removed "বাচ্চাদের পছন্দ", 2026-12-19). The slider is a clean framed photo.
- **Offer cards with small patterns** (owner, 2026-12-19; these replaced a ticket perforation and a blueprint grid that did not work). Each pattern is a clipped layer behind the card's content:
  - Flash sale: staggered 4 px white polka dots on a 16 px grid, layer opacity 18%.
  - STEM week: tiny 8 px navy plus marks on a staggered 22 px grid, layer opacity 14%.
  - The opacity is set on the layer, not on each paint, because Figma dropped a bound paint's opacity.
- **Fix in V6 and V7:** `createAutoLayout` frames were clipping their content. The hero row, cards and trust frames are now unclipped (rule 17), so shadows and overhanging elements are not cut off. Only the image slider, the pattern layers and the decor layer clip.

**Placed in the home screen (owner, 2026-12-19).** V7 replaces the hero and the trust strip in `Home — Vivid · বাংলা — Desktop 1440` (`34:5659`), directly under the header, as `405:52016`.
- The previous `Hero` (`34:5661`) and `Trust strip` (`34:5699`) are hidden, not deleted, and renamed "(previous, hidden)".
- The frame grew by 64 px. The overlap audit is clean.
- Desktop only: the tablet and mobile home screens still show the previous hero until V7 has mobile layouts.
- The code is not built yet.

### 20.9 Footer: candy-tile icons, the "f" mark and the light logo (owner, 2026-12-19)

Owner: "improve the footer social link and contact info icon", then "update the facebook icon without circle shape" and "use the light logo for the dark background in footer". Done in the footer component set `201:2882` (both sizes), so every placed footer picks it up.

- **Candy tiles.** Social buttons are 44 × 44, radius 14 (`rounded-md-minus`). Contact icons are 40 × 40, radius 12 in Figma and `rounded-sm` (10) in code. Each sits on a `pastel/*-strong` tile with its glyph in the matching `pastel/*-ink` and a solid 3 px "sticker" edge below it in the same ink: a drop shadow with no blur, colour bound to the ink variable. Glyph against tile contrast is 5.2–6.5 : 1.
  - Social: Facebook sky, Instagram blush, YouTube coral, WhatsApp mint. In code TikTok is lavender/grape (code shows TikTok where Figma shows WhatsApp).
  - Contact: hotline coral, WhatsApp mint, email sky, address butter, and Messenger lavender in code.
- **Motion (code, `footer/footer.css` `.sj-foot-tile`).** A social link lifts 2 px on hover or focus while its edge grows to 5 px, and presses flat on click. The edge is `currentColor`, so it always follows the ink. Under reduced motion there is no movement.
- **Facebook "f".** This is a new component, `Icon/FacebookF` (`407:34937`), with no ring. It is built from Phosphor FacebookLogo's own stroke geometry (the arm `M168,88H152a24,24,0,0,0-24,24V224` and the bar `M96,144h64`), outlined at stroke 26 with round caps, centred and scaled 1.2. In code it is `facebookF`, a derived entry in `scripts/extract-icons.mjs` (storefront).
- **Light logo.** A new Logo variant, `Type=Full, Theme=On dark` (`407:212`), made from Foundations › Logo And Branding color (`298:58593`): cream "Smart" over the full-colour "Junior". The footer shows it bare, 56 px tall, with no white plate. In code it is `Wordmark tone="onDark"`, using `public/images/brand/smart-junior-logo-light.svg`, which was exported from that node.

### 20.10 Home, tablet 834 and mobile 390: aligned with the desktop sections (owner, 2026-12-19)

Owner: "update the home page responsive pages like desktop version all section", then "update hero section also", then "check also the spacing tablet and mobile version for home page". Both screens now carry the desktop's sections, in the desktop's order. Replaced frames are hidden and renamed "(previous, hidden)", not deleted.

| Section | Tablet `34:6013` | Mobile `34:5882` |
|---|---|---|
| Hero V7 + trust | `409:53675`: the slider runs full width (400 tall) with the two promo cards side by side under it; the trust card wraps its 5 items onto two centred rows | `410:51756`: slider 260 tall, the promo cards stacked, the trust items a sideways scroller of white tiles |
| Promo P2 | `409:52983`: both cards stacked full width, disc and sticker re-anchored right, copy 380 wide | already placed (`390:50614`) |
| New arrivals | `409:52466`: 3 cards | `410:52774`: Mobile header and cards, a card scroller |
| Gifts & combos | `409:52660`: 3 cards in the band | already there |
| Video reel | `409:52851`: a scroller of 282 wide reels, the third peeking | already there |
| Play & learn journal | `409:52954`: a scroller of 384 wide posts | `410:53151`: a scroller, posts scaled 0.78 |
| Help CTA C2 | `409:53033`: the mobile C2 widened | already placed |

- **Why the scrollers.** Anek Bangla cannot be loaded by the plugin, so Figma will not re-wrap Bangla text at a new width. The reels and posts keep their desktop widths and scroll sideways, which is how the storefront rails behave anyway. The tablet hero cards scale their product disc down instead of narrowing the copy.
- **Spacing rhythm.**
  - A plain section has top padding only: 48 px on tablet, 36 px on mobile. Header-to-content gaps are 24 px on tablet and 20 px on mobile.
  - A section directly above a full-bleed colour band (Flash deals) also has that padding at the bottom.
  - Bands (Flash, the Gifts band, the Video band) carry their own inside padding.
  - The Help CTA is padded top and bottom (48 / 36) before the footer.
  - Tablet P2's top padding is 88: 48 plus the disc's 40 px overhang.
- **Layout.** The tablet screen is 9,214 tall and the mobile screen 8,177. There is no overlap with the category screens below, which start at y 9,487.
- **Mobile trust card: vertical (owner: "it should be show with vertical layout each item").** One white card (`bg/surface`, a 1 px `border/subtle` edge, radius 20, `SJ/Elevation/e1`), 358 wide and full width under the promo cards. Its five items stack as full-width rows, 68 px each, split by 1 px `border/subtle` dividers. There is no scroller and no hover fill.
- **Mobile rail pagination (owner: "flash sell, latest product and the gift product slider in mobile add pagination to bottom").** There's a new component, `Pagination / Dots` (`413:54881`, Components page): the active dot is a 24 × 8 pill in `action/primary`, and the inactive dots are 8 × 8 in `text/primary` at 22% layer opacity, 6 px apart. There is one dot per card (4); hide the extra dots. It sits centred on the 358 content column, 20 px under the card scroller, in Flash deals (`413:54888`), New arrivals (`413:54896`) and Gifts & combos (`413:54904`). In code, the active pill should slide and widen with `--tm-duration-fast`.
- **Header font fix.** Switching the New arrivals and journal Section Headers to `Size=Mobile` had reset their text to the variant's Latin fonts, which left the Bangla heading blank. They now use Hind Siliguri Bold for the heading and Anek Bangla for the labels, matching the other mobile headers. New arrivals hides its subheading, like Gifts.

### 20.11 Built in the storefront (2026-12-19)

The placed home designs are now code (storefront repo, `phase-10/deep-surfaces`). Where the Figma and the code differ, the reason is below.

- **Hero V7** (`components/content/blocks/HeroBlock.tsx`, `hero.css`). It is full-bleed and starts flush under the menu bar: the home `<main>` drops its top padding when the page opens on a hero (`PageShell top="none"`).
  - The gradient runs butter → blush at 55% → canvas, behind blurred blobs and twinkling, floating and turning shapes. They animate transform and opacity only, and rest under reduced motion.
  - The slides are image-only. The photo is the slide's link, and its alt text is the headline unless the editor gave one. The first headline is the page's H1, visually hidden; under a page title it is a hidden h2.
  - Slider controls (`SwiperCarousel controls="overlay"`): prev and next sit over the photo's sides. A frosted pill at its foot holds the dots, the "1 / 4" counter and pause/play.
  - Offer cards: pink is the brand pink with white dots, yellow is the sunshine with navy plus marks, and any other tone keeps its pastel tile.
  - Offer card text and button (owner: "match the design", 2026-12-19). The Flash sale chip's label is `action/primary` (`text-brand`), as in Figma `405:52393`, not `text/brand`. Figma's Flash sale card has no button, so an editor's button there takes the one hero button Figma draws (STEM week): navy `text/primary` fill with a white label, hovering to `bg-brand-shelf`.
  - Countdown (owner: "keep both flash sale timing and button", 2026-12-19). A card's `countdown` switch (admin: "Show the flash sale countdown") adds Figma's countdown `405:52400` between the title and the button: three white tiles with pink digits over ঘ / মি / সে, white colons. It counts to the end of the running flash sale that ends soonest (`GET /storefront/flash-sales`). With no sale running it is not drawn; the end time is never the editor's. Without JavaScript the card shows the end time in a white pill (`CountdownTimer size="card"`). The button stays whenever it has a label.
  - The proof row and the age chooser are not drawn: a rating is never invented.
- **Trust card T2** (`UspBandBlock.tsx`). It follows the hero 24 px below its row, on the gradient's fade (`HomeBlocks`).
  - From 1024: dashed dividers, and a pastel fill on hover.
  - 768–1024: centred wrapping rows.
  - Below 768: one vertical card with ruled rows.
- **Promo banners P2** (`PromoBannersBlock.tsx`). The new optional `sticker` field (≤ 24 characters, bilingual) runs end to end: the `PromoBannersSchema`, the admin form, the storefront parser, and `docs/api/cms-blocks.md`.
  - Without a photo, the sticker takes the card's top corner.
  - The saturated looks follow the banner's `tone`: pink and yellow pick their look, and any other tone takes the look of its place (first pink, second yellow), as the hero cards do (owner: "match exact with the figma", 2026-12-19).
  - Figma values (`390:50574`): padding 40, a 244 copy column, the chip 13 Bold navy with a pink / green sparkle, the title 28 ExtraBold (`t-h2 font-extrabold`, 27 at desktop: the nearest type token), the line 14 (white at 90% on pink, secondary on yellow), the 48 CTA with radius 14 (white with navy text on pink, pink with white on yellow), the 264 disc with a 16 ring from 1440 (200 below, so the copy keeps its room), the 92 sticker with a 6 white outline centred on the disc's left edge, 32 below it.
  - Photos: the seed photos are Figma's own fills (464 px, resized to 480) so the 232 photo gets a 480 rendition at 2×. The old 258 px seeds only had a 160 rendition and looked blurry. A banner photo should be at least 528 px wide.
- **Help CTA C2** (`ChatBandBlock.tsx`, yellow tone). The chat is static illustrative copy (`home.expertChat`) and hidden from assistive technology.
  - The chip reads "Ask a play expert" rather than "online": the store keeps no opening hours to check availability against.
  - The thumbnails are pastel icon tiles, not product photos.
- **Phone rail dots** (`SwiperCarousel scrollDots`): Flash deals and product rails (New arrivals, Gifts). There is one dot per screenful of the native scroll row, the active one a 24 × 8 brand pill that follows the scroll. A dot scrolls the row to its screenful.

### 20.12 Sticky cart position and the footer's bottom bar (owner request, 2026-12-23)

**Sticky cart (desktop, from 1024).** The owner picks its place at Settings › Store › Site & branding (`cart_button_position`, `docs/api/store-settings.md`). Phones keep the cart in the tab bar. Built in code only; the Figma file does not have these placements yet.

| Position | Look | What makes room |
|---|---|---|
| `right_center` (default) | An 80 px tab joined to the right edge, centred: the cart disc over the total | Hidden while the live chat panel is open |
| `top_right` | The pill, 16 below the header, then 16 below the sticky category bar | The "added to cart" toast moves to the bottom right, above the chat launcher |
| `bottom_right` | The pill, 24 from both edges (the only place before this) | The chat launcher stands above it |

**Footer bottom bar.** It has no menu links now, only the copyright and, on phones, the language switch. "Our story" is already in the link columns. "Cookie settings" closes the last link column, because it is how a shopper changes or withdraws consent.

**Trade licence and BIN.** The line shows only the numbers saved in Settings › Store › Business, and disappears when neither is saved. It never says "to be confirmed".

### 20.13 Product gallery: thumbnail position and zoom (owner request, 2027-01-01)

**Desktop, from 1024.** The owner picks where the product page's thumbnails sit at Settings › Store › Site & branding (`gallery_thumbnail_position`, `docs/api/store-settings.md`). Phones and tablets always show them as a row under the photo. The `bottom` layout is built in code only; the Figma file does not have it yet.

| Position | Look |
|---|---|
| `left` (default) | The Figma gallery `34:6405`: a column of 88 thumbs beside the 14:15 stage |
| `bottom` | The stage takes the whole gallery column and is square, so it and the row of 88 thumbs under it fit a 900-tall window |

In both, the strip scrolls to keep the current photo's thumb in view.

**Zoom on hover** (`gallery_zoom`, on by default). Off, the 2× magnifier and its "Hover to zoom" hint are gone; the photo counter stays.
