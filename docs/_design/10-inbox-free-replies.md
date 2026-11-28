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
| Inbox views Waiting/Unread/Open/Done | ✓ | Partial: all / mine / needs human; open / resolved | **Build** (F5) |
| Keyboard navigation | ✓ | Ctrl+Enter only | **Build** (F5) |
| Live updates | ✓ | ✓ Reverb | — |
| Push notification on handover | ✓ | ✗ | Later (F10) |
| **FB comment auto-reply + moderation** | ✓ | ✗ | **Build** (F6) — big win for BD F-commerce |
| Follow-ups inside 24 h | ✓ | ✗ (retargeting exists, but SMS / WA template / email only) | **Build** (F8) |
| Broadcast to recent chatters | ✓ | ✗ | **Build** (F9) on the retargeting engine |
| Product card / carousel messages | ✓ | ✗ (text link only) | With F1 / F9 |
| Voice-note replies | ✓ | ✗ | Optional (F1b) |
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
| `{customer_name}` | Linked customer's name, else the chat's contact name | First word only |
| `{store_name}`, `{hotline}` | Settings › Store › Business | Hotline only once it is a real one (`StoreHotline::confirmed`) |
| `{delivery_inside_dhaka}`, `{delivery_dhaka_suburb}`, `{delivery_outside_dhaka}`, `{free_delivery_over}` | The published rate card (`DeliveryChargeResolver::publishedRates`) | The storefront's own figures; no rate card → unfilled |
| `{order_number}`, `{order_status}`, `{tracking_link}` | Latest order of the conversation's linked customer | The same order the tracking-link quick action may share; the tracking page still asks for the phone digits (rule 22). No linked customer (most Messenger chats) → unfilled |

**No product price blank.** What a customer pays depends on variant and promotions, which only the storefront resolves; the existing product-card quick action quotes no price for the same reason (rule 1). A product is sent as a **product card message** (name + link). Order total / COD due, how to pay, address and hours are left for later; they need their own sources checked first.

The shop blanks reach the Inbox domain through a contract (`Inbox\Contracts\ReplyShopFacts`, implemented by `Http\Inbox\SettingsReplyShopFacts`), because Inbox may not import Fulfilment, Invoicing or Notification (deptrac).

**If any blank cannot be resolved, the auto-send (F2) is skipped and the message goes on to the AI or a human.** A reply with a hole in it is never sent: in F1 the send endpoint refuses a text still holding a `{blank}` (422), and a product no longer on the store (409), before anything is queued.

### 4.4 Data (one concern per migration)

| Table | Columns |
|---|---|
| `saved_replies` (**F1, built**) | `name`, `shortcut` (unique), `folder`, `owner_user_id` (null = shared), `use_count`, `last_used_at`, `archived_at`, `created_by`, `updated_by`. Later: `auto_send` (F2), `comment_enabled`, `comment_public_text` (F6) |
| `saved_reply_messages` (**F1, built**) | `saved_reply_id`, `position`, `kind` (`text` / `product`), `body`, `product_id`. Later: image / video / audio with `media_id` (F1b) |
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

**Not in F1:** media and voice notes (F1b), auto-send triggers (F2), welcome (F3).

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
