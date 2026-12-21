# Unified inbox API (P10, Figma B · 22 241:43115)

WhatsApp, Messenger, live chat and the storefront Contact page form (`web_form`, inbound only — see *Website contact form* below) in one admin inbox. **Every channel is UNVERIFIED**: no WhatsApp Business account, Meta app or Facebook Page exists (2026-11-15). The Meta drivers are written from Meta's published docs and tested only against hand-authored fixtures (`tests/Feature/Inbox/fixtures`). Every channel defaults to the `log` driver, which sends nothing.

Suggested reply (Figma 539:83211, P10 AI for growth): `POST /inbox/conversations/{conversation}/ai-draft` (inbox.reply; body `{style?: default|shorter|english|bangla}`) returns `{text, language, based_on[], model, seconds, window_open, reply_state}`. It drafts only — nothing is sent or stored as a message. The prompt carries the last 10 text messages (no notes, redacted), the customer's first name when Integrations › AI allows names, and — for staff with customers.view — the linked customer's orders: number, status, courier, latest tracking status and time, district name and COD amount as display text. Never the phone number, address lines or payment details. A draft quoting a figure not in those facts is retried once, then refused (503 `ai-unavailable`). Outside the WhatsApp window the draft is still returned with `window_open: false`.

## AI auto-reply, stage 1 (2026-11-28, docs/_design/09-inbox-ai-auto-reply.md)

The one exception to "AI only suggests": when the owner switches it on, the AI answers WhatsApp and Messenger customers by itself. Off by default.

- **Settings:** `GET /settings/inbox-auto-reply` (settings.view) and `PUT` (settings.manage_integrations). They are stored in `settings` key `inbox.ai_auto_reply`.
  - **Fields:** `enabled`, `channels{whatsapp, messenger}`, `skills{orders, delivery, products, returns}`, `tone`, `language`, `resume_hours`, `confidence`, `order_facts`, `office_hours`, `custom_instructions`.
    - `tone` is `friendly` or `formal`.
    - `language` is `customer`, `bn` or `en`.
    - `resume_hours` is 1–72 and `confidence` is 50–95.
    - `office_hours` is `{open, close}` in Dhaka time, or null.
    - `custom_instructions` is up to 2,000 characters.
  - **Read-only extras:**
    - `provider_connected`.
    - `sources{products, rate_card}`.
    - 7-day `stats`:
      - `conversations`: chats with a customer message;
      - `replied`: chats the AI answered;
      - `handed_over`, with `reasons`;
      - `median_first_reply_seconds{ai, humans}`.
    - There is no CSAT: nothing collects a rating.
- **Test console:** `POST /settings/inbox-auto-reply/test` `{message}` (settings.manage_integrations, throttled 20/min).
  - It is a dry run of the same pipeline, with no conversation, orders or name, and it never stores or sends anything.
  - It returns `{reply|null, handover_reason, confidence, language, model, used[]}`, where `used` is "why this answer" in plain words.
- **Knowledge base** (owner request 2026-11-28): the owner's own articles (FAQs, policies, delivery and payment rules), in Bangla or English.
  - Stored in `inbox_knowledge_entries`: `title`, `keywords`, `body` (≤4,000 characters), `is_active`, `updated_by`. At most 200 articles. Not the legacy `faq_items` (rule 34a).
  - Endpoints (KnowledgeEntryPolicy: read settings.view, write settings.manage_integrations):
    - `GET /settings/inbox-auto-reply/knowledge`;
    - `POST /settings/inbox-auto-reply/knowledge` (201);
    - `PUT /settings/inbox-auto-reply/knowledge/{entry}`;
    - `DELETE /settings/inbox-auto-reply/knowledge/{entry}` (204).
  - Retrieval (`KnowledgeBase`): plain word matching, with no embeddings and no external call.
    - A customer word scores 3 in the title or keywords and 1 in the text.
    - A Bangla word matches with its suffix ("বদলাতে" → বদল).
    - The best 3 matching active articles go to the AI as `knowledge`; their figures count as facts for FigureGuard.
  - The test console lists each one it used ("Knowledge: <title>"), and `sources.knowledge` counts the active articles.
- **Shop facts** (`ShopFacts`):
  - Up to 3 listed products matching the customer's words, each with its lowest regular price ("৳1,250", before any cart offer), in stock or not, and its link.
  - Our published delivery rate card (zone, charge, days, free-delivery threshold).
  - The customer's district, when they named one we know (an English or Bangla prefix match). Its zone is given, or "depends on area" when the district's upazilas price differently.
  - An unknown place is never guessed: the AI asks.
  - A skill that is switched off drops its facts, and the AI hands that topic over.
- **Flow:**
  1. `IngestInboundMessage` raises `CustomerMessageReceived` after commit.
  2. `ScheduleAutoReply` queues `AutoReplyToConversation` 8 s later. A burst gets one answer: an older message's job stops.
  3. The job checks the gate (`AutoReplyGate`): enabled for the channel, the chat's `ai_mode` is `auto`, not handed over or paused, reply state `open` (never HUMAN_AGENT, never a template) and an AI provider connected.
  4. It shows "seen · typing…" to the customer (Messenger `sender_action` `mark_seen` + `typing_on`; WhatsApp `status: read` + `typing_indicator`), then writes the reply (`AutoReplyWriter`, provider route `inbox_reply`, `FigureGuard`).
  5. `QueueAiReply` stores it as `queued` with `meta.author = ai` and sends it after a typing pause of 4–15 s that grows with its length. It is never instant.
  6. When the send's turn comes, the reply is checked again and **withdrawn** (deleted, since it never left) if staff replied or paused the AI, or the customer wrote again.
- **Never labelled:** the customer receives an ordinary message from the shop, with no AI label, no prefix and no signature (owner decision 2026-11-28). The prompt never tells the model to claim to be human. A customer who asks whether this is a bot or a person is handed to a person.
- **Handover** (`HandOverConversation`): triggered when the model is unsure or below `confidence`, the customer asks for a person, is angry, or raises a refund, return or payment, repeats a question, sends a photo or voice note, a figure fails FigureGuard twice, the provider errors, or the 20-per-hour loop guard trips.
  - The thread goes to Needs human with a system line `ai_handed_over` (`meta.reason`).
  - A short holding line goes out in the customer's language. There is none for the loop guard.
  - The AI stays silent until the thread is resolved or handed back.
  - An unconfigured provider or a reached cap is not a handover: nothing is sent, and the thread simply stays in Needs human.
- **Pause:** a staff reply sets `ai_paused_until = now + resume_hours` and adds the system line `ai_paused`. Resolving clears the pause and the handover; a customer reopening the chat gets the AI again.
- **Per chat** (inbox.reply, each returns the detail):
  - `POST /inbox/conversations/{id}/ai` `{mode: auto|off}`;
  - `POST …/ai/take-over`;
  - `POST …/ai/hand-back`. Handing back, or turning the AI on, answers the customer's unanswered last message.
- **Resources:**
  - Each conversation carries `ai: {state: unavailable|off|handed_over|paused|active, mode, paused_until, handover_reason, typing}`.
  - Each message carries `author: customer|staff|ai|system`, `ai: {confidence, holding}`, `reason` and `until`. The admin shows a queued AI reply as "AI is typing…".
- **UNVERIFIED:**
  - Meta's typing-indicator payloads are taken from its docs only; no live account exists.
  - Whether Meta's WhatsApp Business policy, or Messenger, requires a bot disclosure for automated replies has not been checked. Read the current terms before switching this on in production.

## Admin endpoints (`/api/v1/admin`, Sanctum cookie session)

| Method & path | Permission | Notes |
|---|---|---|
| `GET /inbox/conversations` | inbox.view | Cursor (`cursor`). Filters, allowlisted (anything else → 400): `filter[view]` waiting\|unread\|mine\|open\|done (F5; `all` and `needs_human` = waiting kept for v1), `filter[channel]` whatsapp\|messenger\|live_chat\|web_form, `filter[status]` open\|resolved, `filter[search]` name / 4+ phone digits / order-number prefix, `filter[customer_id]` one linked customer's conversations (customer details, B · 55). `meta.counts` = every view's count (`waiting`, `unread`, `mine`, `open`, `done`, `all`, `needs_human`) under every filter except `view`. Waiting is longest wait first; the rest newest activity first. See *Inbox views and Not a customer* below. |
| `GET /inbox/conversations/{id}` | inbox.view | Header + customer panel (and every list row) carries `reply: {state, window_closes_at}` — see *Reply state* below. Header + customer panel: `orders_count`, `delivered_orders_count`, `lifetime_value` (ledger), `risk` = OUR score with `source: "ours"` (rule 24; null without risk.view), `last_order`. `customer` null without customers.view. |
| `GET /inbox/conversations/{id}/messages` | inbox.view | Newest first, 50 a page, `cursor` for older. |
| `POST /inbox/conversations/{id}/read` | inbox.view | Clears `unread_count`. |
| `POST /inbox/conversations/{id}/unread` | inbox.view | F5 "Mark unread": `unread_count` becomes at least 1. |
| `POST` · `DELETE /inbox/conversations/{id}/not-customer` | inbox.reply | F5 "Not a customer" / undo. Idempotent; system line `not_customer` / `customer_again`. |
| `POST /inbox/conversations/{id}/messages` | inbox.reply | `{body}` ≤ 4096. 202, `delivery_status: queued`; sent by a queued job after commit. Allowed in reply state `open` or `human_agent` (Messenger, sent with `tag: HUMAN_AGENT`; the message carries `tag: "HUMAN_AGENT"`). **409 `conflict`** in `template_only` / `closed` — nothing queued. |
| `GET /inbox/conversations/{id}/templates` | inbox.reply | Approved utility WhatsApp templates in the conversation's language (customer's `preferred_language`, Bangla when unknown; `meta.locale`). Each: `key` (library key), `template` (Meta name), `language` (`en`\|`bn`), `locale`, `name` (a staff-made template's name, else null — the admin labels system ones by event), `body` (approved copy with `{{1}}`, `{{2}}`… and the hotline/store URL filled in), `parameters[]` `{position, name, example}`. Empty on Messenger / live chat. Any query parameter → 400. |
| `POST /inbox/conversations/{id}/template` | inbox.reply | `{template, language: en\|bn, parameters: string[]}` — exactly as many values as the template has; each non-empty, ≤ 1024, no newline/tab, no 5+ spaces in a row. Only in reply state `template_only` (WhatsApp, window closed) → else **409**. A template that is not approved / not utility / unknown, or the wrong number of values → **422**. 202 with the message: `kind: template`, `body` = our rendering of the approved copy with the values, `template: {name, language}`, `delivery_status: queued`. No Idempotency-Key (replies take none either). |
| `POST /inbox/conversations/{id}/notes` | inbox.reply | `{body}` ≤ 2000. 201. Never sent, allowed outside the window. |
| `POST /inbox/conversations/{id}/quick-replies` | inbox.reply | `{kind: product_card\|tracking_link, target_id}`. Server composes the text in the customer's language (bn by default). Product card: name + storefront link, **no price** (variant/promotion pricing lives elsewhere). Tracking link: only an order of the linked customer (409 otherwise), the full `/track?number=` storefront link (never a short link), plus `&code=` with the order's tracking code (audit S-2) on WhatsApp, Messenger and Instagram — never on live chat, where the customer match comes from a phone the visitor typed and nothing verified. Same window rule. |
| `POST /inbox/conversations/{id}/assign` | inbox.reply | `{user_id}` (active staff with inbox.reply) or `{user_id: null}`. System line. |
| `POST /inbox/conversations/{id}/resolve` · `/reopen` | inbox.reply | System line. A new customer message reopens automatically. |
| `GET /inbox/assignees` | inbox.reply | Active staff who hold inbox.reply. |
| `GET /inbox/unread-count` | inbox.view | The sidebar Inbox badge (owner decision 2026-11-15): `{count}` = **open** conversations (never one marked *Not a customer*, F5) with unread inbound messages (`unread_count > 0`) **or** waiting on a staff reply (`needs_human`), each counted once. Resolved conversations never count; a new inbound message reopens one and brings it back. Same number for every staff member (not per assignee). One COUNT, uncached. The admin polls it every 60 s and on window focus, and every inbox action refreshes it (its query key sits under the inbox list key). `App\Domain\Inbox\Queries\ConversationsNeedingAttention`. |

**Never a blind second send (audit FU-X3).** `SendInboxMessage` claims the row atomically `queued → sending` before it calls the provider, so a duplicate job or a racing retry finds nothing to send (the admin API shows `sending` as `queued`). Only a failure that proves the provider never took the message — the connection never opened (Guzzle `ConnectException`), a 5xx, a 429 — puts it back to `queued` for the retry; after the last try it is `failed` with `failure_code: transport`. A failure after the request went (a read timeout, a connection reset while waiting for the answer — `SendTransport`, `SendUnconfirmed`) is **not** retried: the message is `failed` with `failure_code: unconfirmed` (“The channel did not confirm it — it may have reached the customer”), and staff check the chat before sending again. A row left `sending` for more than 2 minutes by a worker that died mid-send is settled the same way. WhatsApp, Messenger and Instagram sends all follow this rule.

Phones are masked (`017****5678`) unless the viewer holds `customers.view_pii` (rule 20).

## Inbox views and Not a customer (F5, 2026-11-29 — docs/_design/10-inbox-free-replies.md)

* **Views** (`filter[view]`, `App\Domain\Inbox\Queries\ConversationList`): `waiting` = open, `needs_human`, not marked *Not a customer*, sorted by `last_inbound_at` ascending (longest wait first); `unread` = `unread_count > 0`, open or resolved; `mine` = assigned to the viewer; `open`; `done` = resolved. `all` (no view filter, still the API default) and `needs_human` (now an alias of `waiting`) stay for v1 (rule 13). Anything else is a 400. The admin opens on `waiting`.
* **Row fields:** `last_inbound_at` (the Waiting view's "Waiting 2h" chip) and `not_customer: bool`.
* **Not a customer** (`not_customer_at`, `not_customer_by` on `inbox_conversations`, migration `2026_12_22_200000`): a supplier, a rider, a friend. Left out of `waiting` and of the nav badge; no welcome message (`SendWelcome`); follow-ups must check `Conversation::isNotCustomer()` too. Still in `open`, `done` and `unread`. Needs human, the assignee and the AI switch are untouched, so undo is exact.
* **Mark unread** sets `unread_count` to at least 1 (a higher count stays); opening the thread clears it again.

 — docs/_design/10-inbox-free-replies.md, Figma B · 48 / B · 49)

Answers staff send from any chat by typing `/` and a shortcut. **F2 — free automatic answers:** a shared reply with `auto_send` answers a matching customer burst by itself before the AI is asked (no AI call, works with the AI off); its messages carry `author: auto` and `auto: {saved_reply_id, shortcut, match: exact|words, trigger}`. Rules and guards: docs/_design/10-inbox-free-replies.md §8. **F3 — welcome message:** a chosen shared reply greets a customer's first WhatsApp/Messenger message, or their first after a quiet gap, by itself (free, no AI) before the answer. Its messages carry `author: welcome` and `welcome: {saved_reply_id, shortcut, returning}` (null on every other message). It is not an answer: Needs human stays on and the free answer still answers the burst. Rules: §9 of the same doc. A reply is **shared** with the team (written with `inbox.manage_saved_replies`, default owner + manager) or **private** to its owner (written with `inbox.reply`; nobody else sees it). Archived, never deleted. A text message may name allowlisted blanks written `{key}` — `customer_name`, `store_name`, `hotline`, `delivery_inside_dhaka`, `delivery_dhaka_suburb`, `delivery_outside_dhaka`, `free_delivery_over`, `order_number`, `order_status`, `tracking_link` — which the **server** fills per conversation (rule 1). The order blanks (`order_number`, `order_status`, `tracking_link`) and the matched customer's name are filled only for a **verified** link (`Conversation::hasVerifiedCustomer()`: WhatsApp, or Messenger/Instagram linked by staff), and `tracking_link` then carries the tracking code. On live chat and the web form — matched from a phone the visitor typed — they stay unfilled and listed in `missing`, so a free automatic answer naming them never sends (audit FU-X1). The AI draft leaves such a chat's orders and matched name out of its prompt too (FU-X2). There is no price blank: a product goes as a product-card message (name + link, as the quick action). 403 role matrix: `tests/Feature/Inbox/SavedRepliesTest.php`.

| Method & path | Permission | Notes |
|---|---|---|
| `GET /inbox/saved-replies` | inbox.view | The team's replies and the viewer's own, by name (at most 500). `filter[archived]=1` the archived ones; `filter[search]` name / shortcut / text. Anything else → 400. `meta: {can_manage_shared, can_create_own}`. Each: `id, name, shortcut, folder, shared, mine, editable, archived, auto_send, triggers {exact[], words[]}, use_count, last_used_at, updated_by {id,name}, updated_at, messages[] {kind: text\|product\|image\|video\|audio, body, product {id,name}, media {id, url, filename}, file {id, kind, url, mime, filename, size_bytes, duration_ms, channels}}` (F1b — see *Photos, videos and voice notes* below). |
| `GET /inbox/saved-replies/blanks` | inbox.view | `[{key, group: customer\|shop\|order, example}]` — `example` is the shop's current value for shop blanks (Bangla), null when unset. |
| `POST /inbox/saved-replies` | shared: inbox.manage_saved_replies · private: inbox.reply | `{name ≤80, shortcut, folder\|null ≤40, shared, messages[1..5] {kind, body ≤1000 \| product_id}, auto_send?, triggers? {exact[≤30], words[≤10]}}`. **F2:** `auto_send` only on a shared reply, with at least one trigger. A line that is only a greeting/punctuation, a word rule with no word of 2+ letters, or a line another reply already answers (`triggers.exact.N` / `triggers.words.N`) → 422. Repeats in other words are kept once; blank lines dropped. Shortcut: lower-case letters, digits, dashes (a leading `/` is dropped), unique. At least one text, photo, video or voice-note message; at most 3 product cards and 3 files; an unknown `{blank}` → 422. **F1b:** `{kind: image, media_id}` (a raster media-library image — SVG/PDF → 422 on `messages.N.media_id`), `{kind: video\|audio, inbox_media_file_id}` (of that kind → else 422 on `messages.N.inbox_media_file_id`). 201. |
| `POST /inbox/saved-replies/media-files` | inbox.manage_saved_replies **or** inbox.reply | **F1b; F1c adds `image`** (JPEG/PNG/WebP/GIF → JPEG ≤ 1600 px, composer only). Multipart `{kind: audio\|video\|image, file, duration_ms?, recorded?}` → 201 `InboxMediaFile {id, kind, url, mime, filename, size_bytes, duration_ms, recorded, channels {whatsapp, messenger, instagram, live_chat}}`. Type by content (finfo): audio M4A, MP3, AAC, Ogg, WebM, WAV, AMR; video MP4. ≤ 16 MB. Wrong type / too large → 422 on `file`. 30/min. |
| `PUT /inbox/saved-replies/{id}` | as above, on the reply | Replaces messages. Making a private reply shared also needs inbox.manage_saved_replies. |
| `POST /inbox/saved-replies/{id}/archive` · `/restore` | as above | Archived: out of the picker; shortcut kept. |
| `POST /inbox/saved-replies/match` | inbox.view | **F2.** `{text ≤1000}` → `{matched, filler, reply {id,name,shortcut}\|null, kind: exact\|words\|null, trigger}` — would this customer message get a free answer? The inbox's own matcher; sends nothing. 60/min. |
| `GET /inbox/conversations/{id}/saved-replies` | inbox.reply | The `/` picker: up to 8, shortcut match first, then name, then text; most used first. `filter[search]` (a leading `/` is ignored). Each filled in for this conversation: `id, name, shortcut, folder, shared, text` (text messages joined by a blank line), `products[] {id, name, available}`, `attachments[] {type: image\|video\|audio, url, name, duration_ms, available}` (F1b; `available: false` = gone, or this chat's channel cannot take the format), `missing[]` (blanks left as `{key}`), `ready`. |
| `POST /inbox/conversations/{id}/saved-replies/{replyId}/send` | inbox.reply + may see the reply | `{text?}` — the composer's text (the filled-in text when absent). Sends it as one reply (same window rule and AI pause as `/messages`), then each photo / video / voice note as its own message (F1b), then each product card; 202 with `data[]` messages. **422** while the text still holds a `{blank}`; **409** outside the window, for an archived reply, when a product left the store, or when a file is gone or the channel cannot take its format — nothing queued in any of these. Counts `use_count`. |
| `GET /inbox/welcome` | inbox.view | **F3 — welcome message.** `InboxWelcomeSettings`: `{enabled, new_reply_id\|null, returning_reply_id\|null, quiet_hours, channels {whatsapp, messenger}, can_update}` (`can_update` = holds inbox.manage_saved_replies). Off by default; `quiet_hours` 168. |
| `PUT /inbox/welcome` | inbox.manage_saved_replies | `UpdateInboxWelcomeRequest`: the whole screen, `{enabled, new_reply_id\|null, returning_reply_id\|null, quiet_hours 24..2160, channels {whatsapp, messenger}}` → `InboxWelcomeSettings`. **422:** `new_reply_id` missing while `enabled`; a chosen reply that does not exist, is private or archived; `quiet_hours` out of bounds. `returning_reply_id` null = returning customers get the new-customer reply. Live chat is never welcomed here (it has its own greeting). |
| `GET /inbox/unanswered-questions` | inbox.view | **F4 — learning loop.** Up to 50 `InboxUnansweredQuestion` `{id, text, count, last_seen_at}`: customer messages (≤ 12 words, not filler) no saved reply answered for free, not dismissed, asked in the last 30 days, a question now answered by an exact line left out. `sort=count` (default) \| `recent`; `filter[search]`. Anything else is a 400. `meta.can_manage` = holds inbox.manage_saved_replies. Recorded by `AnswerWithSavedReply` only when the matcher could not answer (never for a gate or window skip); rebuild with `php artisan inbox:rebuild-unanswered`. |
| `POST /inbox/unanswered-questions/{id}/dismiss` | inbox.manage_saved_replies | 204. It comes back after 3 more asks. |
| `POST /inbox/unanswered-questions/{id}/add-to-reply` | inbox.manage_saved_replies | **F4.** `{saved_reply_id}` → `InboxSavedReply`; the question's wording becomes an exact line and the question is dismissed. **422** (`saved_reply_id`): a private or archived reply, a greeting-only line, a line another reply answers (names its shortcut), 30 lines already. `auto_send` is left as it is. |
| `POST /inbox/saved-replies/{id}/triggers` | inbox.manage_saved_replies | **F4.** `{text ≤200}` → `InboxSavedReply`: one more exact line for a shared reply (the composer's teach banner). Same 422s on `text`; a line the reply already has changes nothing. The send endpoint's `meta.teach` (`InboxSavedReplyTeachOffer {saved_reply_id, shortcut, text, auto_send}` or null) says when to offer it: shared reply, viewer manages shared replies, the customer's latest message is a teachable text no reply has yet. |
| `GET /inbox/conversations/{id}/saved-reply-suggestions` | inbox.reply | **F4.** Up to 3 `InboxRenderedSavedReply` (the picker's shape, filled for this chat) the viewer may send, ranked by words shared with the customer's latest burst (prefix match either way, words ≥ 3 letters, filler dropped; ties → most used). Free, no AI. |
| `GET /inbox/follow-ups/settings` | inbox.view | **F8 — follow-ups.** `InboxFollowUpSettings`: `{enabled, hot {enabled, first_reply_id\|null, second_reply_id\|null}, warm {enabled, reply_id\|null}, channels {whatsapp, messenger}, can_update}`. Off by default. |
| `PUT /inbox/follow-ups/settings` | inbox.manage_saved_replies | `UpdateInboxFollowUpSettingsRequest`: the whole card → `InboxFollowUpSettings`. **422:** a chosen reply that does not exist, is private or archived; `hot.first_reply_id` / `warm.reply_id` missing while follow-ups and that temperature are on. |
| `GET /inbox/follow-ups/stats` | inbox.view | **F8.** Counts only: `{watching, planned, sent, replied, ordered, days: 14}` — sent, replied and ordered-after over the last 14 days. |
| `GET /inbox/follow-ups` | inbox.view | **F8.** Cursor-paginated `InboxFollowUp` `{id, conversation {id, contact_name, channel}, temperature hot\|warm\|none, status, step, skip_reason, visit_started_at, inbound_at, judge_at, judged_at, next_due_at, last_sent_at, replied_at, ordered_at}`. `filter[status]` = `watching` \| `upcoming` \| `sent` (sent or replied) \| `skipped`; anything else is a 400. Reminders are judged and sent by `toymart:inbox:follow-ups` (every minute); their messages carry `author: follow_up` and `follow_up {step, temperature, shortcut}`. Rules: docs/_design/10-inbox-free-replies.md §11. Role matrix: `tests/Feature/Inbox/FollowUpsTest.php`. |
| `GET /inbox/broadcasts` | inbox.view | **F9 — broadcasts to recent chatters.** Cursor-paginated `InboxBroadcast` `{id, name, status draft\|scheduled\|sending\|sent\|cancelled, audience {channels, inbound_within_hours, interests, bought_before, skip_recent_hours}, saved_reply {id, name, shortcut, usable}\|null, offer_note, offer_valid_until, tested_at, scheduled_at, started_at, finished_at, cancelled_at, stats {recipients, queued, sent, skipped, failed, replied, ordered, skipped_by_reason {…}}, can_send}`; `meta.can_send`. `filter[status]` = `drafts` (draft, scheduled, sending) \| `sent` (sent, cancelled); anything else 400. Rules: docs/_design/10-inbox-free-replies.md §14. Role matrix: `tests/Feature/Inbox/BroadcastsTest.php`. |
| `POST /inbox/broadcasts` | marketing.send_campaigns + inbox.reply | `SaveInboxBroadcastRequest` `{name, audience, saved_reply_id\|null, offer_note\|null, offer_valid_until\|null (Dhaka "Y-m-d H:i")}` → 201 draft. **422:** hours not in 1/2/3/6/12/18/23, skip not in 6/12/24/48/72/168, a channel without Meta's window, a private / archived reply. |
| `GET /inbox/broadcasts/{id}` | inbox.view | One `InboxBroadcast` with its stats. |
| `PUT /inbox/broadcasts/{id}` | marketing.send_campaigns + inbox.reply | Same body. Drafts only (409). A different `saved_reply_id` clears `tested_at`. |
| `POST /inbox/broadcasts/reach` | inbox.view | `{audience, saved_reply_id?, broadcast_id?}` → `{count, excluded {not_customer, opted_out, automation_off, recently_broadcast}, sample {conversation_id, contact_name, channel}\|null, preview {text, products, missing, ready}\|null}` — the reply filled in for the first recipient, with the opt-out line. Sends nothing. |
| `GET /inbox/broadcasts/test-chats` | inbox.view | Up to 20 chats on a broadcast channel with the window open (`filter[search]` on the name): `{id, contact_name, channel, last_inbound_at, window_closes_at}`. No phone. |
| `POST /inbox/broadcasts/{id}/test` | marketing.send_campaigns + inbox.reply | **Idempotency-Key.** `{conversation_id}` → the broadcast with `tested_at`. **409:** not a broadcast channel / window not open / not a draft or scheduled. **422:** reply unusable or not fillable for that chat. Message `author: broadcast`, `broadcast {id, name, test: true}`. |
| `POST /inbox/broadcasts/{id}/send` | marketing.send_campaigns + inbox.reply | **Idempotency-Key.** Starts now → `sending` (or `sent` when nobody qualifies). **409:** no test yet, already started. |
| `POST /inbox/broadcasts/{id}/schedule` | marketing.send_campaigns + inbox.reply | **Idempotency-Key.** `{scheduled_at}` Dhaka wall-clock (`Y-m-d H:i` or `Y-m-d\TH:i`), future, ≤ 30 days. **409:** no test yet. Started by `toymart:inbox:broadcasts` (every minute). |
| `POST /inbox/broadcasts/{id}/cancel` | marketing.send_campaigns + inbox.reply | Scheduled or sending only (409). Unwritten recipients `skipped · cancelled`; queued messages withdrawn. |

## Photos, videos and voice notes in saved replies (F1b, 2026-11-29 — docs/_design/10-inbox-free-replies.md §19)

- **Where files live.** Photos are media-library images (`saved_reply_messages.media_id`; the library lists the usage as `saved_reply` and refuses to delete it). Voice notes and videos are `inbox_media_files` rows (the library has no audio/video kind — media-library decision 4), stored on the public media disk as `inbox/media/{ulid}.{ext}`, because Meta and WhatsApp fetch an attachment by URL.
- **Messages.** Each file goes as its own outbound `text` message after the text and before product cards, with `meta.attachment = {type: image, media_id} | {type: audio|video, file_id}`. Its `body` is a text fallback: `📷 Photo: {url}` / `🎬 Video: {url}` / `🎤 Voice note: {url}` (customer's language). `InboxMessage.attachment {type, url, name, mime, duration_ms}` (admin thread) and `LiveChatMessage.attachment {type, url, mime, duration_ms}` (storefront widget, additive) describe it; a widget that ignores `attachment` shows the fallback link.
- **Sending** (`SendInboxMessage`, queued, outside any transaction): Messenger `message.attachment {type, payload {url, is_reusable: true}}`; Instagram `message.attachment {type, payload {url}}`; WhatsApp `{type: image|audio|video, <type>: {link}}`; live chat marks it sent (the widget shows it). A photo is sent as a JPEG copy of the library master (`inbox/images/{media id}-{version}.jpg`, ≤ 1600 px, made on first send). A file that is gone, or whose format the channel cannot take, fails as `attachment_unavailable` without a provider call.
- **Formats per channel** (`Inbox\Support\ChatMedia`): WhatsApp audio AAC/AMR/MP3/M4A/Ogg-Opus (mono), video MP4, 16 MB; Instagram audio AAC/M4A/WAV, video MP4, images PNG/JPEG; Messenger: no published format list — everything let through (**UNVERIFIED**); live chat: anything. With `INBOX_FFMPEG_PATH` set, WebM/Ogg/WAV recordings are converted to mono AAC M4A on upload.
- **Automatic sends** (free answer F2, welcome F3, follow-up F8, broadcast F9) carry the reply's files too. A reply whose file the chat's channel cannot take is *not ready* there and is skipped (the AI or a person answers) — never half-sent. A Facebook comment's private reply (F6) still uses only the reply's first text message.
- **UNVERIFIED** (no Page, Instagram account or WhatsApp number exists): every attachment send; Instagram audio/video by URL (its page shows the URL form for images only); Messenger's accepted formats; `is_reusable` on Messenger only.

## Live updates (Laravel Reverb, 2026-11-28)

With live updates on, the Inbox refreshes the moment something changes instead of on its polling timer.

- **What is pushed.** `App\Domain\Inbox\Events\InboxConversationChanged` is broadcast on the private channel `inbox` as `conversation.changed`, with the payload `{conversation_id}` and **nothing else**.
  - It is a signal, not data. The admin refetches through the endpoints above, which apply the viewer's own permissions, including phone masking.
  - So no personal data ever crosses the socket (rule 20), and server data stays in TanStack Query (rule 25a).
- **When.** The `Conversation` and `ConversationMessage` model hooks raise it on every create, every real update and every delete:
  - a message in or out
  - a delivery status
  - read, assign, resolve or reopen
  - a note or a template.
  
  A save that changes nothing raises nothing. It is dispatched **after commit** (`ShouldDispatchAfterCommit`), so a rolled-back write raises nothing. The push to Reverb runs on the `notify` queue (rule 4).
- **Who may listen.** `POST /broadcasting/auth` (body `{socket_id, channel_name}`; `channel_name` allowlist: `private-inbox`; 422 otherwise) is inside the admin session group: `auth:sanctum`, an active staff session and two-factor enrolment.
  - The channel itself is authorised by `ConversationPolicy::viewAny` (inbox.view) in `routes/channels.php`. Without inbox.view the answer is 403 `forbidden` (role matrix: `tests/Feature/Inbox/InboxLiveUpdatesTest.php`).
  - The response is the Pusher protocol's `{auth}`, so it is not a Resource.
  - Laravel's default web `/broadcasting/auth` route is **not** registered.
- **Admin.** `lib/realtime.ts` holds the Echo client, loaded lazily. It signs subscriptions through `api()` (cookie plus X-XSRF-TOKEN) and leaves `window.fetch` alone. `features/inbox/live.ts`, mounted in the Shell for inbox.view holders, works like this:
  - Pushes within 250 ms are coalesced.
  - It then invalidates the conversation lists (and with them the nav badge) and the named thread's detail and messages.
  - After a dropped connection it refetches everything in the inbox once.
  - While the socket is live, the 30 s list, 15 s thread and 60 s badge polls drop to a 5-minute safety net.
  - When live updates are off, or the socket is down, the admin polls exactly as before.
- **Turning it on.**
  - Server: `BROADCAST_CONNECTION=reverb` and the `REVERB_*` keys, then run `php artisan reverb:start` (supervised in production, behind the TLS proxy).
  - Admin build: the `VITE_REVERB_*` values. Without `VITE_REVERB_APP_KEY` the admin never opens a socket.
  - The admin CSP adds the Reverb `ws(s)://` origin to `connect-src` only while broadcasting is Reverb.
  - `REVERB_ALLOWED_ORIGINS` defaults to `APP_URL`'s host.
  - With `null` or `log`, nothing is queued (`broadcastWhen`).

## Reply state (restarting a closed conversation)

`App\Domain\Inbox\Services\ReplyWindow` decides, for the resource, the Actions (before queueing and again under the row lock) and the send job (once more before calling Meta):

| `reply.state` | When | What may be sent | `window_closes_at` |
|---|---|---|---|
| `open` | Live chat always; WhatsApp / Messenger within 24 h of the customer's last message | A normal reply | End of the 24-hour window (null on live chat) |
| `human_agent` | Messenger, 24 h – 7 days after the customer's last message, **and** the switch `inbox.messenger.human_agent` is on | A normal reply, sent with `messaging_type: MESSAGE_TAG, tag: HUMAN_AGENT` | 7 days after the customer's last message |
| `template_only` | WhatsApp after the 24-hour window (or a thread the customer never wrote in) | Only an approved template (`POST …/template`) | When the 24-hour window ended (null if it never opened) |
| `closed` | Messenger past 24 h with the switch off, or past 7 days; **always** on `web_form` (no sending channel) | Nothing (notes still allowed) | When the 24-hour window ended (null on `web_form`) |

* **Switch:** `settings` key `inbox.messenger.human_agent` (group notification, set at Admin → Integrations → Messaging) falling back to `config('inbox.messenger.human_agent')` (env `MESSENGER_HUMAN_AGENT`), default false. Not cached: switching it off fails the next queued tagged reply (`outside_window`) without calling Meta.
* **Templates offered** come from the Notification domain's library through `App\Domain\Notification\Contracts\WhatsAppTemplateLibrary` (deptrac: Inbox → NotificationContracts only): WhatsApp channel, `whatsapp_status = approved`, active, not archived, a `provider_template` set, and category `order_updates` (utility). **Never** `security` (OTP — rule 32b) and **never** `marketing` (the library has no setting allowing marketing in the inbox). Positional parameters: a system template's `whatsapp_parameters` from `TemplateCatalog`; a custom template's body variables in order of appearance.
* **The send job** re-reads the template from the library: withdrawn approval → `failed`, `failure_code: template_unavailable`; a template in a thread whose window reopened, or on another channel → `template_not_allowed`. Nothing is sent to Meta in either case. Delivery statuses (`sent`/`delivered`/`read`/`failed`) apply to a template exactly as to a reply (matched on the wamid).
* WhatsApp payload: `POST /{version}/{phone-number-id}/messages` `{messaging_product: whatsapp, recipient_type: individual, to, type: template, template: {name, language: {code}, components: [{type: body, parameters: [{type: text, text}]}]}}` — no `components` for a template without parameters.

## Website contact form (`web_form`, owner decision 2026-11-16)

The storefront Contact page's "Send us a message" form. **Inbound only**: there is no channel to reply through, so the reply state is always `closed` (`POST …/messages` and `…/template` → 409, quick replies 409, nothing queued); internal notes work as usual. The admin composer says "Sent from the website contact form. Reply by WhatsApp or call {phone}." Its driver (`NoReplyChannelDriver`, name `none`) refuses every send, so even a queued id that reached the job could never be "sent" (the log driver is never used for it). No webhook, no service window, no credentials; `InboxChannels::summary()` lists it with `driver: none` and every readiness flag false.

**`POST /api/v1/storefront/contact-messages`** — the Next.js server's storefront token (`storefront:read`; none → 401), forwarding the shopper's IP (`X-Forwarded-For`, trusted only from `TRUSTED_PROXIES`).

| Field | Rule |
|---|---|
| `name` | required, string ≤ 80 |
| `phone` | required, a Bangladeshi mobile 013–019 (rule 30: `/^(?:\+?880|0)1[3-9]\d{8}$/`, so 010/011/012 and 06x are refused); stored E.164 |
| `topic` | required, one of `choosing_toy`, `order`, `delivery`, `returns`, `gifts_bulk`, `other` (`App\Domain\Inbox\Enums\ContactTopic`) |
| `order_number` | optional, ≤ 32, an order number as tracking accepts it (`TMB-26-00042`, `26-00042`, Bengali digits); stored canonical |
| `message` | required, 10–500 characters |
| `locale` | optional, `en` \| `bn` (accepted; not stored — the inbox has no per-thread language column) |

* **202** `{"status": "received"}`. **422** `validation-error` problem with per-field `errors[]` (an invalid phone is not echoed). **429** `too-many-requests` with `Retry-After`: at most **5 an hour per phone** and **10 an hour per client IP** (limiter `contact-message`, `ApiServiceProvider::CONTACT_MESSAGE_PER_*`).
* `App\Domain\Inbox\Actions\ReceiveContactFormMessage` hands an `InboundMessage` to `IngestInboundMessage` on `web_form`: thread id `web:{E.164}` (every message from one phone joins one conversation; a resolved one reopens), a fresh `web-{ULID}` message id, `contact_name` = name, `contact_phone` = the E.164 phone, the customer linked when one has that phone, `needs_human` set. Body: `Topic: {English label} · Order: {number}` (order part only when given), a blank line, then the message.

## Webhooks (`/api/v1/webhooks/inbox/{whatsapp|messenger}`)

* `GET` — Meta's subscription handshake: `hub.mode=subscribe`, `hub.verify_token` must equal the configured verify token → the `hub.challenge` is echoed as `text/plain`; otherwise 403.
* `POST` — `X-Hub-Signature-256: sha256=<hex HMAC-SHA256 of the raw body, keyed with the App Secret>` is verified on the raw bytes **before** anything is parsed or written; missing/invalid, or no app secret configured → 401, nothing written. A verified body is recorded once (`inbox_webhook_receipts`) and processed by a queued job. Message idempotency: the provider message id.

## What is verified vs assumed (Meta docs read 2026-11-15)

Verified against developers.facebook.com:
* Handshake params and challenge echo; `X-Hub-Signature-256` = `sha256=` + HMAC-SHA256 with the app secret — WhatsApp `documentation/business-messaging/whatsapp/webhooks/create-webhook-endpoint`, Messenger `docs/messenger-platform/webhooks`.
* WhatsApp inbound `messages` and `statuses` shapes (`docs/whatsapp/cloud-api/webhooks/payload-examples`, `…/webhooks/reference/messages/status`); BSUID users may arrive without `from`/`wa_id`.
* WhatsApp send `POST /{version}/{phone-number-id}/messages`, Bearer token, `messages[0].id` = accepted only (`…/whatsapp/messages/text-messages`, `docs/whatsapp/cloud-api/guides/send-messages`); text ≤ 4096; version in examples v27.0.
* 24-hour customer-service window; outside it templates only; error 131047 = "More than 24 hours have passed…" (`docs/whatsapp/cloud-api/support/error-codes`, `docs/whatsapp/pricing`).
* Messenger `object: page`, `entry[].messaging[]`, delivery `mids`/`watermark`, read `watermark`; Send API `POST /{page-id}/messages` with `messaging_type: RESPONSE`; 24-hour standard window; HUMAN_AGENT tag = 7 days (`docs/messenger-platform/send-messages`, `…/policy/policy-overview`).
* WhatsApp template send: `type: template` with `template.name`, `template.language.code`, and body `components[].parameters[]` of `{type: text, text}` in positional order (`docs/whatsapp/cloud-api/guides/send-message-templates`); a template may be sent outside the 24-hour window, a free-form message may not.
* Messenger outside 24 h: `messaging_type: MESSAGE_TAG` with `tag: HUMAN_AGENT`, allowed up to 7 days after the user's last message, for a human agent's reply only (`docs/messenger-platform/send-messages/message-tags`).

Assumed (could not be confirmed):
* Messenger timestamps/watermarks are milliseconds (13-digit examples; unit not stated).
* The Page access token is accepted as a Bearer header (Meta's examples use `?access_token=`; we avoid putting it in a URL).
* Messenger text length limit — not found in the docs; we cap at 4096 like WhatsApp.
* **Whether the HUMAN_AGENT tag requires Meta app review (or a specific permission) is NOT confirmed** — not found in the docs read. That is why it sits behind the `inbox.messenger.human_agent` switch, off by default; turn it on only after the Meta app is cleared to use it.
* Meta's limits on template body parameters (no newline/tab, at most 4 consecutive spaces) are from memory of Meta's error 132018 text, not re-read; we enforce them in the FormRequest. Per-parameter length: not found — we cap at 1024 (Meta's template body limit).
* A WhatsApp template can be sent to a BSUID-only thread (no phone) the same way as a reply (`to` = the thread id) — not confirmed.
* Language codes `en` and `bn` (Meta's code for Bengali; owner decision 2026-11-16) are the codes the order notifications send with; they must match the languages the templates were approved in on the WhatsApp Business Account.
* "Approved" is what staff recorded in Message templates (or a sync from Meta); the inbox never asks Meta at send time. A template paused or disabled at Meta but still marked approved here fails at Meta (`provider_error:{code}`).
* Raw request bytes equal the signed bytes (Meta signs the escaped-unicode payload it sends).
* A WhatsApp call opening the window is not modelled — only inbound messages extend it.

## Credentials

Read from `settings` first (`inbox.whatsapp.{driver,phone_number_id,access_token,app_secret,verify_token}`, `inbox.messenger.{driver,page_id,page_access_token,app_secret,verify_token}`, group `notification`, secrets `is_encrypted`), falling back to `config/inbox.php` (env). Not cached: a value saved in the admin applies to the next send and the next webhook without a worker restart.

Entered at **Admin → Integrations → Messaging → Inbox channels** (`resources/js/admin/features/settings/messaging/InboxChannelsSection.tsx`):

| Method & path | Permission | Notes |
|---|---|---|
| `GET /settings/inbox-channels` | settings.manage_integrations | `{whatsapp, messenger}`, each: `driver` (`log`\|`cloud`\|`messenger`) + `driver_source`, `account_id` (phone_number_id / page_id) + `account_id_source`, `send_token` / `app_secret` / `verify_token` as `{set, hint, source}` — the value is **never** returned, `hint` is `••••` + last 4 characters (only for 12+ characters, otherwise `••••`), `source` `settings`\|`env`\|null; `webhook_url` (absolute, from `APP_URL`: `/api/v1/webhooks/inbox/{channel}`); `webhook_ready`, `send_ready`, `verified` straight from `InboxChannels::summary()` (so the Integrations hub agrees). `verified` is always false. Also `business_account_id` + `business_account_id_source` (WhatsApp; null on Messenger), `human_agent` + `human_agent_source` (Messenger; false on WhatsApp), and `last_check` (the last *Test connection*, or null — see below). |
| `PUT /settings/inbox-channels` | settings.manage_integrations | Flat body: `whatsapp_driver` (`log`\|`cloud`), `whatsapp_phone_number_id` (digits), `whatsapp_access_token`, `whatsapp_app_secret`, `whatsapp_verify_token`, `clear_whatsapp_*`; `messenger_driver` (`log`\|`messenger`), `messenger_page_id` (digits), `messenger_page_access_token`, `messenger_app_secret`, `messenger_verify_token`, `clear_messenger_*`. A blank/absent secret **keeps** the saved one; `clear_*` removes it (env applies again); a value and its clear together → 422. A blank id removes the saved id. Optional: `whatsapp_business_account_id` (digits; absent = keep, blank = remove) and `messenger_human_agent` (boolean; absent = keep) — both audited like the id. Choosing `cloud` / `messenger` needs the id and the send token to exist after the save (saved, typed or env) → otherwise 422 on that field. Returns the GET shape. |

Every change writes one `audit_sensitive` row per channel that changed: `credential_changed`, `before`/`after` with `scope: inbox_whatsapp|inbox_messenger`, driver and id before/after, and for a secret only `"changed"` / `"cleared"` — never a value or a hint. Nothing in this path logs. Saving never marks a channel verified (the drivers' `isVerified()` is false).

What the owner copies from Meta (once a Meta app, a WhatsApp Business account and/or a Facebook Page exist):

* **WhatsApp:** Phone number ID and an access token (a long-lived System User token, not the 24-hour temporary one) from the app's WhatsApp API setup; the App Secret from the app's basic settings. Invent a verify token (any long random string), save it here, then in the app's WhatsApp webhook configuration paste the callback URL shown on the card, enter the same verify token, and subscribe to `messages`.
* **Messenger:** the Page ID, a Page access token for that Page, the same app's App Secret, and a verify token you invent. In the app's Messenger webhook settings paste the Messenger callback URL, enter the verify token, and subscribe the Page to `messages`, `message_deliveries`, `message_reads`.
* Switch **Replies** to the Meta driver only once both ids and tokens are saved; until then replies are logged, not sent, while incoming messages still arrive as soon as the webhook is verified.

The Meta-console menu names above are from Meta's docs, not from a live account — check them against the real dashboard on first connection.

## Meta integrations: notification driver, delivery statuses, test connection, template sync (2026-11-16)

Still **UNVERIFIED** — no Meta app, WhatsApp Business Account or Page exists. Everything below is built from Meta's docs and tested with `Http::fake` (`tests/Feature/Notification/WhatsAppCloudNotificationsTest.php`, `WhatsAppTemplateSyncTest.php`, `tests/Feature/InboxSettings/InboxChannelConnectionTestTest.php`). A passing test or sync never flips `verified`.

### One WhatsApp number

The order notifications' `cloud` WhatsApp driver (`App\Domain\Notification\Drivers\CloudWhatsAppGateway`) and the template sync use the **Inbox's** WhatsApp credentials (`inbox.whatsapp.phone_number_id`, `access_token`, `business_account_id`). Notification may not read Inbox internals (deptrac), so it asks `App\Domain\Notification\Contracts\WhatsAppCloudAccount` (NotificationContracts layer); the Inbox implements it (`App\Domain\Inbox\Services\InboxWhatsAppCloudAccount`) and `NotificationServiceProvider` binds it. The secret is stored once.

* Driver choice: `messaging.whatsapp_driver` in `settings` (Admin → Integrations → Messaging → WhatsApp, `PUT /settings/messaging` `whatsapp_driver: log|cloud`; absent = keep), falling back to `notifications.whatsapp.driver` (`WHATSAPP_DRIVER`: `log`\|`null`\|`cloud`). Default `log`. Choosing `cloud` → 422 unless the Inbox phone number id and access token exist. The WhatsApp-first switch (`whatsapp_enabled`) stays separate and off by default.
* Send: `POST /{version}/{phone-number-id}/messages`, Bearer token, `{messaging_product: whatsapp, recipient_type: individual, to: <E.164 without +>, type: template, template: {name: provider_template, language: {code}, components: [{type: body, parameters: [{type: text, text}]}]}}` (no `components` without parameters). `messages[0].id` is stored as `notification_logs.provider_message_id`. A 4xx is a rejected `WhatsAppResult` (`provider_error:{code} {title}`) → the job marks the log `failed` and queues the SMS fallback once; a connection error, 429 or 5xx throws and the job retries. Only a masked number is ever logged; the token and URL never are.

### Delivery statuses for notifications

WhatsApp `statuses` for template sends arrive at the Inbox webhook (same number). `ApplyDeliveryStatus` (Inbox) applies a status to a conversation message as before; when the wamid is **not** an inbox message it dispatches `App\Domain\Inbox\Events\WhatsAppMessageStatusReceived` (provider message id, `sent|delivered|read|failed`, timestamp, error code/title; `ShouldDispatchAfterCommit`). Notification's listener (`ApplyWhatsAppDeliveryStatus` → `RecordWhatsAppDeliveryStatus`) updates the `notification_logs` row with that id, under a row lock:

* New columns (migration `2026_12_07_730000`): `delivery_status` (`sent`\|`delivered`\|`read`\|`failed`), `delivered_at`, `read_at`, `delivery_error`; index `(channel, provider_message_id)`. `status` (our send attempt, what spend counts) is unchanged.
* Forward only: sent → delivered → read, or failed before delivery. `read` never becomes `delivered`; a late `failed` after delivery is ignored; replays change nothing.
* `failed` (e.g. 131026 undeliverable, 131049 ecosystem limit) queues the same message over SMS once (`QueueSmsFallback`, which refuses a second fallback).

### Test connection

| Method & path | Permission | Notes |
|---|---|---|
| `POST /settings/inbox-channels/{whatsapp\|messenger}/test` | settings.manage_integrations | No body; `throttle:5,1`. One read-only Graph call with the **saved** credentials, outside any transaction: WhatsApp `GET /{phone-number-id}?fields=display_phone_number,verified_name,quality_rating`; Messenger `GET /{page-id}?fields=name`. Always 200 with `{channel, ok, checked_at, display_name, display_number, quality_rating, error_code, error_message}`. `error_code`: `not_configured` (no call made), `unreachable`, `meta_{graph code}` (e.g. `meta_190` token expired/invalid), `http_{status}`. `error_message` = Meta's `error_user_msg`/`message` with the token scrubbed, ≤ 300 chars. Stored as `inbox.{channel}.last_check` (plain JSON) and shown as `last_check` on `GET /settings/inbox-channels`. Audited: `credential_changed`, scope `inbox_connection_test`, `{channel, result: ok\|failed, error_code}` (activity log kind `connection_tested`). **Never** marks the channel verified. |

### WhatsApp template sync

| Method & path | Permission | Notes |
|---|---|---|
| `POST /notifications/templates/whatsapp/sync` | settings.update (the `NotificationTemplatePolicy::update` that gates `PUT …/whatsapp-status`) | No body; `throttle:5,1`. Reads `GET /{waba-id}/message_templates?fields=name,language,status,category&limit=100` with the Inbox access token, following `paging.next` (only to the configured Graph host) or the `after` cursor, ≤ 20 pages — all before any write. Each local WhatsApp template with a `provider_template` is matched on Meta `name` per language (`en`; Bengali as `bn` or `bn_BD`); the combined status is the **less sendable** of the two languages, a language missing on Meta reads as `draft`, an unrecognised Meta status leaves the template alone. Changes go through `SetWhatsAppApprovalStatus` (same `updated_by` trail as a manual change). 200: `{matched, updated, unknown, missing, unknown_names[≤50], missing_keys[≤50]}`. **409** when the Business Account id / token is not set, or Meta refused them (detail names `meta_{code}`); **503** when Meta is unreachable. Nothing changes on an error. |

Meta status → ours (`WhatsAppApprovalStatus`, which gains `rejected`, `paused`, `disabled`): `APPROVED` → approved; `PENDING`, `IN_APPEAL` → submitted; `REJECTED` → rejected; `PAUSED` → paused; `DISABLED`, `PENDING_DELETION`, `DELETED`, `ARCHIVED`, `LIMIT_EXCEEDED` → disabled. Only `approved` is sendable.

### Messenger HUMAN_AGENT switch

`inbox.messenger.human_agent` (boolean, plain `settings` row) falling back to `config('inbox.messenger.human_agent')` (env `MESSENGER_HUMAN_AGENT`, default false), read with `InboxChannelSettings::enabled()`. Edited as `messenger_human_agent` on `PUT /settings/inbox-channels`; the Messenger card explains Meta may require app review before the tag works. See *Reply state* above for what it changes.

### Verified vs assumed (Meta docs read 2026-11-16)

Verified:
* Template send shape (`type: template`, `template.name`, `language.code`, body `components[].parameters[]` `{type: text, text}`) — `developers.facebook.com/documentation/business-messaging/whatsapp/templates/overview`; response `messages[0].id`, accepted ≠ delivered — `…/whatsapp/messages/send-messages`.
* `GET /{waba-id}/message_templates`: System User token with `whatsapp_business_management`; response objects carry `name`, `language`, `status`, `category`, `id`; status enum APPROVED, IN_APPEAL, PENDING, REJECTED, PENDING_DELETION, DELETED, DISABLED, PAUSED, LIMIT_EXCEEDED, ARCHIVED; errors 190, 100, 200, 80008 — `docs/graph-api/reference/whats-app-business-account/message_templates/`.
* Phone number fields `display_phone_number`, `verified_name`, `quality_rating` (GREEN/YELLOW/RED/NA) — `…/whatsapp/reference/whatsapp-business-phone-number/whatsapp-business-account-phone-number-api`, `docs/whatsapp/business-management-api/manage-phone-numbers`.
* Page `name` field — `docs/graph-api/reference/page/`.
* Graph error shape `{error: {message, type, code, error_subcode, error_user_title, error_user_msg, fbtrace_id}}`; 190 = token expired/invalid — `docs/graph-api/guides/error-handling/`.
* `statuses[]` items: `id`, `status` (sent/delivered/read/failed, `played` for voice), `timestamp` (string seconds), `recipient_id`, `errors[]{code, title, message}` on failure — `…/whatsapp/webhooks/reference/messages/status`.
* **Bengali's template language code is `bn`** (and `bn_IN`); **`bn_BD` is not in Meta's supported-languages list** — `docs/whatsapp/business-management-api/message-templates/supported-languages`.

Assumed / not confirmed:
* **Order notifications and inbox templates send Bangla as `bn`** (owner decision 2026-11-16, was `bn_BD`). Template sync still accepts a Meta template approved as `bn_BD`. Submit the Bangla templates to Meta as **Bengali (`bn`)**.
* `fields` and `limit` query parameters on `message_templates`, and `paging.next` (the reference shows only `paging.cursors`) — standard Graph behaviour, not stated on the reference page.
* LIMIT_EXCEEDED's meaning (treated as not sendable).
* The phone-number read with a System User token in a Bearer header; the Page read with a Page token in a Bearer header (Meta's examples put `access_token` in the query).
* Meta does not charge a failed template (cost stays as recorded at acceptance; pricing not re-read).
* Whether HUMAN_AGENT needs app review — the message-tags page did not load as text; copy says it *may*.



## Messenger utility messages — order updates on the Page (owner decision 2026-12-18)

Meta retired the post-purchase message tags (error 100 since 2026-04-27, `docs/_research/meta-messaging-policy-2026.md` §1.3). Order updates outside the 24-hour window now go as **Messenger utility messages**: Page-owned `UTILITY` templates, permission `pages_utility_messaging`.

**Channel order** (`QueueOrderNotification`): **Messenger → WhatsApp → SMS**. Messenger is used only when all of these hold:

- the owner switched it on (`messaging.messenger_enabled`, env `MESSENGER_UTILITY_ENABLED`, default off; Integrations › Messaging › Facebook Messenger);
- the Page can send (Inbox Messenger driver `messenger`, Page id and Page token set);
- the update is a system `order_updates` template — never security, marketing or a custom template;
- a template made from the **current** WhatsApp copy in the customer's language is `approved` on the Page;
- the customer has a linked Messenger chat that is not marked "Not a customer";
- the customer has not opted out of order updates on every other messaging channel. Messenger has no opt-out row of its own; a customer can also block the Page in Messenger.

A refused send, a chat unlinked since queueing, or a template no longer approved → the row is `failed`, and the update is queued once on the phone (WhatsApp or SMS, `QueueMessengerFallback`). A transport error or a 5xx retries; after the last try the row is dead-lettered and falls back the same way. The log row's `recipient` is `PSID ••••1234`; the PSID is re-read at send time and never logged. Cost: `notifications.messenger.cost_per_message`, **PLACEHOLDER `0.00`** — Meta's Messenger utility price for Bangladesh is not confirmed.

**Templates — reused WhatsApp copy** (owner decision 2026-12-18). `MessengerTemplateBody`:

- `{var}` becomes `{{var}}` (Meta `parameter_format: NAMED`). Every variable, the hotline included, is a parameter.
- WhatsApp `*bold*` markers are dropped.
- The Meta name is `{whatsapp provider name}_{first 10 hex of sha256(body)}`. Editing the WhatsApp copy makes a new template rather than changing an approved one. Until it is synced, that update goes WhatsApp/SMS.
- Language codes are `en` and `bn`. **UNVERIFIED for Messenger**: `bn` is WhatsApp's code.

| Endpoint | Permission | Notes |
|---|---|---|
| `GET /settings/messaging/messenger-templates` | settings.manage_integrations | Each order update × language: `meta_name`, `status` (`not_synced` · `draft` · `submitted` · `approved` · `rejected` · `paused` · `disabled`), Meta's `error`. |
| `POST /settings/messaging/messenger-templates/sync` | settings.manage_integrations | "Sync to Messenger": creates missing templates and re-reads known ones. A create refused because the name exists is answered by reading it. 409 when the Page is not connected or its token is refused (401/403); 503 when unreachable. Throttled 5/min. |
| `PUT /settings/messaging` | settings.manage_integrations | `messenger_enabled` (optional; absent = keep). 422 when switching on without a sendable Page. |
| `POST /inbox/conversations/{id}/customer` | inbox.reply + customers.view | `{phone}` (rule 30) or `{customer_id}`. Links a Messenger / Instagram chat to a customer, with a `customer_linked` timeline line. 422 for an unknown phone, 409 on another channel. Idempotent. |
| `DELETE /inbox/conversations/{id}/customer` | inbox.reply + customers.view | Unlinks the chat (`customer_unlinked` timeline line). |

"Create order from chat" on an unlinked Messenger / Instagram chat opens `/orders/new?…&conversation_id={id}`. After the order is placed, the admin links that chat to the order's customer. The order stands even if the link fails; a toast says to link it from the Inbox.

**Login scope.** `MESSENGER_UTILITY_SCOPE=true` adds the permission to "Continue with Facebook" (`MetaPageLogin::utilityScopes()`). It is off by default: a permission the Meta app has not added fails the whole login with "Invalid Scopes". With a Login for Business `config_id`, add the permission to that configuration instead. The name is configurable (`MESSENGER_UTILITY_SCOPE_NAME`): Meta's doc page says `page_utility_messaging`, the App Dashboard says `pages_utility_messaging`. Reconnect the Page after turning it on, so the Page token carries the permission.

**Verified vs assumed** (Meta's "Send a utility message" page, read 2026-12-18):

- From the page: the create body (`name`, `language`, `category: UTILITY`, `components`, named params with `body_text_named_params` examples); approval "within seconds of creation"; the send body (`recipient.id`, `messaging_type: UTILITY`, `message.template.{name, language.code, components}`, `parameter_name`); the answer `{recipient_id, message_id}`; the rejection codes `INCORRECT_PARAMS`, `PARAMS_TO_WORD_RATIO_EXCEED_LIMIT`, `TAG_SHOULD_BE_MARKETING`.
- **UNVERIFIED:**
  - whether the permission needs App Review / Advanced Access;
  - whether the customer must have written to the Page first, and any time limit;
  - `fields=status` on `GET message_templates` (the page's list example shows no status);
  - the Bearer header in place of `access_token` (as for the Messenger driver);
  - `bn` as the language code;
  - Messenger utility pricing.
- Not built:
  - the `message_template_status_update` webhook — status is re-read on each sync instead;
  - showing utility sends in the Inbox thread — Meta's echo of them is ignored like every echo.

## Inbox › Channels: Continue with Facebook, Disconnect, Reconnect needed (2026-11-20)

Owner request: connect channels the way SSFlows does (Figma section `623:50926`, `docs/_design/06-admin-feature-checklist.md`). Two admin screens, both `settings.manage_integrations`, reached from the Integrations submenu (moved from the Inbox submenu 2026-11-28; the old URLs redirect, query string kept): **Facebook Page** (`/admin/integrations/messenger`) and **WhatsApp** (`/admin/integrations/whatsapp`). The keys form on Integrations › Messaging stays as the manual path ("Enter keys manually", "Keys & webhook"). Still **UNVERIFIED**: no Meta app, Page or number exists; everything below is tested against hand-authored Graph answers (`tests/Feature/InboxSettings/InboxChannelFacebookLoginTest.php`).

**Why WhatsApp is a guided paste-the-keys setup and not SSFlows' one-click button (owner decision 2026-11-20).** Meta's Embedded Signup — and onboarding a number that stays on the WhatsApp Business app ("coexistence", `featureType: whatsapp_business_app_onboarding`) — require being a Solution Partner or Tech Provider (`developers.facebook.com/documentation/business-messaging/whatsapp/embedded-signup/implementation`: "You must already be a Solution Partner or Tech Provider"). A shop on its own number is a *direct developer* and uses a system-user token, which needs no App Review (`…/whatsapp/solution-providers/app-review`). Bangladesh is not named in any coexistence country list read. The WhatsApp screen therefore walks the owner through four steps (app secret → phone number id + WABA id → permanent token → webhook URL and a verify token made in the browser), saving each step with `PUT /settings/inbox-channels`; the last step runs Test connection and switches replies to `cloud` only when Meta answers.

### Continue with Facebook (Messenger)

Meta's manual login flow on Toy Mart's **own** Meta app, so the admin loads no Facebook script and its CSP is unchanged. `App\Domain\Inbox\Services\MetaPageLogin`.

To enable **Continue with Facebook** at deployment, set `META_APP_ID` and `MESSENGER_APP_SECRET` on the server. Set `META_LOGIN_CONFIG_ID` if the app uses Facebook Login for Business, and register `{APP_URL}/admin/integrations/messenger` as a valid OAuth redirect URI in the Meta app. For incoming messages, configure the app's Messenger webhook with the callback URL shown in the keys form and the matching verify token (`MESSENGER_VERIFY_TOKEN` on the server). An admin can also supply these app settings under **Set up Facebook Login**.

**Continue with Facebook** opens Facebook to sign in and authorise Page access. The Inbox connects the Page automatically when only one shared Page allows messaging and asks staff to choose when several do. **Enter keys manually** opens the Messenger credential form for staff who already have a Page ID and Page access token.

| Method & path | Permission | Notes |
|---|---|---|
| `POST /settings/inbox-channels/messenger/login` | settings.manage_integrations | No body; `throttle:10,1`. **409** until the App ID (`inbox.messenger.app_id`, env `META_APP_ID`) and the Messenger app secret are set. Returns `{url, redirect_uri}`: `https://www.facebook.com/{v}/dialog/oauth?client_id&redirect_uri&state&response_type=code` plus `config_id` (Facebook Login for Business configuration, `inbox.messenger.login_config_id`, env `META_LOGIN_CONFIG_ID`) or, without one, `scope=pages_show_list,pages_manage_metadata,pages_messaging`. `state` is 48 random characters cached for 10 minutes against the staff member. `redirect_uri` = `{APP_URL}/admin/integrations/messenger` — add it to the app's *Valid OAuth Redirect URIs*. |
| `POST /settings/inbox-channels/messenger/login/finish` | settings.manage_integrations | `{code, state}` from the redirect. The state must be this staff member's, unused and < 10 min old (else **409**; one try uses it up). `GET /{v}/oauth/access_token?client_id&redirect_uri&client_secret&code`, then `grant_type=fb_exchange_token` (long-lived user token), then `GET /{v}/me/accounts?fields=id,name,access_token,tasks`. Returns `{session, pages: [{id, name, can_message}]}` — **no token**; the Page tokens sit encrypted in the cache for 10 minutes under `session`. `can_message` = the person has the MESSAGING or MANAGE task on the Page. **409** with Meta's own message when it refuses the code; **503** when it cannot be reached. |
| `POST /settings/inbox-channels/messenger/connect` | settings.manage_integrations | `{session, page_id}`. `POST /{v}/{page-id}/subscribed_apps` with the Page token and `subscribed_fields=messages,messaging_postbacks,message_deliveries,message_reads` **before** the transaction (rule 4); then saves `page_id`, `page_access_token` (encrypted), `page_name`, `connected_at`, `connected_by`, sets the driver to `messenger` and drops the old `last_check`. One `credential_changed` row, scope `inbox_messenger`, `via: facebook_login`, token as `"changed"`. **409**: session expired / someone else's / used, Page not shared, `can_message` false, or Meta did not confirm the subscription — nothing saved. Returns the settings shape. |
| `POST /settings/inbox-channels/{channel}/disconnect` | settings.manage_integrations | No body. Messenger: `DELETE /{v}/{page-id}/subscribed_apps` with the app token (`{app-id}|{app-secret}`), best effort, then removes the saved Page, token, name, connection stamp and last check. WhatsApp: removes the saved phone number id, WABA id, access token and last check — **never** deregisters the number (Meta allows 10 per 72 h, and it cannot be done on a number shared with the Business app). Both set the driver to `log` and keep the app secret, verify token and App ID. Values from env stay. Audited (`via: disconnect`, `unsubscribed: true|false|null`). Conversations stay. |

`GET /settings/inbox-channels` gains per channel: `connection {state: connected|reconnect|not_connected, reason, since}`, `activity {open, waiting, unread, oldest_waiting_at, last_inbound_at, last_inbound_from, last_event_at}` (`App\Domain\Inbox\Queries\InboxChannelActivity`, from the inbox tables), and for Messenger `page_name`, `connected_at`, `connected_by`, `app_id(+_source)`, `login_config_id(+_source)`, `login_ready`, `oauth_redirect_uri`. `PUT` accepts `messenger_app_id` and `messenger_login_config_id` (digits; absent = keep, blank = remove).

**Reconnect needed** (`connection.state = reconnect`): the last Test connection failed with `meta_190` (token invalid/expired) or `not_subscribed`, or a reply failed with `provider_error:190` after the last good test / connection. Test connection on Messenger now also reads `GET /{page-id}/subscribed_apps` when the App ID is known: our app missing → `not_subscribed` (Meta unsubscribes a Page after an hour of failed webhook deliveries — `docs/messenger-platform/webhooks`).

**Verified (Meta docs read 2026-11-20):** Standard Access works without App Review for people with a role on the app (`docs/graph-api/overview/access-levels`); `config_id` replaces `scope` in Facebook Login for Business, and the app must be a Business-type app (`docs/facebook-login/facebook-login-for-business`); long-lived user token ≈ 60 days, Page tokens from it have no expiry date (`docs/facebook-login/guides/access-tokens/get-long-lived`); `POST/DELETE /{page-id}/subscribed_apps` and its permissions (`docs/graph-api/reference/page/subscribed_apps`); error 190 and its subcodes (`docs/graph-api/guides/error-handling`); Graph v27.0.

**Not confirmed:** (1) whether messages from customers who have **no role** on the app reach the webhook before App Review — the Messenger overview says no review is needed for your own Page, the webhooks page says Advanced Access (App Review) is needed for non-role users; settle it with a test message from such an account (the Facebook screen says so) and plan for App Review + Business Verification as the fallback. (2) Whether the app must be published (Live) for its own Page. (3) That the manual dialog honours `config_id` exactly as the JS SDK does — `scope` is the fallback when no configuration id is saved. (4) The Meta menu names in the WhatsApp guide are from the docs, not a live dashboard.

## Instagram Direct (`instagram`, F7, 2026-11-29 — docs/_design/10-inbox-free-replies.md §13)

A fifth channel, additive everywhere a channel is listed (`channel` enums, `filter[channel]=instagram`, `channels.instagram` on the auto-reply, welcome and follow-up settings — optional on PUT, absent = keep, default **off**). Reached through the connected Facebook Page (Messenger API for Instagram): the Page token, Meta app secret and verify token are Messenger's. **UNVERIFIED**: no Instagram account, Page or Meta app exists; `log` driver by default (`INBOX_INSTAGRAM_DRIVER`), `verified: false` always.

| Endpoint | Permission | Notes |
|---|---|---|
| `GET /settings/inbox-channels` | settings.manage_integrations | Adds `instagram`: `{state: connected\|not_connected\|needs_facebook, account_id, username, connected_at, enabled, driver: log\|instagram, webhook_url, webhook_ready, send_ready, verified, last_check}`. |
| `PUT /settings/inbox-channels/instagram` | settings.manage_integrations | `{enabled: bool}` → driver `instagram`/`log`; 409 `conflict` without a connected Page or a saved Instagram account; `throttle:10,1`; audited `credential_changed` scope `inbox_instagram` when it changes. Returns the channel settings. |
| `POST /settings/inbox-channels/instagram/test` | settings.manage_integrations | `GET /{page-id}?fields=instagram_business_account{id,username}` with the Page token; `display_name` = `@username`; extra error codes `no_instagram_account`, `account_changed`. |
| `POST /settings/inbox-channels/messenger/login` | settings.manage_integrations | Optional body `{instagram: bool}` adds `instagram_basic,instagram_manage_messages,instagram_manage_comments,pages_read_engagement` to `scope` (`instagram_manage_comments` since 2026-12-18, for Instagram comments); the connect step then saves the Page's Instagram account. Disconnecting Messenger removes it. |
| `GET\|POST /api/v1/webhooks/inbox/instagram` | public, signed | Messenger's verify token / app secret. An `object: instagram` body posted to `/inbox/messenger` is also stored as Instagram (after the signature check). |

Messages: proactive in-window sends (follow-ups, and any message with `meta.messaging_type = UPDATE`, e.g. F9 broadcasts) go with `messaging_type: UPDATE` on Messenger and Instagram; replies stay `RESPONSE` (F0).

### Verified vs assumed — Instagram (Meta docs read 2026-11-29; F0 `docs/_research/meta-messaging-policy-2026.md`)

| Point | Status | Source |
|---|---|---|
| Webhook `object: instagram`, `entry[].messaging[]`, `message {mid, text, attachments[], is_echo, is_deleted, is_unsupported}`, `read {mid}`; fields `messages`, `messaging_seen`, … | Verified (docs) | developers.facebook.com/documentation/business-messaging/instagram-messaging/webhooks |
| Permissions `instagram_basic`, `instagram_manage_messages`, `pages_manage_metadata` (+ `pages_read_engagement`, `pages_show_list` per F0) | Verified (docs) | …/instagram-messaging/get-started; F0 Set B |
| Send `POST /{page-id}/messages`, `{recipient: {id: IGSID}, message: {text}}`, answer `{recipient_id, message_id}`, text ≤ 1,000 bytes UTF-8 | Verified (docs) | …/instagram-messaging/features/send-message |
| Sender actions `typing_on`, `typing_off`, `mark_seen`, one per request | Verified (docs; F0: since 2025-09-23) | …/instagram-messaging/features/sender-actions |
| HUMAN_AGENT on Instagram, 7 days, needs App Review + Business Verification | Verified (feature reference; F0) | docs/features-reference/human-agent |
| Signature header on Instagram webhooks = X-Hub-Signature-256 with the app secret | **Assumed** (not printed on the Instagram page; same app, same Graph webhooks) | — |
| Timestamps in milliseconds | **Assumed** (13-digit examples) | — |
| `GET /{page-id}?fields=instagram_business_account{id,username}` answers with the Page token alone | **Assumed** | docs/graph-api/reference/page |
| `messaging_type` (`RESPONSE` / `UPDATE`) accepted on Instagram sends; the exact string `UPDATE` | **Assumed** (Instagram samples omit it; F0 medium confidence on the string) | — |
| Page token as a Bearer header instead of `?access_token=` | **Assumed** (as Messenger) | — |
| Instagram events reach our app through the Page subscription (`subscribed_apps`) plus the app's Instagram webhook subscription | **Assumed** — set up in the Meta app dashboard; not automated | — |
| `config_id` (Login for Business) carries the Instagram permissions when set; `scope` ignored | **Assumed** | — |
| Splitting text over 1,000 bytes into several messages is acceptable | Our decision | — |

## Facebook comments (F6, 2026-11-29 — docs/_design/10-inbox-free-replies.md §13)

Comments under the Page's posts, answered, thanked, hidden or flagged by free rules (no AI). **UNVERIFIED**: no Page or Meta app exists; tested only against hand-authored fixtures (`tests/Feature/Inbox/fixtures/facebook-comment-*.json`, `tests/Feature/Inbox/CommentsTest.php`).

**Webhook:** the Page `feed` field on the Messenger webhook (`POST /api/v1/webhooks/inbox/messenger`). Same `X-Hub-Signature-256` check first (401, nothing written); then `entry[].changes[]` with `field: feed`, `value.item: comment` and `verb` `add` | `edited` (`edit`) | `remove` (`delete`) are recorded once per `comment_id`. Shape assumed:

```json
{"object":"page","entry":[{"id":"<page-id>","time":1764410400,"changes":[{"field":"feed","value":{
  "from":{"id":"<psid>","name":"Nusrat Jahan"},"post":{"id":"<page>_<post>","permalink_url":"https://…"},
  "message":"Delivery charge koto?","post_id":"<page>_<post>","comment_id":"<post>_<comment>",
  "parent_id":"<page>_<post>","created_time":1764410400,"item":"comment","verb":"add"}}]}]}
```

| Endpoint (`/api/v1/admin`) | Permission | Name | Notes |
|---|---|---|---|
| `GET /inbox/comments?filter[tab]=to_check\|needs_you\|complaints\|removed\|all` | inbox.view | `inbox.comments.index` | Cursor-paginated (`cursor`), newest first; default tab `to_check`. `meta.counts` per tab, `meta.can_act`, `meta.can_manage_rules`. Any other parameter or tab → 400. Each row: `post {id, caption, permalink, product {id,name}\|null, product_source}`, `is_reply`, `commenter_name` (null = Meta sent none), `message`, `commented_at`, `kind`, `status`, `outcome` (the chip), `saved_reply {id, shortcut}`, `public_reply {text, by, sent}`, `private_replied`, `is_hidden`, `phone_masked` (`017****5678` — never the full number, rule 20), `liked`, `removed`, `last_error`, `checked {by, at}`, `can_act`. |
| `POST /inbox/comments/{comment}/done` | inbox.reply | `inbox.comments.done` | Status `done` (a hidden or deleted one keeps its status); marks it looked at. |
| `POST /inbox/comments/{comment}/reply` `{text ≤ 1000}` | inbox.reply | `inbox.comments.reply` | `throttle:60,1`. Queued after commit; `answered` once Facebook confirms. 422 on a removed comment. |
| `POST /inbox/comments/{comment}/hide` · `/unhide` | inbox.reply | `inbox.comments.hide` · `.unhide` | Queued; status follows Facebook's answer. |
| `DELETE /inbox/comments/{comment}` | inbox.reply | `inbox.comments.destroy` | Removed from Facebook (queued); our row stays as `deleted`. |
| `PUT /inbox/comment-posts/{post}/product` `{product_id\|null}` | inbox.reply | `inbox.comment-posts.product` | "Fix product"; staff's choice wins over the caption. |
| `GET /inbox/comments/settings` | inbox.view | `inbox.comments.settings.show` | `{thank_praise, hide_phone, blocked_words[], blocked_action: hide\|delete, complaints: hide\|flag, like_comments, can_update}`. |
| `PUT /inbox/comments/settings` | inbox.manage_saved_replies | `inbox.comments.settings.update` | The whole card; ≤ 50 blocked words of ≤ 40 characters (blanks and repeats dropped). |

Saved replies (`POST`/`PUT /inbox/saved-replies`) also take `comment_enabled`, `comment_public_text` (≤ 500; blanks `{customer_name}`, `{post_product}`, `{post_link}` only — no price, rule 1) and `comment_variants` (≤ 10). Shared only; enabling needs a public line and triggers; omitted = kept. The resource returns all three.

**Graph calls** (`MessengerCommentsDriver`, queued after commit, Bearer Page token; `log` driver by default): `GET /{post-id}?fields=message,permalink_url`; `POST /{comment-id}/comments {message}`; `POST /{page-id}/messages {recipient: {comment_id}, message: {text}}`; `POST /{comment-id} {is_hidden}`; `DELETE /{comment-id}`; `POST /{comment-id}/likes`.

### Verified vs assumed (F0, `docs/_research/meta-messaging-policy-2026.md` §3, read 2026-11-29)

Verified in Meta's docs (high confidence per F0):
- `feed` value keys (`from`, `post_id`, `comment_id`, `parent_id`, `created_time`, `message`, `item`, `verb`) and the verb enum; the webhook needs `pages_manage_metadata` + `pages_show_list` and `subscribed_apps?subscribed_fields=feed`.
- Private reply: `POST /{page-id}/messages` with `recipient.comment_id`, `pages_messaging` + MESSAGING task; within 7 days of the comment; only one message to the commenter until they answer; 750 private replies per Page per hour.
- Public reply `POST /{comment-id}/comments` and like `POST /{comment-id}/likes` need `pages_manage_engagement` (+ MODERATE / CREATE_CONTENT task); a comment already liked cannot be liked again.

Medium confidence / assumed:
- Hide/unhide `POST /{comment-id} {is_hidden}` and `DELETE /{comment-id}`: the reference does not name the permission; the permission reference implies `pages_manage_engagement` / `pages_read_user_content`.
- "One private reply" per comment versus per person: UNVERIFIED — we refuse a second one to the same person within 7 days.
- `created_time` in Unix seconds; `parent_id` equal to `post_id` for a top-level comment.
- Whether `from` is left out without `pages_read_user_content` Advanced Access: UNVERIFIED — null is stored and shown as "Facebook user".
- `pages_read_user_engagement` appears only on Meta's comments guide — possibly a documentation error.
- Whether Meta penalises the same public sentence repeated: UNVERIFIED (F0 §3.5). We rotate wordings anyway; it costs nothing.
- The Bearer header for the Page token (as `MessengerDriver`).

**Not built yet:** the Facebook login (`MetaPageLogin`) still subscribes only Messenger fields and asks only `pages_show_list`, `pages_manage_metadata`, `pages_messaging` — `feed` and `pages_manage_engagement` / `pages_read_user_content` / `pages_read_engagement` must be added (and pass App Review) before a real comment can arrive or be answered.

### Instagram comments (owner decision 2026-12-18)

Comments on the Instagram professional account linked to the connected Page land in the same Comments inbox, with the same free rules, through the same "Continue with Facebook" connection (Instagram API with **Facebook Login**, Page token, `graph.facebook.com`). Instagram Login (`instagram_business_*`, `graph.instagram.com`) is deliberately not built. **UNVERIFIED**: no Instagram account, Page or Meta app exists; tested only against hand-authored fixtures (`tests/Feature/Inbox/fixtures/instagram-comment.json`, `tests/Feature/Inbox/InstagramCommentsTest.php`).

- **Webhook:** the app's Instagram webhook (`POST /api/v1/webhooks/inbox/instagram`, or the Messenger URL — an `object: instagram` body is stored as Instagram's after the signature check). Same `X-Hub-Signature-256` check first (401, nothing written). `entry[].changes[]` with `field: comments` is parsed by `InstagramCommentParser`; `live_comments` is ignored. Shape (Meta's Webhooks › Examples, Facebook Login for Business):

  ```json
  {"object":"instagram","entry":[{"id":"<ig-account-id>","time":1766052000,"changes":[{"field":"comments","value":{
    "from":{"id":"<igsid>","username":"nusrat.jahan"},"comment_id":"<comment-id>","parent_id":"<comment replied to>",
    "text":"Dam koto?","media":{"id":"<media-id>","media_product_type":"FEED"}}}]}]}
  ```

  The comment is stored once per comment id (`id` is read too — the Instagram Login form); the media id is the post's `external_id` with `platform = instagram`; `commenter_name` is the @username. A comment by the account itself (`from.id` = the entry id or the saved `inbox.instagram.account_id`) is ignored. Meta documents no edit or delete event for comments, so every change is an add.
- **Rules:** the same as Facebook, except **like is never queued** (Instagram has no endpoint to like a comment; a like reaching the driver is refused `unsupported_on_instagram`). Private replies keep the 7-day / one-per-person rule; the 750-per-hour cap counts Facebook and Instagram private replies together (conservative).
- **Graph calls** (`InstagramCommentsDriver`, picked per post by `CommentsDrivers`, queued after commit, Bearer Page token): `GET /{media-id}?fields=caption,permalink`; `POST /{ig-comment-id}/replies {message}`; `POST /{ig-account-id}/messages {recipient: {comment_id}, message: {text}}`; `POST /{ig-comment-id} {hide: true|false}`; `DELETE /{ig-comment-id}`. Active only when Messenger's driver is `messenger` **and** Instagram's driver is `instagram` with an account id saved; otherwise the `log` driver (nothing sent, the comment stays `to_check`).
- **List:** `GET /inbox/comments?filter[platform]=facebook|instagram` (absent = both); `meta.counts` are for that platform; any other value → 400. Each row and post carries `platform`.

**Go-live steps (owner, not automatable):**
1. App Dashboard › Webhooks › **Instagram** object: callback URL `https://<api>/api/v1/webhooks/inbox/instagram`, the Messenger verify token, and subscribe the **`comments`** field. Meta's setup page also says to `POST /{page-id}/subscribed_apps` with "the fields selected in the App Dashboard"; we do **not** add `comments` to the Page subscription (`MetaPageLogin::FIELDS`) because it is not a Page field and an unknown field could fail the whole connect — UNVERIFIED whether the Page subscription is needed for Instagram comments to arrive.
2. Reconnect with **Continue with Facebook** and tick "Also ask for Instagram permissions", so the Page token carries `instagram_manage_comments`. With a Facebook Login for Business `config_id`, the configuration must include it.
3. App Review: Advanced Access for `instagram_basic`, `instagram_manage_comments` and `instagram_manage_messages` (private replies).

#### Verified vs assumed — Instagram comments (Meta docs read 2026-12-18)

| Point | Status | Source |
|---|---|---|
| `comments` value keys `from{id,username}`, `comment_id`, `parent_id`, `text`, `media{id, media_product_type, …}` (Facebook Login); `id` instead of `comment_id` (Instagram Login) | Verified (docs) | instagram-platform/webhooks/examples |
| No edit/delete webhook event for comments | Verified (none documented) | webhooks/examples |
| `comments` field needs `instagram_basic`, `instagram_manage_comments`, `pages_manage_metadata`, `pages_read_engagement`, `pages_show_list`; Advanced Access | Verified (docs) | webhooks/fields, webhooks/setup |
| Reply `POST /{ig-comment-id}/replies {message}`; hide `POST /{ig-comment-id}` `hide=true\|false`; `DELETE /{ig-comment-id}` (media owner only); host `graph.facebook.com` | Verified (docs) | comment-moderation, IG Comment reference |
| No endpoint to like a comment | Verified (none documented; only `like_count`) | IG Comment reference |
| Private reply `POST /{ig-account-id}/messages {recipient:{comment_id}, message:{text}}`, within 7 days, one message until they answer | Verified (docs) | private-replies |
| `entry.id` is the Instagram account id; `entry.time` is Unix seconds (the value has no comment time) | Assumed | examples show placeholders only |
| `GET /{media-id}?fields=caption,permalink` | Assumed (IG Media fields, not re-read) | IG Media reference |
| Reply text length limit | UNVERIFIED — not documented; our 1,000-character cap applies | — |
| Whether `/{page-id}/subscribed_apps` must also list something for Instagram comments | UNVERIFIED | webhooks/setup is ambiguous |
| Whether the shared 750/hour private-reply rate applies to Instagram | UNVERIFIED — counted together, conservative | — |
| Bearer header for the Page token | Assumed (as every other Meta driver) | — |

## Customers' files and one-off files (F1c, 2026-11-29)

Decisions, download safety and UNVERIFIED items: docs/_design/10-inbox-free-replies.md §20.

| Endpoint | Permission | Notes |
|---|---|---|
| `GET /inbox/inbound-media/{inboundMedia}` | inbox.view | A customer's file from our private disk. Raster photos, video and sound (by content) inline; everything else, SVG and HTML included, an `application/octet-stream` download. Always `nosniff`, `private, no-store`, `sandbox` CSP. Range on a local disk. 404 until stored. |
| `POST /inbox/conversations/{conversation}/files` | inbox.reply | `{inbox_media_file_id, body?}` → 202 `{data: InboxMessage[]}`: the text (if any), then the file. 409, nothing queued: the channel cannot send the format, the file is gone, or the window closed. 422: unknown file. Upload first with `POST /inbox/saved-replies/media-files`. |

- `InboxMessage` gains (additive) `caption` (the words under a customer's photo, video or document; never in `body`) and `inbound_media[] {id, show, type, status: pending|stored|failed, failure, url, name, size_bytes}`. `show` (image, video, audio, file) is how it may be shown, by its real content. `url` is set once stored; the provider's link is never returned. `failure`: `gone`, `too_large`, `not_configured`, `refused`, `transport`, `expired`.
- `attachment` may now also be a one-off composer photo (`meta.attachment {type: image, file_id}`).
- `toymart:inbox:prune-media` (daily) deletes uploads that no saved reply and no chat message uses after `inbox.media.orphan_grace_hours` (24).
- Customers' files are kept 90 days from when we received them, then deleted by `toymart:inbox:expire-inbound-media` (daily); the row becomes `failed` with `failure: expired`.
