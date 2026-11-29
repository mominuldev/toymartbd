# SMS short links (2026-11-29)

A Bangla SMS is UCS-2: 70 characters in one segment, 67 each when split. A long storefront URL can cost a whole segment (rule 39). When switched on, every storefront URL in an outbound SMS is sent as `{base}/{code}`.

## 1. Off by default

`tmbd.co` is **not registered**, so shortening stays off and SMS carry full, working URLs until the owner sets `NOTIFICATION_SHORT_LINK_BASE` (`notifications.short_links.base`, no default). `ShortLinkBase` accepts two forms:

| Value | Links look like | Route |
|---|---|---|
| A dedicated domain, e.g. `tmbd.co` | `tmbd.co/{code}` | `/{code}` on that domain only |
| `APP_URL`'s host (and port) plus `/s` | `portal.smartjunior.com.bd/s/{code}` | `/s/{code}` |

Any other value keeps it off: a host we already serve, another path, a port on a short domain, or a malformed value. The sender and `routes/short_links.php` use the same check. The check cannot tell whether DNS works.

**To switch on:** register the domain; point its DNS and TLS at the Laravel host; set the variable; run `config:cache` and `route:cache`; restart the queue workers. Before relying on it, check that `https://{domain}/` opens the shop. Links have no scheme, so plain `http://` must work or redirect too.

**To switch off:** clear the variable and repeat the commands. `/s/{code}` still resolves. Links already sent on the short domain stop working, because its bare route is removed.

## 2. Messages

Shortened on the SMS path only (`SendNotification`, `SendCartRecoveryMessage`): tracking, review, cart-restore, retargeting and custom-template links. WhatsApp and email keep the full URL. The birthday and cancelled-order SMS use the bare store domain, so nothing changes. The admin's segment counter and the retargeting preview follow the current state and create no links.

Units / segments with the catalog's sample values. "Before" is the code before this change. The order SMS used `tmbd.co/{order number}`, which is a **dead link**:

| SMS | Before (bn) | Off (bn) | On (bn) | Before → off → on (en segments) |
|---|---|---|---|---|
| `order.placed` | 114 / 2 | 146 / **3** | 112 / 2 | 1 → 1 → 1 |
| `order.confirmed` | 106 / 2 | 138 / **3** | 104 / 2 | 1 → 1 → 1 |
| `order.shipped` | 118 / 2 | 150 / **3** | 116 / 2 | 1 → **2** → 1 |
| `cart.recovery` | 127 / 2 | 127 / 2 | 81 / 2 | 1 → 1 → 1 |
| `review.request` | 138 / 3 | 138 / 3 | 83 / **2** | 1 → 1 → 1 |

Retargeting cost estimates now measure the sample with a real campaign URL (UTM tags included), not a shortened stand-in. For a typical campaign with a coupon, that raises the sample from 1 to 2 segments in English and from 2 to 3 in Bangla while links are off. It is an estimate: a shorter message can cost less. Stored segment counts are measured when a template is saved. Deploying this, or switching links on or off, does not update existing templates: `sync-templates` only adds missing ones. Until a template is saved again, its stored count (and any retargeting estimate based on it) is out of date. Segments logged for each SMS sent are always the real count.

So until a domain is set, those order SMS cost one more segment in exchange for a link that works.

**Inbox replies never use short links.** The tracking quick reply (`SendQuickReply`) and the saved-reply `{tracking_link}` (`SavedReplyRenderer`) always send the full `/track?number={order number}` storefront URL (`OrderTrackingLink`), because chats are not billed by length. The old `notifications.short_link_base` key is gone. The redirect still answers `{order number}` links sent earlier, once a domain is on.

## 3. Redirect

`GET /s/{code}` on the API, plus `GET /{code}` on a dedicated domain. It is on the API rather than the storefront because the links live in Laravel: one hop, and no storefront release. Always a 302 with `no-store`, `no-referrer` and `noindex`, and no cookies. Limited to 240 a minute per IP in its own bucket, because mobile operators share IPs.

| Request | Goes to |
|---|---|
| A live code (any letter case) | Its storefront URL; the click is counted |
| An order number | `/track?number={number}` |
| An unknown or expired code; the bare short domain | The storefront home |
| Any other path on the short domain | The app's normal routes, or 404 |

**Route safety:** Laravel matches domain routes before all others. The bare route is therefore never registered on a host listed in `ShortLinkBase::servedHosts()`, and it matches only an exact code or order number. Tests check this against the live and compiled route matchers.

## 4. Data, privacy and security

- `short_links`: `code` UNIQUE, encrypted `target`, `purpose`, `notification_log_id` (nullable), `clicks`, `first_clicked_at`, `last_clicked_at`, `expires_at`.
- **Codes:** 10 characters from a 31-character lowercase alphabet, drawn with `random_int` (a CSPRNG): about 49.5 bits. A collision is retried.
- **Rule 22:** a tracking link only pre-fills the order number. The page still asks for the phone digits.
- **Cart-restore links give access to the cart.** The encrypted target protects the token at rest, and the link expires with the token.
- **No open redirect:** the target must be on a storefront host, checked when the link is created and again on each click.
- **Rule 20:** no phone, customer id, IP or user agent is stored. The log line holds only the link id and purpose. The row points to its notification log, where the recipient is masked. The path contains the code, so **turn off or redact web-server access logs for these paths**.
- `clicks` counts requests, including message-app link previews, so it is not a count of people.
- **Lifetime in days** (`short_links.ttl_days`): tracking 120, review 60, all others 30. Cart-restore links use their token's expiry. An expired link stops working at once; `model:prune` deletes it daily at 03:55.

## 5. Storefront

No new route is needed. `/track` pre-fills from `?number=`. SMS, inbox replies, order emails and the invoice QR code all use it (emails and invoices used `?order=`, which `/track` ignores, until 2026-11-29).
