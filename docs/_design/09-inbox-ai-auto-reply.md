# Inbox AI auto-reply (SSFlows-style) — spec

**Status:** stage 1 built 2026-11-28 (branch `phase-10/inbox-ai-auto-reply`). Phase 10. See "Built" at the end.

## Owner decisions (2026-11-28)

1. **The AI may send replies by itself** on Messenger and WhatsApp, modelled on SSFlows (ssflows.com, read 2026-11-28). This reverses the rule that AI "only suggests" for the Inbox only. `AiFeature`'s docblock and `docs/api/inbox.md` are updated in the same PR as the code. Every other AI feature (Advisor, product copy, restock note) still only suggests.
2. **Two stages.**
   - Stage 1: AI replies plus human handover.
   - Stage 2: taking orders in the chat.
3. **Orders taken in the chat (stage 2)** are saved as **pending**, and staff confirm them like phone orders. Risk rules apply unchanged: auto-hold, never auto-cancel (rules 23, 24b).
4. **Handover pause:** a staff reply, or **Take over**, pauses the AI in that conversation. The AI resumes automatically after a set number of hours (a setting). Staff can also switch the AI off or on per conversation.
5. **Pricing plans and message quotas are out of scope.** This is the shop's own tool, not a SaaS.
6. **The customer is not told a reply came from the AI** (owner, 2026-11-28).
   - There is no label, prefix or signature, and the holding line says "a member of our team will reply".
   - Replies are never instant: the AI waits about 8 s for the customer to finish, shows the channel's "seen · typing…" indicator, and sends after a 4–15 s typing pause that grows with the reply's length.
   - The safeguard we keep: the model is never told to claim to be human. A customer who asks whether they are talking to a bot or a person is handed to a person.
   - **UNVERIFIED:** whether Meta's WhatsApp or Messenger terms require a bot disclosure. Check before production.

## What SSFlows does, and what we take from it

| SSFlows (site, 2026-11-28) | Here |
|---|---|
| Answers every incoming Messenger and WhatsApp message in Bangla, English and Banglish | Same. Messenger and WhatsApp only in stage 1. Instagram and live chat are not available yet. |
| "Only answers from the information you provide"; when unsure, says the team will follow up | Same, enforced. The model only sees server-built facts, and `FigureGuard` blocks any figure not in them. When unsure → handover. |
| "Train AI Assistant" screen: instructions, products, delivery charges, payment methods, tone | B · 23 already has knowledge sources (catalogue, policies, FAQ, courier zones), skills and tone. We add a **Custom instructions** box. |
| Pauses for a thread when an admin replies by hand, then resumes after a set time | Decision 4 |
| Takes orders in chat | Stage 2, as pending orders (decision 3) |
| Understands photos and voice | **Not in stage 1.** A photo or voice note → handover. |

## Stage 1 behaviour

### When the AI answers
Since F2 (2026-11-29, `10-inbox-free-replies.md` §8) a saved reply that answers by itself, free, is tried first in the same debounced job. The AI is asked only when none does.

An inbound customer text message in a Messenger or WhatsApp conversation gets an AI reply only when **all** of these hold:
- Auto-reply is on globally and for that channel.
- The conversation's AI switch is not off, and `ai_paused_until` is in the past or null.
- `ReplyWindow` says `open`. The AI **never** uses Messenger's HUMAN_AGENT tag (that tag is for human replies), and never sends a WhatsApp template.
- The AI provider is configured (Integrations › AI).

**Debounce:** wait about 8 s after the latest inbound message, then answer the whole burst once. A reply is idempotent on the last inbound message id, so a retried job never double-sends.

**Loop guard:** never answer our own or echo messages. At most one AI reply per customer burst, and at most 20 AI replies per conversation per hour; past that, hand over.

### Skills
The "What it may answer" list on B · 23 is unchanged. Each skill reads live data from server-side services; the model never computes money (rule 1).
- **Order status & tracking:** rule 22 applies. The customer must give the order number **plus** phone digits, unless the conversation is WhatsApp and the channel's verified number matches the order's phone. **UNVERIFIED** whether that match is acceptable to the owner; default is to require the digits.
- **Delivery charge & time:** from the delivery-charge service and courier zone. Never guess a zone (rule 32); unknown area → ask for district/upazila, or hand over.
- **Stock & price:** the server-resolved price for the variant, and in stock or not.
- **Product recommendations:** through the recommendation resolver, so its guardrails apply (rule 25c).
- **Return policy:** explains the policy; actually creating a return → handover.
- **Refunds, payments, complaints:** always handover. Cannot be switched on.

### Handover (the AI stops, a human takes over)
The triggers are the chips on B · 23:
- confidence below the threshold (default 75%);
- the customer asks for a person;
- angry or abusive tone;
- refund, return or payment;
- order over ৳N;
- the same question twice.

Always-on triggers:
- `FigureGuard` refused the draft twice;
- provider error or timeout;
- a photo, voice note or attachment;
- the loop guard tripped.

**On handover:**
- one short holding message in the customer's language ("a team member will reply"; outside office hours it also says when);
- the conversation goes to **Needs human**;
- a system line records the reason;
- the AI is paused until a human resolves the conversation or hands it back.

### Pause and resume (decision 4)
- **A staff reply, a quick action or Take over** sets `ai_paused_until = now + resume_hours`. The default is 12 h, configurable from 1 to 72.
- **Per-conversation switch** in the chat header: AI on / AI off. Off means the conversation is never auto-answered until a person switches it back on.
- **Hand back to AI** clears the pause.
- **A resolved conversation that the customer reopens** gets the AI again, unless the switch is off.

### Office hours
The AI answers around the clock. Office hours (B · 23) only change the handover holding message and the "Needs human" alert.

### Custom instructions
Free text, up to 2,000 characters, in Bangla or English: "how we talk, what we never promise". It is appended to the system prompt **below** the fixed rules, so it can never override them (rule 1, rule 22, no figures outside the facts).

### Test console
B · 23's test console runs the same pipeline as a dry run. It shows the answer and "why this answer" (the facts used) and **never sends**.

### Privacy (rule 20)
Prompts and logs never carry a full phone number, an address line or payment details. This is the same redaction the AI draft already uses (`InboxReplyContext`).

### Metrics (B · 23 stat cards)
Handled by AI (7 days), handed to humans (with reasons), and median first reply time, AI vs humans. **CSAT is not in stage 1:** there is no rating capture, so the card shows "not collected yet", never a made-up figure.

## Data (one concern per migration)
- **`conversations`:**
  - `ai_mode` enum: `auto` (follow settings) or `off`;
  - `ai_paused_until` timestamp, nullable;
  - `ai_handover_reason` string, nullable;
  - `ai_handed_over_at` timestamp, nullable.
- **`conversation_messages`:** the author kind gains `ai`. An AI message stores the model, the facts used (redacted) and the confidence.
- **Settings** (`inbox.ai_auto_reply.*`, audited, `settings.manage_integrations`): enabled; channels; skills; handover rules and threshold; order-value limit; `resume_hours`; tone; language; office hours; custom instructions.

## Build order (stage 1)
1. Figma additions (below).
2. Settings API, then migrations, then the `AutoReplyToConversation` job (debounce, gates, skills, guard, send through `SendReply`'s queue), then the handover action, then the pause and resume hooks in `SendReply`, `SendQuickReply` and Take over.
3. Admin screens: B · 23 settings page, and the Inbox chips, tabs, banner and header switch.
4. Tests:
   - every gate;
   - idempotency;
   - loop guard;
   - window `closed` / `human_agent` / `template_only` → no send;
   - a figure outside the facts → handover;
   - a role test returning 403 for each new endpoint (rule 21).

## Figma frames (drawn 2026-11-28)
Admin file `PWZp5VzEgEEf5N2Y38lGIh`, page 07, section `08 · Inbox — AI auto-reply (2026-11-28)` `678:53070`, to the right of the Channels section `623:50926`. Each frame is a clone of an approved frame, edited, so every component, token and text style stays linked.

| Frame | Id | Based on | What changed |
|---|---|---|---|
| B · 45 AI auto-reply · Settings | `678:53072` | B · 23 `241:43633` | Route Integrations › AI › Auto-reply. The CSAT card shows "Not collected yet". Live chat and Instagram rows are "Not available yet" (off, dimmed). The handover card gains a row: **Resume AI after staff reply (12 h, 1–72)** · Confidence threshold 75% · Order value limit ৳10,000, plus an explanatory note. A new **Custom instructions** card (2,000 characters, Bangla or English). The test console says "Dry run — nothing is sent". |
| B · 42 AI assistant · Auto-reply on | `678:53248` | B · 42 `536:82215` | "Suggest only" becomes "Suggest only — one exception" (the Inbox auto-reply), with a link to Auto-reply. The feature row is renamed "Inbox replies", and the spend line "Inbox drafts + auto-reply". |
| B · 46 Inbox · AI replied (auto) | `678:53407` | B · 35 `539:83211` | An AI bubble marked "sent automatically". The header shows an **AI on** chip and a **Turn off** button. |
| B · 46 Inbox · AI paused — staff replied | `678:53487` | B · 35 | AI bubble → staff bubble → system line "AI paused … resumes 10:45 pm". The header shows an **AI paused** chip and a **Hand back to AI** button. |
| B · 46 Inbox · Handed over to a person | `678:53567` | B · 35 | `HandoverBanner` (Take over / Assign), the AI's Bangla holding message, a system line with the reason, and a "Needs human · AI off" chip. |

| B · 47 Inbox · Premium | `681:54662` | B · 22 `241:43115` | The user-friendly, premium Inbox (owner request 2026-11-28), described below. |

**What B · 47 changes in the Inbox.**
- **Conversation list:**
  - Triage groups: **Needs you** (with how long the customer has waited), **AI handling** and **Resolved today**.
  - Channel filter chips: All channels · WhatsApp · Messenger.
  - Each row shows a channel badge, an AI-state chip with a matching icon (headset for a person, robot for AI) and an unread count.
- **Conversation list header and rows (second pass, 2026-11-28):**
  - The title carries a live summary ("23 open · 2 need you · avg first reply 8 sec").
  - Tabs are `AdminTab` with counts: All · Mine · Needs you · AI.
  - A "Showing 6 of 23" count, and a sort control (Waiting longest).
  - A Needs-you row shows "Waiting 2m" with the headset icon. The preview is prefixed **AI:** or **You:** when the last message was ours.
  - The order number appears as a chip when the conversation is linked to an order, and the assignee's avatar (XS) sits beside the time.
  - Unread and selected rows have a 3px brand accent bar on the left.
  - The hover state swaps the time for Assign · Resolve · More.
  - A "Load 17 more" footer.
  - The rows are detached in this frame only; `ConversationRow` itself is unchanged, and the code is the source when it is built.
- **`ChatComposer` component fixed (`202:1560`, 2026-11-28):** the window hint used to share the toolbar with **Send** and pushed it out of the 480px box. Send was invisible in B · 22 too. Now:
  - the toolbar fills the box, with a spacer so Send pins right;
  - the window hint and "Ctrl + Enter to send" sit on their own line underneath.
- **Thread:**
  - The header shows a masked phone number and district (rule 20).
  - Below it, a status strip: channel, reply window with hours left, and AI state.
  - A "Today" day divider.
  - The composer hint says when the reply window closes.
- **Customer panel:**
  - A profile card: avatar, channel, preferred language.
  - Tags: Repeat customer · Pays COD · district.
  - Stat tiles: Orders · Delivered · Lifetime.
  - A **Risk** block that keeps **our risk score** (timestamped) and the **courier record** ("Not connected" until a merchant account exists) as separate rows, never merged (rules 24, 33b).
  - The last order and the quick actions.

**Channel shown for every customer** (owner request 2026-11-28): every conversation row and every thread header carries a `ChannelBadge` (`202:1374`, WhatsApp / Messenger). The reply-window chip no longer repeats the channel name. Each row's second chip shows the AI state: AI replied, AI paused, or Needs human.

## Open — verify before go-live
Checked in F0 (2026-11-29). Sources and quotes are in `docs/_research/meta-messaging-policy-2026.md`.

- **WhatsApp AI providers: verified.**
  - What the terms say: Meta Terms for WhatsApp Business Platform §4.7 (last modified 2026-09-23) bar AI providers only where AI is the "primary (rather than incidental or ancillary) functionality". Our shop bot is incidental, so it is **allowed**.
  - **New obligation:** WhatsApp Platform data must not be used "to create, develop, train, or improve" any AI model, except fine-tuning a model for our exclusive use. Before go-live, confirm the AI provider does not train on our API traffic.
  - The 2026-01-15 effective date is from press only.
- **WhatsApp escalation: verified, and mandatory.** The policy requires "prompt, clear, and direct escalation paths" (e.g. in-chat human agent transfer). Handover and Take over satisfy it; say so in the reply copy.
- **Bot disclosure.**
  - Messenger, verified: "When required by applicable law, automated chat experiences must disclose…". Meta recommends disclosure as best practice.
  - WhatsApp: no disclosure rule.
  - Whether Bangladeshi law requires it: **UNVERIFIED**.
  - Recommendation: a disclosure line, on by default.
- **Messenger 30-second rule: verified, new.** "Automated bots must respond to user input within 30 seconds."
  - Set the Page to *hybrid* (Page Settings › Advanced Messaging) at go-live.
  - Keep debounce + generation + typing delay under about 25 s, or hand over.
- **HUMAN_AGENT: verified.** It needs **App Review and Business Verification**, and is only for a human resolving an issue the 24 h window could not. Auto-reply never uses it — already true.
- **WhatsApp cost: verified.** Every AI reply is a billable *service* message past 1,000 per number per month (since 2026-10-01).
- Stage 2 (orders in chat) gets its own spec once stage 1 ships.

## Built (stage 1, 2026-11-28)

**Backend:**
- Migration `2026_12_18_100000`: `ai_mode`, `ai_paused_until`, `ai_handed_over_at`, `ai_handover_reason`.
- Inbox domain:
  - services `AutoReplySettings`, `AutoReplyGate`, `TypingIndicator`;
  - actions `QueueAiReply`, `HandOverConversation`, `SetConversationAi`, `UpdateAutoReplySettings`;
  - the event `CustomerMessageReceived`;
  - typing support on the drivers (`ShowsTypingIndicator`);
  - the withdraw/sent logic in `SendInboxMessage`;
  - the pause in `SendReply`.
- Ai domain: `AutoReply/AutoReplyToConversation` (job), `AutoReplyWriter`, `ScheduleAutoReply` (listener).
- API: see `docs/api/inbox.md` › AI auto-reply.
- Tests: `tests/Feature/Ai/InboxAutoReplyTest.php`, covering:
  - the gates;
  - the debounce/burst;
  - idempotency;
  - each handover;
  - the loop guard;
  - no answer outside the window or with HUMAN_AGENT;
  - the pause and withdraw;
  - the typing calls on both channels;
  - the 403 role matrix.

**Admin:**
- Integrations › AI › Auto-reply (`/integrations/ai/auto-reply`).
- Inbox:
  - the AI chip in the list and header;
  - Take over / Turn off / Turn on / Hand back;
  - AI bubbles marked "AI · sent automatically · N% sure", for staff only;
  - the "AI is typing…" bubble;
  - the handover banner and the AI system lines.

**Second pass (2026-11-28):**
- Shop facts:
  - matching products, with price, stock and link;
  - the delivery rate card, and the zone of the district the customer named.
- Settings:
  - skills switches;
  - tone and language;
  - office hours, used in the holding line ("our team is away and will reply tomorrow at 10:00 am").
- The test console (dry run).
- 7-day stats: chats handled, median first reply for AI vs humans, top handover reasons.
- The settings page rebuilt to match B · 45 `678:53072`:
  - four stat cards;
  - Channels with the master switch;
  - What it may answer;
  - Knowledge sources;
  - Hand over (trigger chips; Tone, Language, Office hours, Resume and Confidence selects);
  - Custom instructions;
  - the chat-style Test console on the right.

**Differences from the frame:**
- The master on/off switch sits in the Channels card header. The frame has none, but the backend needs it.
- Product recommendations is shown as "Not available yet". The recommendation resolver is not wired to the AI yet.
- Knowledge sources lists what the AI really reads: Catalogue, Delivery rate card and Custom instructions. "Store policies & FAQ" is shown as "not read yet", instead of the frame's Store policies, FAQ and Courier zones, which the AI does not read.
- The "Order over ৳N" trigger and select are left out. That trigger belongs with stage 2's order taking.
- Conversation log links to the Inbox.

**Knowledge base (2026-11-28, owner request):**
- What it is: the owner's own articles, which the AI answers from and whose figures it may quote. See `docs/api/inbox.md`.
- Admin: a Knowledge base card on the settings page, listing articles with add, edit, delete and an on/off switch for each.
- Knowledge sources: the card's first row now counts active articles. The frame's "Store policies & FAQ" row is replaced by the knowledge base.
- Figma: there is no frame for it yet; it is styled like the B · 45 cards.

**Still not built:**
- Product recommendations as a skill.
- The "order over ৳N" trigger.
- An AI tab with a count in the Inbox list (the chips show the state).
