# Live chat API (P10, owner decisions 2026-11-28/29)

The storefront chat bubble (Smart Junior Figma §18, `docs/_design/07-smart-junior-storefront.md`) and its admin side (Figma B · 56 Integrations › Live chat, B · 57 Inbox thread with the VISITOR panel, `docs/_design/06-admin-feature-checklist.md` "Live chat"). Live chat is **our own channel**: there is no provider account to connect, so it is not "unverified" like the Meta channels. Its conversations are ordinary `inbox_conversations` rows with `channel = live_chat` and thread id `lc:{public_id}`, ingested through the same `IngestInboundMessage` as WhatsApp and Messenger. They are answered by the same staff composer and the same AI auto-reply.

**Transport is polling.** There is no visitor websocket: a public Reverb channel would need its own origin check and auth, unlike the private `inbox` channel. The widget polls `GET /messages` and sends heartbeats. The admin still gets Reverb pushes (`InboxConversationChanged`, the conversation id only) when a visitor writes, types, changes page or leaves. Without Reverb, the admin polls a live-chat thread every 15 s.

## Visitor endpoints — `/api/v1/storefront/live-chat/*`

**Only the Next.js server calls these** (rule 28), with its storefront token (`storefront:read`). It forwards three headers:

- the visitor's chat token as `X-Chat-Session`;
- the browser `Origin` as `X-Visitor-Origin`;
- the shopper IP as `X-Forwarded-For`.

The visitor token is opaque, issued once by `POST /session`, and kept by the storefront in an httpOnly cookie. The server stores only its SHA-256 (`live_chat_sessions.token_hash`). A session's `expires_at` slides 30 days after the last activity. "Same browser" resume means the same cookie.

Every route except `GET /config` goes through `EnsureLiveChatAvailable`:

- live chat switched off → **409** `conflict`;
- `X-Visitor-Origin` not one of the Allowed websites → **403** `forbidden`. An empty list is not checked.

An unknown or expired token is **404** `not-found`. Errors are RFC 9457 (rule 18).

| Endpoint | Purpose |
|---|---|
| `GET /config?locale=bn\|en` | The widget's public settings in one language: `enabled`, `locale`, `team_name`, `greeting`, `quick_questions[]` (keys, `talk_to_person` always last), `ask_identity` (`off`\|`optional`), `online`, `back_at` (ISO, while offline), `offline_message` (`{back_at}` already filled; null while online), `hide_on_checkout`. No guard: the storefront needs it to decide whether to render the bubble. |
| `POST /session` | `{locale, path?, referrer?, utm_source?}`. **201** with `token` the first time (shown once); **200** with `token: null` when `X-Chat-Session` resumes a live session (it counts a returning visit after a 30-minute gap). Body: `id`, `token`, `expires_at`, `locale`, `returning`, `conversation_started`, `identity` (`{name, phone_masked}` or null), `online`, `shop_typing`. |
| `PUT /identity` | `{name?, phone?}`: optional, never mandatory (owner decision 2026-11-29). The phone is validated 013–019 and stored E.164 (rule 30). A number matching a customer links `customer_id`, which is **never verified**. **409** when the shop does not ask (`ask_identity = off`). |
| `POST /messages` | `{client_message_id (uuid), body}`. The first message creates the conversation. **201** the first time; a retry with the same `client_message_id` returns **200** with the same line and stores nothing twice. |
| `GET /messages?after={id}` | New lines since `after` (any other query parameter → 400). Each line: `id`, `from` (`visitor`\|`shop`), `sender_name`, `body`, `card`, `at`. Plus `next_after`, `shop_typing` and `online`. Lines carry no internal notes, system lines or AI labels. `sender_name` is "{first name} · {team}" for staff when *Show staff first names* is on, and the team name alone for the AI or when it is off. A product card has only a **View** link — no Add to cart. Shop lines returned are marked delivered. The cursor never passes a shop reply still being sent. |
| `POST /presence` | Heartbeat `{path, locale?, referrer?, utm_source?}` → 204. Stores the **path only** (a query string is never stored), a source label (never the referrer URL), up to 10 pages this visit, and the device class (mobile/tablet/desktop; no user agent, no IP). |
| `POST /typing` | `{typing: bool}` → 204. Staff see "visitor is typing" for a few seconds. |
| `POST /leave` | The tab closed or the visitor left the store → 204. Staff see "Visitor left · {time}". |
| `POST /leave-message` | Offline "Leave a message": `{client_message_id, body, name?, phone?}`. Name and phone are optional (our reading of "can always skip"). Creates or extends the conversation; **201**, or 200 on a retry. |
| `POST /orders/track` | Order status inside the chat: order number **plus** phone digits **plus** the tracking code with the last 4 digits (rule 22, audit S-2 — same body as `POST /storefront/orders/track`), the tracking page's own check and limits. Any mismatch is the same 404, so it never says which half was wrong. |

### Rate limits (`ApiServiceProvider`, 429 with `Retry-After`)

Keyed per visitor session (`X-Chat-Session`) and per shopper IP. The IP limits are generous because of carrier-grade NAT.

| Limiter | Per session | Per IP |
|---|---|---|
| `live-chat-start` | — | 60 / hour (caps token minting) |
| `live-chat-send` | 10 / minute | 60 / minute |
| `live-chat-poll` (messages, presence, typing, leave) | 90 / minute | 900 / minute |
| `live-chat-identify` | 10 / hour | 60 / hour |
| `live-chat-leave-message` | 5 / hour | 20 / hour |
| `live-chat-track` | 5 / 10 minutes, plus `order-track` | — |

The visitor's phone is never logged (rule 20; asserted in `tests/Feature/Inbox/LiveChatTest.php`).

## Admin endpoints

- **Settings** (Integrations › Live chat, Figma B · 56). `GET /api/v1/admin/settings/live-chat` (settings.view) and `PUT` (settings.manage_integrations, audited, scope `inbox_live_chat`, one row naming what changed). The PUT sends the whole screen; every field is required.
  - `enabled`: show the bubble.
  - `greeting{bn,en}`: ≤ 300 characters each.
  - `team_name{bn,en}`: ≤ 60 characters each.
  - `show_staff_names`.
  - `quick_questions{order_status, delivery_charge, stock, talk_to_person}`: `talk_to_person` is always true, and `false` is refused.
  - `ask_identity`: `off` or `optional`. There is no "required" (owner decision 2026-11-28).
  - `office_hours`: `{open, close}` in `H:i`, every day, Asia/Dhaka. `"00:00"` means midnight, and a close before the open runs past midnight. **Null means always staffed.** The default is 09:00 – 00:00 (owner, 2026-11-29).
  - `offline_message{bn,en}`: may contain `{back_at}`, which the server fills in.
  - `allowed_domains[]`: hosts only (no scheme, no path), at most 10, lower-cased.
  - `hide_on_checkout` (rule 25b).
  - `ai_enabled`: the Auto-reply screen's live-chat switch. It is on by default (owner, 2026-11-29).
  - Read-only extras: `ai_active` (the master Auto-reply switch is on too), `online_now`, `stats{open, waiting, visitors_online}` (counted from the inbox tables, never estimated), and `can.update`.
- **Inbox.** `InboxConversation.visitor` is null except on live chat. On a live-chat thread it holds:
  - presence: `online` (seen in the last minute and not gone), `typing`, `last_seen_at` and `left_at`;
  - the visit: `returning`, `visits`, `device`, `locale`, `current_page`, `source`, `started_on{path, source}`, `pages[]` and `left_message_at`;
  - what the visitor said: `name`, `phone_masked`, `phone` (only with customers.view_pii, rule 20) and `customer{id, verified: false}` (only with customers.view).
- **AI auto-reply.** `channels.live_chat` on `PUT /settings/inbox-auto-reply` is the same switch as `ai_enabled` here. It uses the same pipeline and handover triggers as WhatsApp and Messenger. Live chat has no 24-hour window, and the visitor never sees an AI label.
- **Integrations hub.** The `live_chat` row is `connected_live` when switched on, otherwise `not_connected`. It links to `/integrations/live-chat`.

## Not built

The admin screen (B · 56) draws these, but no setting on the server backs them, so the admin does not show them and the widget always does the drawn default:

- bubble **position** (bottom right);
- bubble **colour** token (`action/primary`);
- the desktop **label** beside the bubble;
- the **link to a customer** switch (always on);
- the **Leave a message** switch (always offered when offline);
- **custom quick questions** ("Add a question", up to 6). Only the four fixed ones exist.
