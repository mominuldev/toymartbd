# Inbox free replies (AiPraktor-style) — analysis and roadmap

**Status:** analysis and plan, 2026-11-29. **F1 (saved replies + `/` picker) and F2 (free automatic answers) built 2026-11-29** — see §7 and §8. Phase 10. Extends `09-inbox-ai-auto-reply.md` (the AI layer); this doc is about the layer **before** the AI, which answers without calling an LLM.

**Source:** aipraktor.com, signed in to a test business (Mudho Store) with Playwright on 2026-11-29. Read-only: forms were opened, never saved.

**Limits of what was seen:** the test page has **no Facebook page connected and no conversations**. Everything below comes from the settings screens and their own explanatory copy, not from watching live traffic. The real matching quality, latency and edge cases are **unverified**.

---

## 1. Correcting the premise: AiPraktor is not a free chatbot

AiPraktor bills **pay-as-you-go AI credit** ("No monthly fee — you only pay for what your assistant does", Billing). The AI that answers most messages costs credit. Even the two composer helpers ("Suggest the fitting reply", "Adapt with AI") spend a little credit.

What **is** free is a rule layer that runs **before** the AI and sends a stored answer with no AI call:

| Free feature | What it does |
|---|---|
| **Saved reply · Answer automatically** | Each saved reply has a list of "When a customer writes…" lines. A message that matches one of them, ignoring spacing, punctuation and Bangla vs English digits, gets the reply by itself — "no AI, no cost". |
| **Word rules** | `delivery + charge`: a **short** message containing all those words matches ("ঢাকার বাইরে delivery charge কত?"). A long message that also asks something else does not. |
| **Welcome message** | Sent automatically on a customer's first message, or when they return after a quiet gap (N days/hours). It can differ for new and returning customers, and is switched on per channel (Messenger & Instagram, WhatsApp). |
| **Comment answer before the AI** | A comment matching a saved reply's lines gets a short public reply under it, plus the first message privately, with the post's product buttons. |
| **Blessing comments** | "Mashallah", "আমিন", ❤️ get a fixed short thank-you ("আমিন 🤲", "ধন্যবাদ ❤️"). No AI and no private message. |
| **Comment hygiene rules** | Blocked words (up to 50) → hide or delete. A phone number in a comment → hide it and save the number to the lead. Like every normal comment. |

A message that is "close but different" goes to the paid AI, which "also learns this reply".

**So the thing to copy is the rule layer, not "a free AI".** We can make it completely free, because our own AI layer is optional and capped.

> **What "free" means here (corrected after F0, 2026-11-29):** no AI call and no AI cost. Messages are not free on every channel: since 2026-10-01 WhatsApp bills every non-template message beyond 1,000 per number per month — saved replies, welcomes, follow-ups and broadcasts included (docs/_research/meta-messaging-policy-2026.md). Messenger and Instagram have no per-message charge.

## 2. AiPraktor feature map (as seen 2026-11-29)

| Area | What it has |
|---|---|
| **Inbox** | Views: Waiting (longest wait first), Unread, Open, Done; channel filter. Keyboard: ↑/↓ move, Enter open, E done, / search. Customer details beside the chat. Browser push when the AI hands a chat over, even with the app closed. |
| **Saved replies** | Each has a name, a `/` shortcut, a folder, and team or personal ownership. It can hold several messages, each text, photo, video, products or audio, plus a **recorded voice note**. **Blanks** are filled per customer from records: customer name, "sir/ma'am", latest order (number, total, delivery charge, COD amount, status, tracking link, bill link), business name, delivery charge inside/outside Dhaka, how to pay, phone, address, hours, product price and name. There is a live preview, archive, "keep at top", and "AI builds your automatic replies from past chats" (a list you confirm first). |
| **Comments** | Lists: To check, All, Needs you, Unanswered, Complaints, Removed. Rules: junk → delete or hide; unsure → hide and ask; attacks on the business → hide, never answer; complaints → hide for a human, or answer and flag; blessings → free thank-you; prices in public replies on/off; phone → hide and save; auto-like; blocked words; block a person. Public reply variants, so Facebook doesn't see the same sentence repeated. |
| **Follow-ups** | Each customer is judged 3 h after their last message as **hot** (asked about a product plus delivery, address or quantity) or **warm** (asked only about the product or its price). Hot customers get reminders at 3 h and 20 h, warm at 20 h, at most 2 per visit and always inside Meta's 24 h window. Skipped when a person owns the chat, the customer already ordered, or said no; the reason is shown. An optional time-limited discount on the last reminder, which the AI honours. Stats for sent, replied and ordered-after. |
| **Broadcasts** | Audience: people who messaged in the last 1–23 h (Meta's limit), by channel, hot/warm interest and bought-before, skipping anyone broadcast to recently. Format: text, quick replies, buttons, product card or carousel, discount card or photo. An offer kind that the AI honours until it expires. Test to your own phone first, then send now or schedule. |
| **Posts** | Each commented post is read once to learn which product each photo shows. A product name or code in the caption identifies it for free; otherwise AI image matching uses credit. A "Fix" picker corrects it. |
| **Products · Delivery · Business** | The catalogue the AI sells from (hide a product from the AI; each product is indexed on AI credit). Delivery: one charge inside Dhaka and one outside, days, cut-off hour, closed days. Business facts: hours, phone, payment, tone. These feed the AI and the blanks. |
| **Knowledge** | Documents the AI looks things up in, with a test-question box. |
| **Agent Desk** | Instruction blocks (about the shop, delivery, voice, exact words, anything else). Test as a customer (text, photo, voice), publish, roll back. "Learned from inbox" when someone presses thumbs-down on an AI reply. A list of questions the AI didn't know. |
| **Website chat** | Widget with live chat and a **voice call**, answered by the same assistant. |
| **Orders · Tickets · Call desk** | An order book with chat-sourced orders. Tickets routed to departments with deadlines. An outbound call list (10:00–21:00 Dhaka). |
| **Analytics** | People who wrote, orders from chat, AI spend, cost per customer, % handled by AI. |
| **Channels** | Facebook page via one sign-in; Instagram through the linked page. |

## 3. Gap analysis against our inbox

Our state is from the working tree of `phase-10/inbox-ai-auto-reply` on 2026-11-29, including uncommitted work.

| Capability | AiPraktor | Us | Gap |
|---|---|---|---|
| Messenger, WhatsApp | ✓ | ✓ drivers built, **unverified against live Meta** (`config/inbox.php`) | — |
| Instagram DM | ✓ | ✗ | **Build** (F7) |
| Website live chat | ✓ + voice call | ✓ widget, presence, typing, order tracking | Voice: skip |
| 24 h window handling | ✓ | ✓ `ReplyWindow`, HUMAN_AGENT, WhatsApp templates | — |
| **User-defined saved replies** | ✓ | ✗ only 2 fixed quick actions (`SendQuickReply`) | **Build** (F1) |
| `/` shortcut in composer | ✓ | ✗ (`Thread.tsx` notes it was left out) | **Build** (F1) |
| Blanks filled from records | ✓ | ✗ (the AI uses `ShopFacts`, but nothing for staff) | **Build** (F1) |
| **Free exact-match auto-send** | ✓ | ✗ | **Build** (F2) — the core ask |
| **Free word-rule match** | ✓ | ✗ (`KnowledgeBase` keyword scoring only feeds the LLM) | **Build** (F2) |
| **Welcome message** (Meta channels) | ✓ | ✗ live-chat greeting only | **Build** (F3) |
| Suggest fitting saved reply | ✓ (paid) | ✗ | **Build free** (F4), keyword overlap |
| Learn triggers from past chats | ✓ (paid AI) | ✗ | **Build free** (F4), unanswered-question list |
| AI auto-reply + handover | ✓ | ✓ stage 1 (`AutoReplyGate`, `HandoverReason`, `FigureGuard`) | Ours is stricter on money |
| AI draft / adapt | ✓ | ✓ `DraftInboxReply` (can't rewrite typed text) | Small |
| Inbox views Waiting/Unread/Open/Done | ✓ | Waiting (longest first) / Unread / Mine / Open / Done; "Not a customer" | **Built** (F5) |
| Keyboard navigation | ✓ | J/K ↑↓ Enter E U R / Esc ? (`features/inbox/Shortcuts.tsx`) | **Built** (F5) |
| Live updates | ✓ | ✓ Reverb | — |
| Push notification on handover | ✓ | ✗ | Later (F10) |
| **FB comment auto-reply + moderation** | ✓ | ✗ | **Build** (F6) — big win for BD F-commerce |
| Follow-ups inside 24 h | ✓ | ✗ (retargeting exists, but SMS / WA template / email only) | **Build** (F8) |
| Broadcast to recent chatters | ✓ | ✗ | **Build** (F9) on the retargeting engine |
| Product card / carousel messages | ✓ | ✗ (text link only) | With F1 / F9 |
| Voice-note replies | ✓ | ✓ photos, videos, voice notes (upload or record) | **Built** (F1b, §19) |
| Knowledge base | ✓ documents | ✓ entries (title, keywords, body) | Document upload: later |
| Agent instructions publish/rollback, learn from 👎 | ✓ | Custom instructions only | Later |
| Inbox analytics | ✓ | 7-day auto-reply stats | **Extend** (F10) |
| Tickets, call desk | ✓ | ✗ | Out of scope for now |
| Order book, courier, COD, risk, P&L | Basic | **Far deeper** (ledger, risk, couriers, POS) | Our advantage |

**Where we are already ahead:**
- Money figures in the AI are server-built and `FigureGuard`-checked (rule 1).
- Risk is held, never auto-cancelled.
- Real courier and ledger integration.
- Live chat already ships.
- AI spend has a hard monthly cap.

## 4. Design of our free reply layer

### 4.1 Order of evaluation for an inbound customer text

```
CustomerMessageReceived
  └─ ReplyGate (shared with AI): window open · not handed over · no staff pause · channel on · loop guard
       ├─ 1. Welcome     first message, or quiet ≥ N → send welcome (does NOT count as answered)
       ├─ 2. Free match  exact line → word rule → send saved reply (counts as answered, auto_source = rule)
       ├─ 3. AI          only if auto-reply on AND under the monthly cap
       └─ 4. Human       stays in Waiting
```

Step 2 costs nothing and never calls a provider. With the AI switched off, steps 1, 2 and 4 are a **complete, zero-token chatbot**. This is what the owner asked for.

### 4.2 Matching without an LLM

**Normaliser**: one pure function, unit-tested with Bangla and English fixtures (rule 34):
- Unicode NFC; strip ZWJ and ZWNJ (Bangla keyboards differ).
- Lower-case; Bangla digits → Western (consistent with rule 36).
- Remove punctuation, emoji and whitespace for the exact key.
- Collapse runs of the same letter ("kotoooo" → "koto").

**Exact match:**
- Each trigger line is stored with its normalised form in an indexed column.
- A lookup is one `WHERE normalized = ?`: O(1), no scanning.

**Word rules:**
- `delivery + charge` stores a token set.
- It matches only when the message has ≤ 8 tokens (configurable) **and** contains every token.
- A token matches by prefix, so the Bangla suffixes কত / কতো, দাম / দামটা still hit; `KnowledgeBase` already handles the Bangla suffix.
- When several rules match, the most tokens wins, then a pinned reply, then the newest.

**Synonyms (phase 2):**
- A small owner-editable table, e.g. `dam = daam = দাম = price`.
- It is applied to tokens before word rules.
- It covers Banglish without an AI.

**Bursts:**
- Reuse the 8 s debounce from 09.
- Every message in the burst must match, or be filler ("hi", "?", "ok").
- Otherwise the whole burst goes to step 3/4, so a customer is **never half-answered**.

**Repeats:**
- The same saved reply to the same conversation at most once in 10 min.
- After that, hand over (the existing loop guard covers it).

### 4.3 Blanks: resolved server-side only (rule 1)

The admin composer and the auto-sender both call one server resolver, `SavedReplyRenderer`. The client never fills a blank. The blanks are an allowlist (`ReplyBlank`); a body naming anything else is refused.

| Blank (built in F1) | Source | Rule |
|---|---|---|
| `{customer_name}` | Linked customer's name when the link is verified, else the chat's contact name | First word only. Live chat and the web form never use the matched customer's name (audit FU-X1) |
| `{store_name}`, `{hotline}` | Settings › Store › Business | Hotline only once it is a real one (`StoreHotline::confirmed`) |
| `{delivery_inside_dhaka}`, `{delivery_dhaka_suburb}`, `{delivery_outside_dhaka}`, `{free_delivery_over}` | The published rate card (`DeliveryChargeResolver::publishedRates`) | The storefront's own figures; no rate card → unfilled |
| `{order_number}`, `{order_status}`, `{tracking_link}` | Latest order of the conversation's linked customer | The same order the tracking-link quick action may share; the tracking page still asks for the phone digits (rule 22). No linked customer (most Messenger chats) → unfilled. **Live chat and the web form → always unfilled** (audit FU-X1, 2026-12-21): their customer is matched from a phone the visitor typed, so an auto-answer naming an order would tell a stranger someone else's order. `Conversation::hasVerifiedCustomer()` — WhatsApp, or Messenger/Instagram linked by staff |

**No product price blank.** What a customer pays depends on variant and promotions, which only the storefront resolves; the existing product-card quick action quotes no price for the same reason (rule 1). A product is sent as a **product card message** (name + link). Order total / COD due, how to pay, address and hours are left for later; they need their own sources checked first.

The shop blanks reach the Inbox domain through a contract (`Inbox\Contracts\ReplyShopFacts`, implemented by `Http\Inbox\SettingsReplyShopFacts`), because Inbox may not import Fulfilment, Invoicing or Notification (deptrac).

**If any blank cannot be resolved, the auto-send (F2) is skipped and the message goes on to the AI or a human.** A reply with a hole in it is never sent: in F1 the send endpoint refuses a text still holding a `{blank}` (422), and a product no longer on the store (409), before anything is queued.

### 4.4 Data (one concern per migration)

| Table | Columns |
|---|---|
| `saved_replies` (**F1, built**) | `name`, `shortcut` (unique), `folder`, `owner_user_id` (null = shared), `use_count`, `last_used_at`, `archived_at`, `created_by`, `updated_by`. Later: `auto_send` (F2), `comment_enabled`, `comment_public_text` (F6) |
| `saved_reply_messages` (**F1, built**) | `saved_reply_id`, `position`, `kind` (`text` / `product`), `body`, `product_id`. **F1b, built:** `image` (`media_id`, media library) / `video` / `audio` (`inbox_media_file_id`, table `inbox_media_files`) — §19 |
| `saved_reply_triggers` | `saved_reply_id`, `kind` (`exact` / `words`), `raw`, `normalized` (indexed; unique for `exact`) |
| `saved_reply_comment_variants` | public-reply rotations |
| `conversation_messages` (add columns) | `auto_source` (`welcome` / `rule` / `ai`), `saved_reply_id`, `match_kind` |
| `inbox_unmatched_questions` | rebuildable projection: `normalized`, `sample`, `count`, `last_seen_at` |

**Settings:**
- `SettingGroup::InboxWelcome`: per channel, new and returning reply ids, `quiet_after_hours`.
- Word-rule token limit.

**Permissions:**
- `inbox.manage_saved_replies` (built): shared replies and, from F2, auto triggers. Default: owner (super admin) and manager.
- A private reply is its owner's, written with `inbox.reply`. Nobody else sees it.

Saved replies record `created_by` / `updated_by`. They are **not** written to `audit_sensitive`, which holds price, cost, refund, role and credential changes only (the knowledge base is not audited either). Every endpoint has its 403 role test (rule 21).

## 5. Development roadmap

Estimates are dev-days for one developer, including tests. Each feature gets a Figma pass first, as in 09.

| # | Feature | Days | Depends on | Notes |
|---|---|---|---|---|
| **F0** | Verify Meta policy | 0.5 | — | Promotional content inside the 24 h window (broadcasts, follow-ups); comment private-reply limits; `pages_manage_engagement` / `pages_read_user_content` / Instagram permissions and App Review. All **unverified** today. |
| **F1** | Saved replies + `/` composer | 3 | — | Tables, CRUD screen, folders, shared/personal, blanks resolver, preview, `/` picker in `Thread.tsx`, product-card message kind. |
| F1b | Media and voice notes in replies | 1.5 | F1 | Media library reuse; audio upload; record in browser. |
| **F2** | Free auto-answer engine | 3 | F1 | Normaliser, exact and word rules, burst handling, ordering before the AI, `auto_source`, a "would this match?" tester in settings. **Works with the AI off.** |
| **F3** | Welcome message | 1.5 | F1 | New and returning, quiet gap, per channel. Skipped when staff own the chat, for "not a customer", or with an order in progress. Not counted as an answer. |
| **F4** | Free learning loop | 2 | F2 | "Questions nobody auto-answered" list with one-click *add as trigger*. When staff send a saved reply via `/`, offer the customer's previous line as a new trigger. Composer suggestions by keyword overlap (no AI). |
| **F5** | Inbox views + keyboard | 2 | — | Waiting (longest first) / Unread / Open / Done; ↑ ↓ Enter E / shortcuts; filters. |
| **F6** | Facebook comments | 6 | F0, F2, Meta App Review | `feed` webhook, comments model, rule-matched public + private reply, blessing thank-you, blocked words, phone → hide and save, complaints queue, Comments screen. **Post → product link** so `{post_price}` / `{post_product}` work: read the SKU or slug from the post caption (free), with a manual "Fix" picker. No image recognition. |
| **F7** | Instagram DM + comments | 3 | F0, F6 | New driver on the same page token. |
| **F8** | Follow-ups inside 24 h | 3 | F2 | Hot/warm from **rules**, not AI: product card sent + delivery or address asked = hot. Reminders at 3 h and 20 h, skip reasons shown. An optional offer is a **real server coupon**, never a promise in text (rule 1). |
| **F9** | Broadcast to recent chatters | 3 | F0, F1 | A new audience "messaged within ≤ 23 h" and a Messenger/Instagram channel on the existing retargeting engine (test send, schedule, frequency cap already exist). |
| **F10** | Inbox analytics + push | 2 | F2 | Share answered free / AI / human, AI spend saved, orders from chat, first-reply time; web push on handover. |
| | **Total** | **≈ 31** | | F1–F5 (≈ 12 days) give a complete zero-token chatbot. |

**Suggested order:**
1. F1 → F2 → F3 → F5 → F4. These need no Meta account and can be tested now with the `log` driver and fixtures.
2. F0 runs alongside.
3. F6, F7 and F9 wait for the Meta app and App Review.

**Not recommended now:**
- **Tickets and Call desk:** a separate product; the order and risk flows cover the urgent cases.
- **Voice calls on the website:** cost and infrastructure.
- **Agent-desk publish/rollback:** worth doing after the free layer, as a 09 stage 3.

## 6. Acceptance tests for the zero-token claim

- With the AI provider **unset**: a matching Bangla message, an English message, a Banglish message and a Bangla-digit message each get their saved reply. Assert **zero** `ai_requests` rows.
- An unmatched message stays in Waiting and records an unmatched question. No AI call.
- A burst of one matched and one unmatched message: nothing is auto-sent.
- An unresolvable blank (Messenger + `{order_status}`): not sent.
- An out-of-stock product blank: not sent.
- Staff owns the chat, or a staff pause is active: nothing auto-sent, including the welcome.
- Outside the 24 h window: nothing auto-sent; no HUMAN_AGENT tag, no template.
- Role matrix: 403 for roles without `inbox.saved_replies.manage` on shared replies.

## 7. Built — F1 saved replies (2026-11-29)

**Figma** (admin file `PWZp5VzEgEEf5N2Y38lGIh`, page 07, section `08 · Inbox — Saved replies (2026-11-29)` `727:62725`, right of the Live chat section). Clones of approved frames, so components, tokens and text styles stay linked:

| Frame | Id | Based on |
|---|---|---|
| B · 48 Saved replies · List | `727:62727` | B · 45 `678:53072` |
| B · 48 Saved replies · Editor (drawer) | `730:63564` | the list, plus a drawer and the "Add a blank" menu |
| B · 49 Inbox · Saved reply picker (/) | `727:62921` | B · 47 `681:54662`; the composer's "Quick replies" became "Saved replies" |

**Backend:**
- Migrations `2026_12_21_100000` (`saved_replies`), `2026_12_21_100100` (`saved_reply_messages`).
- Inbox domain: models `SavedReply`, `SavedReplyMessage`; enums `ReplyBlank`, `SavedReplyMessageKind`; `SavedReplyRenderer`; `SavedReplyList`; actions `SaveSavedReply`, `ArchiveSavedReply`, `RestoreSavedReply`, `SendSavedReply`; contract `ReplyShopFacts`.
- `SendSavedReply` sends the composer text through `SendReply` (window rule, AI pause, queue after commit) and each product card through `SendQuickReply`. No outer transaction (rule 4).
- Permission `inbox.manage_saved_replies`; `SavedReplyPolicy`.
- API: `docs/api/inbox.md` › Saved replies.
- Tests: `tests/Feature/Inbox/SavedRepliesTest.php` (15: role matrix, writing, privacy, picker filling, sending and refusals).

**Admin:**
- `/inbox/saved-replies` (and `/archived`): `features/inbox/savedReplies/SavedRepliesPage.tsx`, editor drawer `SavedReplyEditor.tsx`.
- Composer: `/word` opens `SavedReplyPicker.tsx` (↑ ↓ Enter Esc, combobox semantics); a "Saved replies" button in the composer and a ⚡ link in the Inbox header.
- Tests: `savedReplies.test.tsx` (6), E2E `e2e/admin/saved-replies.spec.ts`.

**Not in F1:** media and voice notes (F1b — built, §19), auto-send triggers (F2), welcome (F3).

## 8. Built — F2 free automatic answers (2026-11-29)

**Figma** (same section `727:62725`, widened):

| Frame | Id |
|---|---|
| B · 48 Saved replies · Editor · Answer automatically (F2) | `734:63903` (the card is `734:64323`) |
| B · 48 Saved replies · List · Auto + test (F2) | `734:64486` (the tester is `734:64874`) |
| B · 49 Inbox · Answered free by a saved reply (F2 detail) | `735:64549` |

**How it runs:**
- There is one debounced job per customer burst: the existing `AutoReplyToConversation`.
  - It now tries `Inbox\Actions\AnswerWithSavedReply` first, and asks the AI only when that returns false.
  - Ordering lives in one job, so the free answer and the AI cannot race.
- `ScheduleAutoReply` queues the job when the AI is on for the channel **or** any reply answers by itself. Free answers therefore work with the AI off and never touch the AI's spend cap.

**Matching** (`Inbox\Support\ReplyText`, `Inbox\Services\SavedReplyMatcher`):
- Exact lines go through one indexed lookup on the normalised key.
- Word rules apply only to a message of 8 words or fewer, and match on word prefixes (Bangla suffixes).
- When several rules match, the one with the most words wins, then the most-used reply.
- Lines are unique per kind, across all replies (`saved_reply_triggers` unique `kind` + `normalized`).

**Guards** (`Inbox\Services\FreeReplyGate`, `AnswerWithSavedReply`):
- The reply state must be `open`.
- The chat's automatic replies must not be off, handed over or paused after a staff reply.
- The hourly limit of 20 counts AI and free answers together.
- Every message of the burst must match or be filler. An attachment means no answer.
- Every blank must fill and every product must still be on the store.
- The same reply is not repeated in the same chat within 10 minutes.
- At most 2 replies per burst.

**Sending:**
- Messages carry `meta.author = auto` (`saved_reply_id`, `shortcut`, `match`, `trigger`, `auto_for`).
- They are written under the conversation lock, idempotent on the customer message, and sent after the shared typing delay (`Inbox\Support\TypingDelay`).
- `SendInboxMessage` withdraws one that staff or the customer overtook (`FreeReplyGate::stillAllowed`), and clears Needs human once it is sent.
- The admin shows `author: auto`: a green bubble with "⚡ Saved reply /x · sent automatically · free" and what matched.

**Decision recorded here:** the per-chat AI switch ("Turn off") also stops free answers in that chat. It is the chat's automatic-replies switch.

**API:**
- Save takes `auto_send` (shared only) and `triggers {exact[], words[]}`.
- `POST /inbox/saved-replies/match` is the "would a customer get a free answer?" tester.
- Messages carry `author: auto` and `auto {…}`.
- Details: `docs/api/inbox.md` › Saved replies.

**Tests:**
- `tests/Feature/Inbox/FreeRepliesTest.php` (17): normalising, word rules, writing triggers and conflicts, the tester, answering with the AI off, answering before the AI (the AI is never asked), bursts, product cards, unfilled blanks, every gate, idempotency and the 10-minute repeat guard, withdrawal on a staff reply, the thread resource.
- Vitest: 4 more in `savedReplies.test.tsx`.
- E2E: `saved-replies.spec.ts` › F2. It switches a reply on in the UI, tests a message, ingests a WhatsApp message and sees the free answer in the thread.

**Not yet:**
- F4: synonyms, and the "questions nobody answered" list.
- F10: per-channel switches and inbox stats on free vs AI vs human answers.

## 9. Built — F3 welcome message (2026-11-29)

A shop-wide welcome: when a customer writes on WhatsApp or Messenger for the first time, or comes back after a quiet gap, a chosen **shared** saved reply goes out by itself, free (no AI), before the normal answer. **It is not an answer.**

**Settings** (`Inbox\Services\WelcomeSettings`, one `settings` row `inbox.welcome`, group `notification` like the other inbox settings — not a new `SettingGroup::InboxWelcome` as §4.4 sketched, since one row needs no group of its own):
- `enabled` (default off), `new_reply_id`, `returning_reply_id` (null = the new-customer reply), `quiet_hours` (24–2160, default 168 = a week), `channels {whatsapp, messenger}` (default both on).
- One welcome for both channels, not one per channel as §4.4 sketched: the channel switches decide where it goes.
- Live chat is excluded: it has its own greeting (Integrations › Live chat).
- Read with inbox.view, written with inbox.manage_saved_replies (`GET`/`PUT /inbox/welcome`). Not audited, like saved replies.

**How it runs:**
- `Inbox\Listeners\WelcomeCustomer` listens to `CustomerMessageReceived` next to `ScheduleAutoReply`. It is queued at once on the inbox queue (only while the welcome is on for the channel) and runs `Inbox\Actions\SendWelcome`.
- The welcome is queued with the shared typing delay (`TypingDelay`, 4–15 s), so it lands before the debounced answer (`AutoReplyToConversation`, 8 s debounce, plus its own typing delay).

**It is sent only when all of these hold:**
1. The welcome is on, a new-customer reply is chosen, and the channel is WhatsApp or Messenger with its switch on.
2. `FreeReplyGate::stillAllowed`: reply state `open`; the chat's automatic replies not off, not handed over, not paused after a staff reply.
3. No staff member is assigned to the chat (`assigned_to` null).
4. Nothing came after the message: no newer customer message, nothing by staff (a reply, a note, a hand-back line). A hand-back re-raises the event for an old message; that is not a first contact.
5. **New:** this is the conversation's first customer message ever. **Returning:** the last text/template message either way before it is older than `quiet_hours`, **and** the linked customer has no order still on its way (`pending`, `on_hold`, `confirmed`, `processing`, `ready_to_ship`, `shipped`) — they are mid-order, so the answer matters, not a "welcome back". A customer who is not linked (most Messenger chats) has no orders to check.
6. The reply (`returning_reply_id ?? new_reply_id`) exists, is shared, is not archived, and renders ready through `SavedReplyRenderer` (every blank filled, every product still on the store).
7. No welcome was written for this message yet. This is idempotent on `meta.welcome_for` under the conversation's row lock, and re-checked there with rules 2–4.

**Messages:** `direction out`, `kind text`, `delivery_status queued`, no sender. `meta = {author: welcome, welcome_for, saved_reply_id, shortcut, returning}`; a product card also carries `card`. The reply's `use_count`/`last_used_at` go up.

**Not an answer:**
- `SendInboxMessage` treats `author: welcome` like the AI's holding line. When it is due, it is withdrawn (deleted) if the window is no longer `open` or a person replied after it. Once sent it becomes the thread's last message, but Needs human stays as it was.
- The free answer's burst (`AnswerWithSavedReply::burst`) looks past a welcome. Otherwise a customer's first message, which precedes the welcome, would drop out of the burst. Tested.
- The hourly automatic-reply limit (`FreeReplyGate::overHourlyLimit`, `meta.author` ai|auto) does not count welcomes.
- `QueueAiReply::superseded` only counts customer messages and staff messages, so a welcome never supersedes the answer.
- The AI's prompt history (`InboxReplyContext`) includes outbound messages, so the AI sees the welcome as a shop line. Its prompt already says to greet "at most once in a conversation", so no change was made. Watch for a double greeting in the AI test screen once F3 is live.

**Archiving the welcome reply** is allowed. The stored id stays, and the welcome simply skips until another reply is chosen. Saving the settings again with an archived or private reply is a 422.

**API:** `docs/api/inbox.md` › Saved replies (`GET`/`PUT /inbox/welcome`; messages carry `author: welcome` and `welcome {saved_reply_id, shortcut, returning}`).

**Tests:** `tests/Feature/Inbox/WelcomeTest.php` (16). It covers:
- settings, validation and the role matrix for both routes;
- the listener queued only while the welcome is on;
- a first message welcomed, then the free answer still answering the burst;
- returning after the gap (and falling back to the new-customer reply), and no welcome within the gap or on a second message;
- every skip: off, channel off, live chat, assigned, switched off, paused, handed over, window closed, order on its way, unfilled blank, product off the store, archived;
- product cards, idempotency, Needs human left on and the hourly limit untouched, withdrawal on a staff reply, and the thread resource.

**Not yet:** per-channel replies. (The "not a customer" skip is built: F5, `Conversation::isNotCustomer()`.)

## 10. Built — F4 free learning loop (2026-11-29)

No AI anywhere: the shop teaches its saved replies from what customers actually ask.

**Questions nobody answered for free** (`inbox_unanswered_questions`, migration `2026_12_22_100000`, model `UnansweredQuestion`) — the `inbox_unmatched_questions` sketched in §4.4, renamed:
- A rebuildable projection, one row per `ReplyText::key`: `sample` (latest wording, ≤ 500), `count`, `first_seen_at`, `last_seen_at`, `last_conversation_id`, `last_message_id`, `dismissed_at`, `count_at_dismiss`.
- Recorded by `AnswerWithSavedReply` only when the matcher could not answer the burst — never for a gate, window or attachment skip. Each unmatched, non-filler message of ≤ 12 words (`TeachableText`) is upserted atomically by `RecordUnansweredQuestions`, outside the answer's transaction; it catches and logs (no message text) and never throws into the answer path. `last_message_id` keeps a burst read again (the customer adds a line) from counting its earlier messages twice.
- A dismissed question comes back when its count reaches `count_at_dismiss + 3`.
- `php artisan inbox:rebuild-unanswered` rebuilds it from the last 30 days of inbound text (web form excluded) against today's replies, keeping dismissals. It cannot know which chats were paused at the time, so it counts a little more than live recording.
- Live recording only runs when the debounced job runs, i.e. the AI is on or some reply answers by itself (`ScheduleAutoReply`). With neither, run the rebuild.

**Teaching** (`AddSavedReplyTrigger`, checks in `TriggerLines` — the editor's rules: shared, not archived, not filler-only, not another reply's line, at most 30 lines; re-checked under the reply's row lock):
- Saved replies page: the card under the tester, "Add to a reply…" + "Add as a line" (the question is dismissed) or dismiss.
- Composer: after a saved-reply send, `meta.teach` on the send response offers "⚡ Answer “…” with /x by itself next time?" when the reply is shared, the viewer manages shared replies and the customer's latest text is a new teachable line. "Add as a line" adds it; switching on "Answer automatically" stays in the editor.

**Suggestions** (`SavedReplySuggestions`): with an empty composer, up to 3 chips — replies the viewer may send ranked by the words their name, lines and text share with the customer's latest burst (since our last reply, welcomes ignored); prefix match either way so Bangla suffixes meet; ties → most used. Picking one is the `/` picker's pick.

**API:** `docs/api/inbox.md` › Saved replies. **Tests:** `tests/Feature/Inbox/LearningTest.php` (16, role matrix included); Vitest `savedReplies/learning.test.tsx` (8).

**Not yet:** synonyms (§4.2 phase 2).

## 11. Built — F8 follow-ups inside the 24-hour window (2026-11-29)

Automatic reminders to customers who asked and went quiet, sent free (a shared saved reply, no AI) inside Meta's 24-hour window. Judged by **rules**, never by an LLM.

**Settings** (`Inbox\Services\FollowUpSettings`, one `settings` row `inbox.follow_ups`, group notification): `enabled` (default off); `hot {enabled, first_reply_id, second_reply_id}` (3 h and 20 h; no second = one reminder); `warm {enabled, reply_id}` (20 h); `channels {whatsapp, messenger}`. Replies must be shared and not archived (422 otherwise; required while follow-ups and that temperature are on). `GET`/`PUT /inbox/follow-ups/settings`: read inbox.view, write inbox.manage_saved_replies. Not audited, like saved replies.

**Judging** (`Inbox\Services\FollowUpJudge`, lexicons in `Inbox\Support\FollowUpLexicon`, normalised with `ReplyText`):
- A **visit** starts with a customer message after ≥ 24 h without one from them (or their first ever). One `inbox_follow_ups` row per visit (unique `conversation_id + visit_started_at`).
- 3 h after the customer's last message the row is judged. **Hot** = asked about a product (lexicon, a product card we sent in the visit, or a catalogue product/brand word) **and** delivery / address / quantity / ordering words. **Warm** = a product or price only. **None** → no reminder (`cancelled`; re-watched if they write again).
- **Skips** (stored on the row, shown in the list), checked when judging and again before each reminder: `disabled` (follow-ups or that temperature off), `channel_off`, `not_customer` (F5), `teammate_has_chat` (assigned, or a staff message in the visit), `ordered` (the linked customer ordered after the visit started), `said_no` (in their last 3 messages: "lagbe na", "দরকার নেই", "no thanks"…), `automation_off` (`FreeReplyGate::stillAllowed`), `window_closing` (≥ 23 h), `reply_not_ready` (reply missing/archived or a blank/product cannot be filled).
- A customer message after a reminder ends the plan (`replied`). Before any reminder, a new message sends the row back to `watching`.

**Runner:** `toymart:inbox:follow-ups`, every minute (`routes/console.php`, `withoutOverlapping`, `onOneServer`) → `Inbox\Actions\RunFollowUps`: track/judge (`TrackFollowUp`), send due reminders (`SendFollowUp`), close rows past 23 h, stamp "ordered after" for the stats.

**Sending** (`SendFollowUp`): written `queued` with `meta {author: follow_up, follow_up_id, step, temperature, saved_reply_id, shortcut}` (+ `card` per product card) under the conversation row lock, idempotent per (follow-up, step), then `SendInboxMessage` after commit behind `TypingDelay`. Over the hourly limit (`FreeReplyGate::overHourlyLimit` now counts `follow_up` with `ai` and `auto`) it waits 10 min. `SendInboxMessage` withdraws a queued reminder if the customer wrote after it, staff replied or took the chat, automation stopped, the window is not `open` or 23 h passed (`WithdrawFollowUp` puts the plan back); once sent it becomes the last message and leaves Needs human alone.

**API:** `GET /inbox/follow-ups?filter[status]=watching|upcoming|sent|skipped` (cursor), `GET /inbox/follow-ups/stats` (counts only: watching, planned, sent/replied/ordered-after in 14 days), settings above. Messages carry `author: follow_up` and `follow_up {step, temperature, shortcut}`. Role matrix in `tests/Feature/Inbox/FollowUpsTest.php`.

**Admin:** `/inbox/follow-ups` (`features/inbox/followUps/`), linked from the Saved replies header. Thread bubble: grape (`bg-grape-subtle`, `border-grape`), "🔔 Follow-up · hot · 1st reminder /x · sent automatically · free" and "Judged hot: … Next reminder at 20 h unless they reply." The bubble's "next/last" line is inferred from step and temperature; it does not know whether a 2nd hot reply is chosen.

**Tests:** `tests/Feature/Inbox/FollowUpsTest.php` (41); Vitest `followUps/followUps.test.tsx` (6).

**Not in F8:**
- AiPraktor's time-limited discount on the last reminder. If built, it must be a real server coupon, never a promise in text (rule 1).
- "Ordered after" only sees chats linked to a customer, so most Messenger chats never count.
- The lexicons need native-speaker review and growth from real chats. Meta's policy on promotional content inside the window is still settled by F0: allowed inside the window (§12).

## 12. F0 findings — Meta policy (2026-11-29)

Full sources, quotes and confidence levels are in `docs/_research/meta-messaging-policy-2026.md`. Everything here was read from Meta's primary docs on 2026-11-29 and is not yet confirmed by a live call: there is no Meta app, Page or WhatsApp Business Account.

- **Promotion inside the 24 h window is allowed on Messenger and Instagram.** Meta: "Messages sent within the standard messaging window may contain promotional content." This settles the open point in §11.
  - Proactive sends (F8 reminders, F9 broadcasts) are Meta's **Updates** type, `messaging_type: UPDATE`. The drivers send everything as `RESPONSE` today; follow-ups and broadcasts should switch.
  - Tags may never carry promotion. CONFIRMED_EVENT_UPDATE, ACCOUNT_UPDATE and POST_PURCHASE_UPDATE were deprecated on 2026-03-27 and return error 100 from 2026-04-27. Only HUMAN_AGENT remains: 7 days, a human resolving an issue, **App Review + Business Verification required**.
- **WhatsApp inside the window:** a free-form message is allowed, and no rule forbids promotion. Outside it, a discount is a **marketing** template only (a utility template with a promo is recategorised as marketing), with marketing opt-in. Error 131049 (per-user marketing limit) means wait 24 h.
- **"Free" means no AI tokens, not no Meta charge.** On WhatsApp every non-template message — saved reply, welcome, follow-up or AI — is a billable *service* message past 1,000 per phone number per month (since 2026-10-01). F10 must not report Meta cost as zero.
- **F9 broadcasts:**
  - an audience of people whose last inbound message is < 23 h old, re-checked per recipient at send time;
  - `UPDATE`;
  - ≤ 20 msg/s per Page (Meta restricts a Page above 40/s);
  - an opt-out line.
- **F6 comments:**
  - **Webhook.** The `feed` webhook (`item: comment`, `verb: add|edited|remove|hide|unhide…`) needs `pages_manage_metadata` + `pages_show_list` and `subscribed_apps?subscribed_fields=feed`.
  - **Public reply.** `POST /{comment-id}/comments` (MODERATE task + `pages_manage_engagement`, which depends on `pages_read_user_content`).
  - **Hide and delete.** Hide with `POST /{comment-id}` `is_hidden`; delete with `DELETE /{comment-id}`.
  - **Like.** `POST /{comment-id}/likes` (`pages_manage_engagement`, CREATE_CONTENT task; not twice).
  - **Private reply.** `POST /{page-id}/messages` with `recipient.comment_id`, only within **7 days** of the comment and **one message** to the commenter. The chat continues only if they answer. Limited to **750/hour** per Page: throttle the queue.
- **F7 Instagram:**
  - **DMs.** They ride the Page path (the IG account must be linked to the Page), with `instagram_basic`, `instagram_manage_messages`, `pages_manage_metadata`, `pages_read_engagement`, `pages_show_list`; 24 h window, Human Agent 7 days, typing and seen since 2025-09-23, text ≤ 1,000 bytes.
  - **Comments.** Not delivered on the Messenger path. They need `instagram_manage_comments` (Facebook Login "Set A") and the `comments` field.
  - **Endpoints.** Reply with `POST /{ig-comment-id}/replies`; hide with `POST /{ig-comment-id}`; delete with `DELETE /{ig-comment-id}`. A private reply is `POST /{ig-id}/messages` with `recipient.comment_id`: 7 days, one message, 750/hour.
  - **Likes.** No endpoint to like an Instagram comment was found (UNVERIFIED; treat it as unsupported).
- **App Review is on the critical path** for F6, F7 and HUMAN_AGENT. Standard Access only reaches people with a role on the app, so real customers need Advanced Access, which needs Business Verification.
- **Still UNVERIFIED:**
  - whether Bangladeshi law requires disclosing a bot (we recommend a disclosure line anyway);
  - "one private reply per comment" versus "per person";
  - whether `feed` omits `from` without Advanced Access;
  - the exact `UPDATE` string;
  - the Instagram hide parameter name;
  - whether Meta penalises identical public replies.

## 13. Built — F7 Instagram DMs as an inbox channel (2026-11-29)

Instagram Direct is a fifth inbox channel, `instagram` (additive on every channel enum and list). It runs over Meta's **Messenger API for Instagram**: the connected Facebook Page, its Page token, and the same Meta app. **UNVERIFIED** — no Instagram account, Page or Meta app exists. Everything is built from Meta's published docs and tested only against hand-authored fixtures. F0 (§12, `docs/_research/meta-messaging-policy-2026.md`) confirms the facts below where marked.

**Connection** (Integrations › Facebook Page):
- **"Also ask for Instagram permissions" checkbox.** It sits beside Continue with Facebook / Reconnect and is ticked by default, with the copy "— untick if there is no Instagram account; asking later costs a second sign-in". When ticked, `POST /settings/inbox-channels/messenger/login {instagram: true}` adds `instagram_basic`, `instagram_manage_messages` and `pages_read_engagement` to `scope` (F0 "Set B"). With a Login for Business `config_id`, the configuration itself must include them (UNVERIFIED whether the manual dialog honours `scope` then).
- **At connect.** `ConnectMessengerPage` reads `GET /{page-id}?fields=instagram_business_account{id,username}` with the Page token, before the transaction. It saves `inbox.instagram.{account_id, username, connected_at}`; these are plain values, since there is no Instagram secret.
  - A failed lookup never fails the Page connection.
  - A different Page or account clears the account and sets Instagram back to `log`.
  - Disconnecting the Page removes the Instagram account too. Instagram has no disconnect of its own.
- **Instagram card.** It shows "Connected as @{username}", "Not connected" or "Connect Facebook first".
  - **"Also answer Instagram messages"** (`PUT /settings/inbox-channels/instagram {enabled}`) switches the send driver between `instagram` and `log`. The default is `log` (`inbox.instagram.driver`). Audited (scope `inbox_instagram`). It returns 409 without a Page or an account.
  - **Test connection** (`POST /settings/inbox-channels/instagram/test`) re-reads the Page's linked account. Error codes: `no_instagram_account`, `account_changed`.
  - The card also shows the webhook URL.
  - `verified` is always false.

**Webhook:**
- **Routing.** Meta calls `/api/v1/webhooks/inbox/instagram`, with Messenger's verify token for the handshake and Messenger's app secret for X-Hub-Signature-256. An `object: instagram` body that reaches the Messenger URL is stored as Instagram. The check happens only after the signature (one branch in `ReceiveInboxWebhook`).
- **Parsing.** `InstagramDriver::parse` reads `entry[].messaging[]`.
  - Text goes into the normal `IngestInboundMessage` pipeline, so free answers (F2), the welcome (F3), the learning loop (F4), follow-ups (F8) and the AI all work unchanged.
  - Attachments become an unsupported message typed by `attachments[0].type` (e.g. `image`); `is_unsupported` becomes `unsupported`.
  - Echoes are ignored.
  - `is_deleted` (the customer unsent it) is ignored: the original message stays in the thread.
  - `read {mid}` marks everything we sent up to then as read.

**Window:**
- 24 hours.
- **HUMAN_AGENT is used on Instagram as on Messenger.** Meta's Human Agent feature reference names "Instagram/Messenger", and F0 confirms it. It needs App Review plus Business Verification. It follows the **same** human-agent switch as Messenger (one app, one review). With the switch off, the conversation is closed after 24 hours.
- `InboxChannel::supportsHumanAgentTag()` drives this in `ReplyWindow` and `SendInboxMessage`.

**Sending** (`InstagramDriver`):
- `POST /{page-id}/messages` with the Page token as a Bearer header, `{recipient: {id: IGSID}, messaging_type, message: {text}}`. Meta answers `{recipient_id, message_id}`.
- Text over Meta's 1,000-byte limit goes as several messages, split on whitespace and never inside a Bangla character. If a later part fails, the reply counts as sent: retrying would duplicate the first part.
- Typing uses `mark_seen` then `typing_on`, one sender action per request (F0: available on Instagram since 2025-09-23).
- **F0 `UPDATE`.** `OutboundMessage` has an optional `messagingType`. `SendInboxMessage` sends `UPDATE` for follow-ups (`meta.author = follow_up`) and for any message with `meta.messaging_type = UPDATE` (F9 broadcasts). Both the Messenger and Instagram drivers honour it. Replies, the welcome and free answers stay `RESPONSE`.

**Switches:** Instagram is added to `AutoReplySettings`, `WelcomeSettings` and `FollowUpSettings` `channels`, **off by default**. Each request takes an optional `channels.instagram`, and an absent key keeps the saved value (additive, rule 13). The admin toggles are labelled "Instagram".

**Admin:**
- **Inbox.** The channel chip uses Phosphor `InstagramLogo` on `bg-tile-pink` / `text-fg-ink-pink`. "Instagram" is in the channel filter. The thread shows Instagram window lines, and the customer panel says Instagram shares no phone number.
- **Facebook Page screen.** It has the Instagram card and the checkbox (`channels/InstagramCard.tsx`).
- **Copy** lives in `i18n/messages.inboxInstagram.ts` and `lang/{en,bn}/inbox_instagram.php`.

**Tests:**
- `tests/Feature/Inbox/InstagramTest.php` (35): the webhook, signature, echo, attachment, deleted, read, the window and HUMAN_AGENT, the send payload via `Http::fake`, `UPDATE`, splitting, typing, free answer and welcome on Instagram, the switches, connect, test, disconnect, the role matrix and the list filter.
- Vitest `features/inbox/instagram.test.tsx` (5).
- Fixtures: `instagram-text`, `instagram-echo-read`, `instagram-attachment`.

**Not in F7:**
- Instagram comments (F6 covers Facebook; Instagram comments need F0's "Set A" permissions and the `comments` field).
- Story replies and mentions.
- Click-to-ad 7-day windows.
- The customer's name (it needs a separate profile call).
- An `instagram` order source.
- The Integrations hub has no separate Instagram row yet.

## 14. Built — F6 Facebook Page comments (2026-11-29)

Every comment under the Page's posts arrives in Inbox › Comments, and free rules (no AI, ever) answer, thank, hide or flag it. **UNVERIFIED end to end**: no Facebook Page or Meta app exists. Built from Meta's docs and F0's research (§12, `docs/_research/meta-messaging-policy-2026.md` §3), tested against hand-authored fixtures only (`tests/Feature/Inbox/fixtures/facebook-comment-{add,edited,remove}.json`).

**Ingest:**
- The Page `feed` field rides the Messenger app webhook (`/api/v1/webhooks/inbox/messenger`), so its `X-Hub-Signature-256` is verified first on the raw bytes (rule 19) — a bad or missing signature is a 401 and nothing is written.
- `ProcessInboxWebhook` runs `Inbox\Support\FeedCommentParser` on every verified Messenger body (`entry[].changes[]`, `field = feed`, `item = comment`; verbs `add`, `edited`/`edit`, `remove`/`delete`) and `Inbox\Actions\IngestComment` for each change. `MessengerDriver` is untouched.
- Tables: `inbox_posts` (migration `2026_12_23_100000`: `external_id` unique, caption ≤ 500, permalink, `product_id`, `product_source` caption|staff, `fetched_at`) and `inbox_comments` (`2026_12_23_100100`: `external_id` unique, post, parent, commenter id + name, message, `commented_at`, `kind`, `status`, `action`, `saved_reply_id`, public/private reply text + id + time, `is_hidden`, `phone_hidden`, `phone` E.164, `customer_id`, `liked_at`, `removed_at`, `last_error`, `checked_by/at`).
- Idempotent per comment id: a re-delivered `add` writes and queues nothing. `edited` keeps the new text and re-runs the rules only if nothing was done yet (so a phone added in an edit is still hidden). `remove` marks it `deleted`.
- A comment whose `from.id` is the entry's Page id (our own replies) is never stored. A missing `from` (F0: possibly left out without `pages_read_user_content` Advanced Access) is stored as null and shown as "Facebook user"; `{customer_name}` then cannot be filled, so no public answer goes.
- `Inbox\Jobs\HandleInboxComment` (after commit) reads the post once from Graph (`CommentsDriver::post`), links the product from a `/products/{slug}` link, a variant SKU or a hyphenated slug in the caption (`Inbox\Support\CaptionProduct`, no image recognition), then runs the rules. Staff correct the product with "Fix product"; their choice wins.

**Rules** (`Inbox\Actions\ApplyCommentRules`, under the comment's row lock; the first that applies wins):
1. Blocked word (≤ 50, case-insensitive substring) → hide or delete (setting).
2. Phone number (rule 30 regex via `App\Support\PhoneNumber`, Bangla digits and separators allowed; 010–012 refused) with "hide phone" on → hide, keep the number E.164, link `customer_id` to an **existing** customer with that phone. **Decision:** no customer or lead is created from a comment — anyone can type anyone's number. A matching saved reply still answers **privately**; nothing public goes under a hidden comment.
3. Complaint/attack lexicon → hide for the team (default) or leave up and flag (Needs you). Never answered.
4. A saved reply with "Answer comments with this" whose triggers match (`Inbox\Services\CommentReplyMatcher` — the F2 rules over `comment_enabled` replies; independent of `auto_send`) → the public line, rotated through `comment_public_text` + `comment_variants` by `comment_use_count`, plus ONE private reply: the reply's first text message (customer name and shop blanks; order blanks cannot fill → no private reply) and, when the post has a product on the store, its card (name + link, no price) in the same message. A public blank that cannot fill → nothing sent, Needs you.
5. Only praise or a blessing, thank-you on → a fixed thank-you, rotated (`CommentLexicon::THANKS` / `BLESSING_THANKS`). No private reply.
6. Anything else → Needs you (kind question if it has `?`, junk if only filler).
"Like every normal comment" adds a like unless the comment was blocked, a complaint or held a phone.

**Sending:** every Graph call is `Inbox\Jobs\RunCommentOperation` (comment id + operation only on the queue, after commit, rule 4) through `Inbox\Contracts\CommentsDriver` (rule 5): `MessengerCommentsDriver` (Messenger Page id + token) or `LogCommentsDriver` (default; logs operation + length only, rule 20). Status stays `to_check` until Facebook confirms; a Page that is not connected sends nothing and keeps `to_check`. A refusal → `last_error`, Needs you. Private replies: not after 7 days (`private_reply_window`), not a second one to the same person within 7 days (`private_reply_person` — F0: per-person vs per-comment is UNVERIFIED, we take the safe reading), at most 750 per hour (the job waits 10 minutes). Confirmed operations are never repeated.

**Rules settings** (`Inbox\Services\CommentRulesSettings`, row `inbox.comments`): `thank_praise` (on), `hide_phone` (on), `blocked_words` (≤ 50 × ≤ 40 chars), `blocked_action` hide|delete, `complaints` hide|flag, `like_comments` (off). Read inbox.view, written inbox.manage_saved_replies, not audited (like saved replies).

**Saved replies:** migration `2026_12_23_100200` adds `comment_enabled`, `comment_public_text` (≤ 500), `comment_variants` (json, ≤ 10), `comment_use_count`. Save takes them (shared only; enabling needs a public line and triggers; public blanks only `{customer_name}`, `{post_product}`, `{post_link}`); omitted = kept; a private reply never answers comments.

**API:** `docs/api/inbox.md` › Facebook comments. **Permissions:** read inbox.view; act (Done, Reply publicly, Hide, Unhide, Delete, Fix product) inbox.reply; rules inbox.manage_saved_replies (`App\Policies\InboxCommentPolicy`).

**Admin:** `/inbox/comments` (`features/inbox/comments/`), linked by a header icon in the Inbox list. Tabs To check · Needs you · Complaints · Removed · All with counts; each row shows the caption (2 lines) + product + "Fix product", the commenter ("Facebook user" when Meta sent no name), the comment (`lang-bn` when Bangla), the server's `outcome` chip, our public line, "Private reply sent", the masked phone, and the actions (Delete behind a confirm dialog). The Comment rules card sits beside the list. The saved-reply editor has an "Answer comments with this — free" section under Answer automatically (shared replies only).

**Tests:** `tests/Feature/Inbox/CommentsTest.php` (22: parser, 401, Page's own, idempotency/edit/remove, answer + private with product, rotation, unfilled blank, praise, phone + masking, 011 refused, blocked hide/delete, complaint hide/flag, like, not connected, refusal + no repeat, 7-day and one-per-person, no AI, screen actions, Fix product, settings validation, saved-reply fields, role matrix). Vitest `features/inbox/comments/comments.test.tsx` (5).

**Also found:** `ReplyText::words` keeps U+FE0F (an emoji variation selector is `\p{M}`), so "ok ❤️" leaves a stray word and can miss an exact line in F2. F6 strips it first (`CommentLexicon::clean`); F2 still has it.

**Not in F6:** Instagram comments (F7), AiPraktor's "unsure → hide and ask", "block a person", prices in public replies (never — rule 1), the `hide`/`unhide` feed verbs (Facebook's own moderation is not mirrored), subscribing the Page to `feed` (`subscribed_apps?subscribed_fields=feed` — the Facebook login flow subscribes `messages` only today), and App Review for `pages_manage_engagement` / `pages_read_user_content`. The lexicons need native-speaker review.

## 15. Built — F9 broadcasts to recent chatters (2026-11-29)

One short message — a **shared saved reply**, filled in per recipient on the server (rule 1) — to everyone who wrote within the last few hours, sent free of LLM tokens inside Meta's 24-hour window. Not built on the retargeting engine as §5 sketched: retargeting sends SMS / WhatsApp templates outside the window; a broadcast is a free-form chat message inside it. Its UX (test first, schedule, frequency cap, reach preview) is copied.

**Data:** `inbox_broadcasts` (`2026_12_23_300000`: name (staff only), status `draft|scheduled|sending|sent|cancelled`, `audience` JSON, `saved_reply_id`, `offer_note`, `offer_valid_until`, `tested_at/by`, `scheduled_at`, `started_at`, `finished_at`, `cancelled_at/by`), `inbox_broadcast_recipients` (`…300100`: unique `broadcast_id + conversation_id`, status `queued|sent|skipped|failed`, `skip_reason`, `message_ids`, `written_at`, `sent_at`, `replied_at`, `ordered_at`), index `inbox_conversations (channel, last_inbound_at)` (`…300200`), `inbox_conversations.broadcasts_opted_out_at` (`…300300`).

**Audience** (`Inbox\Services\BroadcastAudience`, one resolver for the live count, the preview's sample recipient and the start):
- channels: every sending channel with Meta's window — WhatsApp, Messenger, Instagram (F7) — less `config('inbox_broadcasts.blocked_channels')` (empty: F0 found promotional content allowed inside the window on all three);
- "Messaged us in the last" 1/2/3/6/12/18/23 h — never more than 23; interest from F8 (latest judged visit; never judged = none; empty = everyone); bought before any / yes (a `delivered` or `completed` order of the linked customer) / no (unlinked counts as no); "skip anyone messaged by a broadcast in the last" 6/12/24/48/72/168 h;
- always excluded and counted by reason: not a customer (F5), replied STOP (`opted_out`), automatic messages off / handed over / paused (`FreeReplyGate::stillAllowed`), recently broadcast. Live chat and the web form are never channels.

**Flow:** save draft → **Send a test** to one chat the staff member picks (a broadcast channel with the window open; sent as `author: broadcast, test: true`; stamps `tested_at`; choosing a different reply clears it) → **Send now** or **Schedule…** (Dhaka wall-clock input, stored UTC, future, ≤ 30 days). Without a test both are 409. Send now, Schedule and the test need an `Idempotency-Key` (`idempotent` middleware, rule 17); a second start with a new key is 409 `already_started`.

**Sending** (`StartBroadcast`): the audience is resolved at start (a scheduled one at its time, by `toymart:inbox:broadcasts`, every minute, `withoutOverlapping`, `onOneServer`); one recipient row per chat under the broadcast's row lock; then `SendBroadcastChunk` jobs of **`inbox_broadcasts.per_second` (default 20, env `INBOX_BROADCAST_PER_SECOND`) recipients, chunk n delayed n seconds** — F0's ≤ 20/s per Page. Each recipient is re-checked when its chunk runs (`SendBroadcastToRecipient`: still sending, not a customer, opted out, window open and under 23 h, automation on, reply still shared and fills in) and written under the recipient's and conversation's row locks, idempotent on `written_at`. Messages: `meta {author: broadcast, broadcast_id, broadcast_name, saved_reply_id, shortcut, test, messaging_type: UPDATE}` (+ `card`); no typing indicator; text first, product cards after `TypingDelay`. **Every broadcast text ends with the opt-out line** ("Reply STOP to stop these" / "বন্ধ করতে STOP লিখুন", in the customer's language).

**SendInboxMessage** withdraws a broadcast message if the broadcast was cancelled, the customer is now not a customer or opted out, the window is not `open` or 23 h passed, or automation stopped (a test only on a closed window), and settles the recipient `sent` / `skipped` / `failed` (`RecordBroadcastDelivery`). Once sent it is the last message; Needs human stays as it is. Messenger / Instagram send it as `messaging_type: UPDATE` (F0).

**Not counted in the hourly automatic-reply limit** (`FreeReplyGate::overHourlyLimit`): broadcasts are owner-initiated, one per chat per broadcast, limited by their own skip-recent rule; counting them would silence the free answers to the replies they invite.

**Opt-out:** a customer message that normalises (`ReplyText::key`) to `stop` or `বন্ধ` stamps `broadcasts_opted_out_at` (`RecordBroadcastOptOut`, via the `RecordBroadcastOptOutOnReply` listener on `CustomerMessageReceived`). It stops broadcasts only — not replies, welcomes or follow-ups. There is no admin "opt back in" yet.

**Cancel:** a scheduled or sending broadcast; unwritten recipients become `skipped · cancelled`, later chunks write nothing, queued messages are withdrawn. What left stays sent.

**Stats** (`BroadcastStats`): recipients by status, skips by reason, replied within 24 h, ordered within 7 days (the linked customer's orders — undercounts Messenger), stamped by the runner.

**Offer:** a staff / AI note with an optional valid-until, stored only. **No discount is created** and the AI does not read it yet.

**Permissions:** read inbox.view; create, edit, test, send, schedule, cancel need **marketing.send_campaigns AND inbox.reply** (`InboxBroadcastPolicy`; owner and manager by default). Not audited.

**Admin:** `/inbox/broadcasts` (megaphone link in the Inbox list header) and `/inbox/broadcasts/new|:id` (`features/inbox/broadcasts/`). Thread bubble: `border-line-brand bg-brand-subtle`, "📣 Broadcast · {name} · sent automatically". Under the WhatsApp checkbox: "WhatsApp charges per message beyond the free monthly allowance." (F0: every non-template message past 1,000 per number per month is billed).

**API:** `docs/api/inbox.md` › Broadcasts. **Tests:** `tests/Feature/Inbox/BroadcastsTest.php` (31 incl. the role matrix per role); Vitest `features/inbox/broadcasts/broadcasts.test.tsx` (5).

**Not in F9:** quick replies / buttons / carousel / discount card formats (text + product cards only); a real coupon behind the offer; the AI honouring the offer note; recipient list screen; re-queueing a sending broadcast whose chunk jobs were lost (the runner only finishes it); opting back in; WhatsApp error 131049 handling. `messaging_type: UPDATE` exact string and Instagram's acceptance of it are UNVERIFIED (F0 §Q6.2).

## 16. Built — F5 inbox views, keyboard and "Not a customer" (2026-11-29)

**Figma:** section `739:64882` — `739:65236` views and keyboard, `739:65410` shortcuts dialog, `739:65411` not a customer.

**Views** (`filter[view]`, additive; `all` and `needs_human` still accepted, `needs_human` = `waiting`):
- `waiting`: open + Needs human, not "not a customer", longest wait first (oldest `last_inbound_at`).
- `unread`, `mine`, `open`.
- `done`: resolved, newest first.
- `meta.counts` returns every key.
- The admin opens on Waiting; the API default stays `all` (customer details page).

**Keyboard** (off while typing in a box or with a dialog open):
- J/↓ and K/↑ move; Enter opens.
- E marks done; U marks unread (`POST /inbox/conversations/{id}/unread`).
- R replies; `/` searches; Esc goes back; `?` opens the shortcuts dialog.

**Not a customer** (`conversations.not_customer_at`/`_by`, `POST|DELETE /inbox/conversations/{id}/not-customer`, inbox.reply, timeline lines):
- Excluded from Waiting and the sidebar badge.
- Skipped by the welcome (F3), follow-ups (F8) and broadcasts (F9).

**Tests:** `InboxViewsTest.php` (13), `views.test.tsx` (9).

## 17. Built — F10 inbox analytics and handover alerts (2026-11-29)

**Figma:** `739:65589`.

**Endpoint:** `GET /inbox/analytics` (reports.view; `range`, custom `filter[from]`/`filter[to]`, Dhaka dates, 400 otherwise). All figures computed on the server:
- **Bursts:** answers are counted per customer burst, by the first answer: `auto` = free, `ai` (not the holding line) = AI, `sender_user_id` = team. Welcomes, follow-ups and broadcasts are not answers.
- **Rates and times:** automatic share; median first reply (automatic vs team).
- **Daily series:** zero-filled.
- **Top saved replies:** free answers; staff `/` sends are not attributable yet.
- **Orders from chat:** basis "customer wrote within 7 days before ordering", because orders don't record a chat source.
- **Money is in USD:** `ai_spend_usd` and `saved_by_free_usd` come from `ai_requests.cost_usd`. There is no shop exchange rate, so no taka figure is invented. Showing ৳ needs an owner-set rate (open decision).

**Handover alerts:**
- Browser notifications, opt-in per device (localStorage).
- Mounted once in the admin shell; they watch the Waiting view and fire when a chat newly needs a person.
- Web Push (service worker/VAPID) is not built, so alerts fire only while an admin tab is open.

**Tests:** `InboxAnalyticsTest.php` (24), `analytics.test.tsx` (8).

## 18. Integration notes (2026-11-29)

- **Always queued:** the answer job (`AutoReplyToConversation`) is queued for every customer message except web form. It records unanswered questions (F4) even with the AI off and no reply answering by itself, and it never asks the AI while auto-reply is off.
- **30-second rule:** Messenger requires an automated reply within 30 s. Replies to a customer message (AI, holding line, free answer, welcome) have their typing pause cut to go out within `inbox.auto_reply.reply_within_seconds` (25) of the message (`TypingDelay::within`). Follow-ups and broadcasts are shop-initiated, so the budget does not apply.
- **Message type:** business-initiated messages (follow-ups, broadcasts) carry `messaging_type = UPDATE` on Messenger and Instagram (`OutboundMessage::messagingType`). Whether Instagram accepts it is UNVERIFIED.
- **Comments at login:** the Facebook login now also asks for `pages_read_engagement`, `pages_read_user_content` and `pages_manage_engagement` (comments), and subscribes the Page to `feed`. All of these need App Review.
- **Emoji fix:** `ReplyText` strips emoji variation selectors, so "দাম কত ❤️" matches "দাম কত" (bug found by F6).

## 19. Built — F1b photos, videos and voice notes in saved replies (2026-11-29)

**Figma:** no frame. Built from existing components (the editor's message cards, `MediaPickerModal`, `Button`); no Figma write was made (parallel work on the file). A Figma pass on the editor's three new message cards and the thread bubble is still owed.

**What a saved reply can hold now:** up to 5 messages — text, product cards (≤ 3) and files (≤ 3, `SavedReply::MAX_MEDIA`): a **photo** (`image`), a **video** or a **voice note** (`audio`). A reply may be only a voice note: the "at least one message" rule is now text **or** file.

**Where the files live — reusing the media library where it can:**
- **Photos are media-library images** (`saved_reply_messages.media_id`, migration `2026_12_24_100100`). Picked with the library's `MediaPickerModal` (raster only; an SVG or PDF is refused — 422 — since a chat needs pixels). `Inbox\Services\SavedReplyMediaUsages` registers the usage (`saved_reply`), so the library shows it and refuses to delete a photo a reply still sends. Picking needs the library's view right (catalog.view or content.view); uploading into it, media.manage.
- **Voice notes and videos are not in the library**, which holds only images and PDFs (docs/api/media-library.md decision 4: no video). Rather than widen the library's kinds (a Catalog change touching its listing, picker, usage and replace rules), they are `inbox_media_files` rows (migration `2026_12_24_100000`: `kind` audio|video, `path`, `mime`, `filename`, `size_bytes`, `duration_ms`, `recorded`, `uploaded_by`), stored on **the same public media disk** (`MediaUrls::disk()`, CDN host honoured) as `inbox/media/{ulid}.{ext}`. Public because Meta and WhatsApp fetch an attachment by URL; the name is unguessable. When the library gains audio/video kinds these rows can move into it.
- Upload: `POST /inbox/saved-replies/media-files` (multipart, `Inbox\Actions\UploadInboxMediaFile`). The type is sniffed from the bytes (finfo), never the extension; ≤ 16 MB (WhatsApp's audio/video cap, the smallest). Anyone who may write a saved reply may upload (inbox.manage_saved_replies or inbox.reply); role matrix in `SavedReplyMediaTest`.
- **Recording in the browser** (`savedReplies/VoiceRecorder.tsx`): MediaRecorder, mono with echo cancelling, ≤ 5 min, played back before "Use this recording" uploads it. It records the first format the browser supports of M4A (AAC) → Ogg Opus → WebM Opus.
- **Format conversion:** WhatsApp refuses WebM audio and Instagram refuses Ogg and WebM. With `INBOX_FFMPEG_PATH` set (`config/inbox.php` `media.ffmpeg`), a WebM/Ogg/WAV upload is converted to mono AAC in M4A, which every channel takes. **Unset by default** (production has no confirmed ffmpeg): the file is kept as recorded, the editor says which channels cannot take it ("Cannot be sent on: WhatsApp, Instagram. Use M4A…"), and those chats treat the reply as not ready. **Owner/ops decision open:** install ffmpeg on the queue/web servers and set the path — recommended, since Chrome records WebM.

**Sending** (rule 4 and rule 5 kept):
- Each file is its own outbound `text` message after the text and before the product cards, with `meta.attachment = {type: image, media_id}` or `{type: audio|video, file_id}` — ids only; the URL is resolved when shown or sent. The `body` is a text fallback in the customer's language ("🎤 ভয়েস নোট: {url}").
- `SendInboxMessage` resolves it (`Inbox\Services\ChatAttachments::outbound`) and passes `OutboundMessage::$attachment`; a file that is gone or a format the channel cannot take fails as `attachment_unavailable` with no provider call. A photo goes as a **JPEG copy** of the library master (`inbox/images/{media id}-{version}.jpg`, ≤ 1600 px, q82, made once per Replace, in the queued job) — Instagram takes PNG/JPEG only and the library keeps WebP.
- Drivers: Messenger `message.attachment {type, payload {url, is_reusable: true}}`; Instagram `message.attachment {type, payload {url}}` (never split); WhatsApp `{type: image|audio|video, <type>: {link}}`; Log logs the type only.
- **Which channel takes what** (`Inbox\Support\ChatMedia`, from Meta's pages read 2026-11-29): WhatsApp Cloud API — audio AAC, AMR, MP3, M4A, Ogg (Opus, mono only), video MP4/3GPP, 16 MB, images JPEG/PNG/WebP 5 MB; Instagram — audio aac, m4a, wav, mp4; video mp4, ogg, avi, mov, webm; 25 MB; images png, jpeg; Messenger — the Send API names image/audio/video/file attachments by URL ("Sending audio, video, or a file from a URL will use the same format") but lists no formats; 25 MB per the saving-assets page. We store video as MP4 only, the one format all three take.

**Decision — free automatic answers (F2) may carry files.** The files are fixed content the owner chose, carry no price (rule 1) and cost no AI. The same "never half a reply" rule applies: a reply whose file this chat's channel cannot take (an Ogg voice note on Instagram, a WebM one on WhatsApp) is *not ready* there (`RenderedSavedReply::ready()`), so the free answer is skipped and the AI or a person answers. The same holds for the welcome (F3), follow-ups (F8) and broadcasts (F9), which write the files in the same order. The staff `/` send refuses it with 409 before anything is queued. A Facebook comment's private reply (F6) still sends only the reply's first text message — files are not sent privately to commenters (one private message per comment, F0).

**Live chat:** the storefront widget's poll (`LiveChatMessage`) gains `attachment {type, url, mime, duration_ms}` (additive, rule 13). Until the storefront repo renders it, the fallback `body` carries the link, so a visitor still gets a working "🎤 Voice note: https://…". `npm run sync:storefront` was **not** run here (another agent is editing the storefront repo): run it and commit the copied api-types there, then render `attachment` in the widget (`<img>`, `<video controls>`, `<audio controls>`).

**Admin:** the editor has "Add photo", "Add video", "Add voice note" (`savedReplies/MediaMessage.tsx`); each card shows the file, a player, size and length, and the channels its format cannot reach; the preview shows the photo or a player. The `/` picker notes "+ n photo, video or voice note" and flags a file this channel cannot send; the composer strip shows them. Thread bubbles render `attachment` (photo, video or audio player) instead of the fallback text. Copy: `i18n/messages.inboxMedia.ts`, `lang/{en,bn}/inbox.php` › `media` (NEEDS NATIVE-SPEAKER REVIEW).

**Tests:** `tests/Feature/Inbox/SavedReplyMediaTest.php` (13: upload by content, recording name, WebM kept vs converted with ffmpeg (skipped where ffmpeg is absent), refusals, role matrix, saving image/audio/voice-only, SVG/PDF/wrong-kind/too-many refusals, library usage, WhatsApp send with the JPEG copy and audio link, Messenger payload, refusal on an unsupported channel, `attachment_unavailable`, free answer with a voice note and its skip, the admin thread resource); `LiveChatTest` (+1, the widget's `attachment`). Vitest `savedReplies/media.test.tsx` (3).

**UNVERIFIED (no Page, Instagram account or WhatsApp number exists):** every attachment send end to end; Instagram audio and video sent by URL (its page shows the URL form for images only); Messenger's accepted audio/video formats; whether Meta accepts a Bearer-header token here (as for text); WhatsApp's mono-only Ogg rule against a browser's Ogg recording; `is_reusable` (sent on Messenger only, attachment ids not stored).

**Not in F1b:** product carousels; cleaning up uploaded files no reply uses (a prune of `inbox_media_files` older than a day with no `saved_reply_messages` row is the obvious next step); staff attaching a one-off file in the composer without a saved reply; inbound customer photos and voice notes (still "unsupported" in the thread); Meta's Attachment Upload API (re-using an `attachment_id` instead of a URL); transcoding video.


## 20. Built — F1c customers' files, one-off files and the prune (2026-11-29)

Closes three items of §19's "Not in F1b" list: inbound files, a one-off file from the composer, and cleaning up unused uploads.

**Figma:** no frames, no Figma write. Missing: the thread's received photo / video / sound / file link with its "saving", "could not be saved" and "too large" states; the composer's "Attach a file" and "Voice note" buttons, the attached-file strip and its "this channel cannot send it" state.

**What the webhooks gave us before:** only the *type* (`meta.type`), never the reference. Now `InboundMediaParser` reads Messenger and Instagram `attachments[].payload.url` (image, video, audio, file) and WhatsApp image, sticker, video, audio and document media ids. Shares, story mentions, reels, ephemeral photos and Messenger stickers (an id, no URL) stay "unsupported". `fixtures/messenger-attachment.json` is hand-authored.

**Decision — copy, do not link.** WhatsApp: "Media URLs expire after 5 minutes", a webhook's media id works for 7 days, and the download needs our token, which must never reach a browser. Messenger and Instagram publish **no** lifetime for their links (**UNVERIFIED**). Each file is an `inbox_inbound_media` row (migration `2026_12_25_200000`), written `pending` with the message; `StoreInboundMedia` copies it after commit (rule 4), one job per file. Transport errors get 3 tries; `gone`, `too_large` (> 25 MB), `not_configured` and `refused` fail at once. `source` is cleared afterwards. The raw webhook receipt still holds the link until its own pruning.

**Private.** A customer's photo can show a face, an address or a payment screen, so copies go to a private disk (`INBOX_INBOUND_DISK`, default `local`) as `inbox/inbound/{ulid}.{ext}`. **Production uses a private Cloudflare R2 bucket** (owner decision 2026-11-29): `INBOX_INBOUND_DISK=inbox_r2`, set up as in `docs/ops/DEPLOYMENT.md`. Each row keeps its own `disk`, so changing the setting neither loses a file nor leaves one undeleted.

**Download safety** (`MetaMediaDownload`): the HTTP client follows no redirects; each hop (≤ 3) must be https, on the default port, on a Meta host, without credentials or ambiguous characters, *before* it is requested, so the token never reaches another host. The media-id lookup follows no redirects. The body is streamed and reading stops one byte past the cap, with or without a Content-Length; one 30 s deadline covers all hops. Also checked against a real local server, since `Http::fake()` bypasses Guzzle's stream handler.

**Serving safety** (`GET /inbox/inbound-media/{id}`, inbox.view): the stored type comes from the bytes. Only listed raster image, video and audio types open inline; everything else (SVG, HTML, XHTML, PDF, text) is an `application/octet-stream` download. Always `nosniff`, `private, no-store` and a `sandbox` CSP. Every disk answers Range requests (Safari needs them). An R2 file is served through a temporary copy (25 MB at most), never by a link to the bucket, so the permission check and these headers always apply.

**Decision — a caption is not the message's text.** It is stored in `meta.caption` and shown to staff; `body` stays null. Automatic replies hand an attachment without text to a person; a caption in `body` would let one answer "how much is this?" without seeing the photo.

**One-off files.** The composer uploads through F1b's endpoint, which now also takes `kind: image` (JPEG, PNG, WebP, GIF → a JPEG ≤ 1600 px without metadata; over 40 megapixels refused before decoding). A saved reply's photo is still a media-library image. `POST /inbox/conversations/{id}/files` (`SendFileReply`) answers 409 before queueing anything when the channel cannot carry the format, the file is gone or the window closed; otherwise the text goes first, then the file. One file per send, never with a note or a picked saved reply. An upload that finishes after staff open another chat is dropped.

**Prune.** `toymart:inbox:prune-media` (daily, 04:40 Dhaka) deletes `inbox_media_files` untouched for `orphan_grace_hours` (24) that no saved reply (archived included) and no chat message (queued, sent or failed) names. Each row is locked and re-checked; a composer send renews the grace period first. The stored file is deleted after commit.

**Customers' files are kept 90 days** (owner decision 2026-11-29; `inbox.media.inbound_retention_days`), counted from when we received them. `toymart:inbox:expire-inbound-media` (daily, 04:50 Dhaka) deletes the stored file first, then clears the row's path, name and link and marks it `failed: expired`, which the thread shows. If a file cannot be deleted, its row keeps the path, the command fails and the next run tries again. Raw webhook receipts, which hold the provider's links, are also kept 90 days.

**Security headers (owner decision 2026-11-29: admin only).** The microphone was denied everywhere, so browser recording (F1b's and the composer's) could not work. `SecurityHeaders` now sends `microphone=(self)` on the admin shell only, and the admin CSP has `media-src 'self' blob:` plus the media host (`MEDIA_CDN_URL`, else the media disk's URL). Not yet tried in a real browser.

**Tests:** `InboundMediaTest` (41), `ComposerFileTest` (9), Vitest `inboundMedia.test.tsx` (5). Bangla copy NEEDS NATIVE-SPEAKER REVIEW.

**UNVERIFIED:** every download end to end (no Meta accounts); Messenger and Instagram link lifetimes, and whether their links need no token; that all three use only the listed hosts (others fail as `refused`, or are left out at capture); Instagram stickers (Meta's page contradicts itself); sending one-off files, as in §19. The migration and the prune's JSON query ran on the test suite's SQLite, not on MySQL 8.4.

**Needs the owner:** the R2 bucket and key. `league/flysystem-aws-s3-v3` is installed. No real R2 bucket has been used yet (**UNVERIFIED**).
