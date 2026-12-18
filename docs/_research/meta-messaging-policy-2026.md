# Meta messaging policy for the inbox (F0) — Messenger, Instagram, WhatsApp

**Task:** F0 in `docs/_design/10-inbox-free-replies.md` §5. **Read:** 2026-11-29. **Scope:** what the inbox may do on Messenger, Instagram and WhatsApp, both under Meta's policy and in the API, for every P10 feature.

**Method:** primary Meta sources only, read on 2026-11-29:
- developers.facebook.com, including the new `/documentation/…` tree and its `.md` and `llms.txt` copies;
- whatsappbusiness.com/policy;
- facebook.com/legal (WhatsApp Business Platform terms).

Press and vendor blogs are named only where Meta's own page was not reachable, and they are marked as such. Several legacy `/docs/messenger-platform/…` pages, including the message-tags page and the Send API reference, render only a login shell to an automated reader. Where that happened, the newer `/documentation/business-messaging/…` page was read instead.

**Confidence:**
- **High:** a primary Meta page says it.
- **Medium:** a primary page implies it, or two primary pages have to be combined.
- **Low / UNVERIFIED:** no primary source was found.

No Meta app, Page, Instagram account or WhatsApp Business Account exists yet (2026-11-29). **Nothing here was confirmed by a live API call.**

---

## Executive summary

| Feature | Verdict |
|---|---|
| **AI auto-reply** (09) | **Allowed** on all three channels, inside the 24 h window only. Three conditions apply. **WhatsApp:** a human escalation path is mandatory, and WhatsApp data must not train or improve any AI model; our AI is incidental to the shop, so the general-purpose-AI ban does not hit it. **Messenger:** an automated bot must answer within **30 s**, or the Page has to be set to *hybrid*. **Disclosure:** required only "when required by applicable law"; Meta recommends it as best practice everywhere. |
| **Free saved-reply answers** (F2) | **Allowed** inside the window, under the same rules as the AI. They are free of LLM tokens, but **not free of Meta charges on WhatsApp**: each one is a *service* message, and only the first 1,000 per phone number per month are free (since 2026-10-01). |
| **Welcome message** (F3) | **Allowed.** It replies to an inbound message: Messenger `RESPONSE`, WhatsApp service message. The same WhatsApp cost applies. |
| **Follow-up reminders** (F8) | **Allowed on Messenger, including promotional content.** Meta: "Messages sent within the standard messaging window may contain promotional content." They must go as `messaging_type: UPDATE` (proactive), **not** `RESPONSE`. **WhatsApp:** no prohibition found; a free-form message is legal inside the window. **Discount in the reminder:** allowed inside the window, never with a tag outside it. |
| **Broadcasts to recent chatters** (F9) | **Allowed on Messenger and Instagram** to people whose 24 h window is still open, as `UPDATE`. Outside the window, promotional content is never allowed through a tag; only Meta's paid, opt-in *Marketing Messages* can carry it. **WhatsApp:** free-form is fine inside the window; outside it, only an approved **marketing** template with marketing opt-in. |
| **Comment public replies** (F6) | **Allowed.** `POST /{comment-id}/comments`, with the MODERATE task and `pages_manage_engagement` (which depends on `pages_read_user_content`). Needs App Review, because commenters do not hold app roles. |
| **Comment private replies** (F6/F7) | **Allowed, but limited:** one message to the commenter, within **7 days** of the comment. The chat continues only if they answer (then the normal 24 h window). **750 calls/hour** per Page / IG account for posts and reels. |
| **Hiding / deleting comments** | **Allowed.** Facebook: `POST /{comment-id}` with `is_hidden`, and `DELETE /{comment-id}`, using `pages_manage_engagement` + `pages_read_user_content`. Instagram: `POST /{ig-comment-id}` (hide), `DELETE`, with `instagram_manage_comments`. The exact parameter permission for Facebook hide is **medium** confidence. |
| **Liking a comment as the Page** | **Allowed (Facebook).** `POST /{object-id}/likes`, with `pages_manage_engagement` and the CREATE_CONTENT task; comments are a supported object. **Instagram: UNVERIFIED** — no like-comment endpoint was found. |
| **Instagram DMs** (F7) | **Allowed:** 24 h window, Human Agent 7 days, typing and seen (since 2025-09-23), text ≤ 1,000 bytes. On our Page-token path the IG account **must be linked to the Page**. Instagram Login (no Page) also exists, with different permission names. |
| **HUMAN_AGENT** | **Still valid** (7 days) on Messenger and Instagram. It **requires App Review plus Business Verification** (now confirmed), and is only for a human resolving an issue the 24 h window could not. CONFIRMED_EVENT_UPDATE, ACCOUNT_UPDATE and POST_PURCHASE_UPDATE were **deprecated on 2026-03-27** and return error 100 from **2026-04-27**. |
| **WhatsApp promotional inside the window** | **Not prohibited by any page read**, so medium confidence it is allowed. Every non-template reply is billed as *service*. Outside the window, a discount is **marketing** (≈৳8.93), never utility: a utility template with a promo is recategorised as marketing. |

---

## Q1. Messenger: window, promotion, tags, bots

**1.1 The 24 h standard messaging window.**
- **Window length — high confidence.** "For most user actions, it lasts 24 hours." A first message from a Click-to-Messenger ad extends it to up to 7 days.
  - Source: <https://developers.facebook.com/documentation/business-messaging/messenger-platform/policy.md> (also `/docs/messenger-platform/policy/policy-overview`), read 2026-11-29.

**1.2 Promotional content inside the window — high confidence.** "Messages sent within the standard messaging window may contain promotional content."
- Source: the policy page above.
- The send guide defines three message types:
  - **Response:** "The message you are sending is a response to a received message."
  - **Updates:** "The message you are sending is being sent proactively and is not in response to a received message." Both Response and Updates may be promotional or non-promotional.
  - **Tagged Message:** sent outside the window, and "may not be used to send promotional content".
  - Source: <https://developers.facebook.com/documentation/business-messaging/messenger-platform/send-messages.md>, read 2026-11-29.
  - So a follow-up or broadcast (proactive) is `UPDATE`, and a reply to the customer is `RESPONSE`.
- **Outside the window**, promotion goes through Sponsored Messages, One-Time Notifications, or the paid opt-in Marketing Messages product. Those are not in our scope.

**1.3 Tags.**
- **Deprecated — high confidence.** Changelog entry of 2026-03-27: Meta "deprecated Message Tags CONFIRMED_EVENT_UPDATE, ACCOUNT_UPDATE, and POST_PURCHASE_UPDATE". Requests that use them return **error 100 from 2026-04-27**.
  - Sources: <https://developers.facebook.com/docs/messenger-platform/changelog> and the send guide above, read 2026-11-29.
  - The replacement for order updates is Messenger **Utility Messages** (templates; image support since 2025-09-29, named parameters since 2026-03-06).
- **Human Agent — high confidence.**
  - What it does: "allows a business representative to manually respond to a person's messages within a 7-day period" (send guide).
  - Feature reference: "Brands and human agent platform providers can use the `human_agent` tag to respond to user messages" on Messenger and Instagram, for 7 days after the user's last message. Allowed usage: "Provide human agent support in cases where a user's issue cannot be resolved in the standard messaging window."
  - Requirements: "requires successful completion of the App Review process before your app can access live data" and "is only available with business verification."
  - Source: <https://developers.facebook.com/docs/features-reference/human-agent>, read 2026-11-29.
  - **Whether "human-sent only" is written as an explicit ban on automated sends — UNVERIFIED** on a primary page. "Manually respond" and "human agent support" make that the clear intent. Vendor blogs say Meta detects and punishes bot use of the tag.

**1.4 Automated experiences.**
- **Disclosure — high confidence.** "When required by applicable law, automated chat experiences must disclose that a person is interacting with an automated service." Meta also recommends "informing users when they're interacting with an automated chat as best practice."
  - Source: the policy page.
  - No EU-specific Messenger rule was found on the page. Whether Bangladeshi law requires disclosure is **UNVERIFIED** (no source found).
- **Responsiveness — high confidence.** "Automated bots must respond to user input within 30 seconds." This applies to Pages classified as automated. A *hybrid* or *human* experience is set at Page Settings › Advanced Messaging.
  - Source: the policy page.
- **Human escalation:** recommended, not mandated, for Messenger. It is mandated for WhatsApp (Q4).

## Q2. Instagram messaging

**2.1 Two setups — high confidence.**
- **Instagram API with Instagram Login** "serves Instagram professional accounts without requiring a linked Facebook Page".
  - Permissions: `instagram_business_basic`, `instagram_business_manage_messages` and `instagram_business_manage_comments`.
  - Host: `graph.instagram.com`.
- **Facebook Login** "serves Instagram professional accounts linked to a Facebook Page" (Page **required**). Messaging there is "Supported through Messenger Platform" (Messenger API for Instagram).
- Source: <https://developers.facebook.com/docs/instagram-platform/overview>, read 2026-11-29.
- So a Page link is still required in 2026 **only** on the Facebook Login / Messenger path, which is the one our `InstagramDriver` uses.

**2.2 Window and Human Agent — high confidence.**
- "For most user actions, it lasts 24 hours." Up to 7 days after a Click-to-Direct ad.
- "your app can tag the response to use the separate 7-day Human Agent window."
- Source: <https://developers.facebook.com/docs/instagram-platform/instagram-api-with-instagram-login/messaging-api>, read 2026-11-29.
- Human Agent on Instagram has the same App Review and Business Verification gate (feature reference above). In App Review, Meta wants to see "thread ownership transfers to the inbox and the agent can use the inbox to reply to end users" (Instagram human-agent-escalation page).
- Not available for the IG Messaging API: Sponsored messages, One-Time Notifications and news messaging (policy page).

**2.3 Sender actions — medium-high confidence.**
- Changelog 2025-09-23: typing and `mark_seen` sender actions became available for Instagram.
- Reactions (`react`/`unreact`) arrived 2025-12-02, and replies to a specific message 2025-12-19.
- The Handover Protocol is **no longer supported for Instagram** (2025-10-23); the Conversation Routing API replaces it.
- Source: the Messenger Platform changelog, read 2026-11-29.

**2.4 Permissions and webhook fields — high confidence.**
- Source: <https://developers.facebook.com/documentation/instagram-platform/webhooks/fields>, read 2026-11-29.
- **Messenger API for Instagram (our path)**, "Set B" = `instagram_basic`, `instagram_manage_messages`, `pages_manage_metadata`, `pages_read_engagement`, `pages_show_list`:
  - covers the fields `messages`, `message_reactions`, `messaging_postbacks`, `messaging_referral`, `messaging_seen`, `messaging_handover`, `standby`, `messaging_policy_enforcement`, `response_feedback`;
  - echoes come inside `messages`;
  - `comments` and `live_comments` are **"Not supported"** on this path.
- **Instagram comments over Facebook Login**, "Set A" = `instagram_basic`, `instagram_manage_comments`, `pages_manage_metadata`, `pages_read_engagement`, `pages_show_list`. Mentions are in the same set.
- **Instagram Login:** `instagram_business_basic` + `instagram_business_manage_messages` / `_comments`.
- The webhook object name (`instagram`) is not printed on the fields page: medium confidence, based on our driver's earlier read.

**2.5 Access level — high confidence.**
- **Standard** if your app serves "Instagram professional accounts you own or manage". **Advanced** if it serves accounts you don't own or manage. "Some features may not work properly until your app has been granted Advanced Access" (messaging API page).
- In general, Standard Access permissions "can only be requested from app users who have a role on the requesting app". Advanced Access "must be approved … through the App Review process", and "Business Verification is required to get Advanced Access".
  - Source: <https://developers.facebook.com/docs/graph-api/overview/access-levels>, read 2026-11-29.
- **Whether a shop running its own app on its own Page/IG can message real customers on Standard Access is UNVERIFIED.**
  - The private-replies page states that "Standard Access apps can only access data for people who have a role on the app". Customers have no role, so **plan for App Review and Business Verification**.

## Q3. Comments

**3.1 Facebook Page `feed` webhook — high confidence.**
- Field `feed`: "nearly all changes to a Page's feed, such as Posts, shares, likes, etc."
- `value` keys:
  - `from {id, name}`, `post_id`, `comment_id`, `parent_id`, `created_time`, `message`, `reaction_type`;
  - `item` (enum incl. `comment`, `post`, `reaction`, `share`, `status`, `photo`, `video`);
  - `verb` (enum: `add`, `block`, `edit`, `edited`, `delete`, `follow`, `hide`, `mute`, `remove`, `unblock`, `unhide`, `update`).
- Sent for comments on Ad Posts, but not for Ad Posts themselves.
- Permissions: `pages_manage_metadata` (granted by an admin with MODERATE) and `pages_show_list`. The Page must install the app with `POST /{page-id}/subscribed_apps?subscribed_fields=feed`.
- Sources:
  - <https://developers.facebook.com/docs/graph-api/webhooks/reference/page>;
  - <https://developers.facebook.com/documentation/pages-api/webhooks-for-pages.md>.
  - Both read 2026-11-29.
- **Whether `from` is omitted for commenters without App Review / `pages_read_user_content` Advanced Access — UNVERIFIED.**

**3.2 Private replies, Facebook — high confidence.**
- Request: `POST /{page-id}/messages` with `recipient: {comment_id}` (or `post_id`), using a Page token from someone with the MESSAGING task, plus `pages_messaging`.
- Rules:
  - "The message must be sent within 7 days from when the post or comment was created."
  - "Only one message can be sent to the person who commented."
  - "Only when a person responds to the private message can you continue the conversation within the 24-hour messaging window."
  - "All message types available for the Send API are available for private replies."
  - Not to another Page.
- Source: <https://developers.facebook.com/docs/messenger-platform/discovery/private-replies>, read 2026-11-29.
- The page does not say whether "one" means one per comment or one per person across several comments; **we must assume one per comment, and at most one open private-reply thread per person.** Medium confidence.

**3.3 Public reply, hide, delete, like — Facebook.**
- **Reply — high confidence.** `POST /{object-id}/comments` (where the object is the comment) needs "A Page access token requested by a person who can perform the `MODERATE` task on the Page" and "The `pages_manage_engagement` permission". The comment's `can_comment` field tells whether a reply is possible.
  - Source: <https://developers.facebook.com/docs/graph-api/reference/object/comments/>, v27.0, read 2026-11-29.
- **Hide / delete — medium confidence.** Update a comment with `POST /{comment_id}`; the `is_hidden` field is "Only applicable to Page comments". Delete with `DELETE /{comment_id}`.
  - Source: <https://developers.facebook.com/docs/graph-api/reference/comment>, read 2026-11-29.
  - The reference does not name the permission. The permission reference does:
    - `pages_manage_engagement` "allows your app to create, edit and delete comments posted on the Page" (depends on `pages_read_user_content`, `pages_show_list`);
    - `pages_read_user_content`'s allowed usage includes "Delete comments posted by users on your Page".
    - Source: <https://developers.facebook.com/docs/permissions/reference>, read 2026-11-29.
- **Like as the Page — high confidence.** `POST /{object-id}/likes` ("Comment" is in the supported list), with the CREATE_CONTENT task and `pages_manage_engagement`.
  - Limits: "The object must not have already been liked by the Page." Liking a Page review is not supported.
  - Source: <https://developers.facebook.com/docs/graph-api/reference/object/likes>, read 2026-11-29.
- **Reading comments.** The Pages guide lists `pages_manage_engagement`, `pages_read_engagement`, `pages_read_user_engagement` and the MODERATE + CREATE_CONTENT tasks.
  - Source: <https://developers.facebook.com/docs/pages-api/comments-mentions>.
  - `pages_read_user_engagement` is a name that appears **only** on that page. **UNVERIFIED** whether it is a real, separate permission.

**3.4 Instagram comments — high confidence.**
- Endpoints:
  - `GET /{ig-media-id}/comments`;
  - reply: `POST /{ig-comment-id}/replies` with `message`;
  - hide/unhide: `POST /{ig-comment-id}` (the doc does not print the `hide` parameter on the fetched view; `hide=true` is **medium** confidence);
  - delete: `DELETE /{ig-comment-id}`;
  - disable comments on a media item: `POST /{ig-media-id}`.
- Permissions:
  - Facebook Login: `instagram_basic`, `instagram_manage_comments`, `pages_read_engagement`. If the user holds a Business Manager role on the Page, also `ads_management` and `ads_read`.
  - Instagram Login: `instagram_business_basic`, `instagram_business_manage_comments`.
- Meta: "We strongly recommend using webhooks to prevent rate limiting."
- Source: <https://developers.facebook.com/docs/instagram-platform/comment-moderation>, read 2026-11-29.
- **Private replies on Instagram:**
  - Request: `POST /{ig-id}/messages` with `recipient: {comment_id}`, within **7 days** (Live: during the broadcast only).
  - "Only one message can be sent to the commenter". A follow-up is allowed only after they respond, within 24 h of that response.
  - Works on posts, reels, stories, Live and ad posts. The reply lands in Requests if they don't follow the account.
  - Permissions (Facebook Login): `instagram_basic`, `instagram_manage_comments`, `pages_read_engagement`, and `instagram_manage_messages` for the reply itself.
  - Source: <https://developers.facebook.com/docs/instagram-platform/private-replies>, read 2026-11-29.
- **Liking an Instagram comment as the business: no endpoint found — UNVERIFIED** (treat it as unsupported).

**3.5 Spam detection of repeated public replies** — AiPraktor's "variants so Facebook doesn't see the same sentence" — **UNVERIFIED**. No Meta page states such a rule. Varying the text costs little and is harmless.

## Q4. WhatsApp Business Platform

**4.1 Window — high confidence.**
- "You may reply to a user message without use of a Message Template". "Outside the 24-hour customer service window, you may only send messages via approved Message Templates."
- "You may only initiate conversations using an approved Message Template."
- Source: <https://whatsappbusiness.com/policy/> (Business Messaging Policy, "Last updated: September 23, 2026"), read 2026-11-29.
- **Promotional content inside the window:** the policy neither allows nor forbids it explicitly. **Medium confidence it is allowed.**
  - Per-user-limits page: "Marketing messages sent within this window do not count towards the limit". Meta therefore expects marketing inside open windows.
  - Messages are billed by type, not content: a non-template message is *service*.

**4.2 Automation and escalation — high confidence.**
- Automation is allowed, but businesses "must also have available prompt, clear, and direct escalation paths". Examples include "In-Chat Human Agent transfer", phone, email and web support.
- No automation-disclosure requirement on the policy page.
- Source: the policy page.

**4.3 AI providers — high confidence on the text, medium on its application to us.**
- Meta Terms for WhatsApp Business Platform, §4.7, "Last Modified: September 23, 2026": providers and developers of AI/ML (incl. LLMs and generative AI) may not use the platform, directly or indirectly, to offer those technologies "when such technologies are the primary (rather than incidental or ancillary) functionality being made available for use", as Meta decides.
- A business "may retain an AI Provider as your Solution Provider", but "you may not directly or indirectly allow WhatsApp Business Platform Data … to be used to create, develop, train, or improve any machine learning or artificial intelligence systems", except "to fine-tune an AI Model that is for your exclusive use".
- §4.1(b) bars sharing platform data with third parties, except a Solution Provider acting under the terms.
- Source: <https://www.facebook.com/legal/Meta-Terms-for-WhatsApp-Business-Platform> (redirected from whatsapp.com/legal/business-solution-terms), read 2026-11-29.
- Press reports date the clause **2026-01-15** for existing users (TechCrunch 2025-10-18), and say Meta told TechCrunch it targets AI-model providers distributing assistants, not businesses using AI for customer service. That is a secondary source; the primary text does not give a date.
- **Our shop bot, which answers about our products and orders, is incidental to selling toys, so it is allowed.**

**4.4 Pricing — high confidence.** Source: <https://developers.facebook.com/docs/whatsapp/pricing>, read 2026-11-29. This matches `agent4-bd-market-and-payments.md` §4.7–4.9.
- **Model:** per message, since 2025-07-01. Charged only when delivered.
- **Service messages:** "Any non-template message not powered by the Meta Business Agent Platform", and they "can be powered by a 3rd-party AI solution or people". Rules: "Each business phone number has one free tier of 1,000 delivered service messages per month". "Meta charges as of the 1,001st service message per month". Charging resumed **2026-10-01**.
- **Utility inside an open window:** charged again from 2026-10-01.
- **Click-to-WhatsApp ad window:** Meta charges for nothing inside it, except Meta Business Agent messages.
- **Bangladesh, from 2026-10-01:** moved out of "Rest of Asia Pacific". Utility and authentication rates decreased, and a new auth-international rate applies. Our BD rates (marketing ≈ $0.0732, utility / service ≈ $0.0037) are agent4's 2026-11-07 calculator read. **The post-2026-10-01 BD utility figure should be re-pulled before budgeting.**

**4.5 Template categories — high confidence.**
- Utility templates are "typically triggered by a user action or request" and must be "non-promotional".
- Mixed content ("an order update with a promo") is treated as **marketing**.
- Abandoned-cart reminders are marketing "even if requested by users". "% off your next order" is marketing.
- A misused utility template is recategorised to marketing with 1 day's notice, or immediately after a warning.
- Source: <https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/template-categorization.md>, read 2026-11-29.

**4.6 Marketing frequency — high confidence.**
- A per-user marketing limit "adapts automatically over time based on a person's recent engagement levels".
- A blocked send fails with **131049**. "wait at least 24 hours before attempting to resend".
- Messages sent within an open window do not count toward the limit.
- No marketing templates to US numbers.
- Source: <https://developers.facebook.com/documentation/business-messaging/whatsapp/templates/marketing-templates/per-user-limits.md>, read 2026-11-29.

**4.7 Opt-in — high confidence.**
- Contact people only if they gave their number or username **and** "opt-in permission confirming they want messages or calls from you". Separate opt-in per message category, plus clear opt-out instructions, are best practice.
- Regulated verticals may not message people under 18. Toys are not a regulated vertical.
- Source: the policy page.

## Q5. Rate limits for queue design

| Channel | Limit | Source (read 2026-11-29) |
|---|---|---|
| Messenger Send API | **300 calls/s per Page** (text, links, reactions, stickers); 10/s (audio, video); "rate limited if too many messages are sent to a single thread" | `…/messenger-platform/overview/rate-limiting.md` |
| Messenger, daily | "Calls within 24 hours = 200 * Number of Engaged Users" | same |
| Messenger, high volume | **> 40 messages/s** from a Page: inbox display and sending restricted until volume drops | same |
| Conversations API | 2 calls/s per Page / IG account | same |
| Instagram Send API | 300/s per IG professional account (text); 10/s (media) | same |
| Instagram high volume | > 72,000 messages sent and received → same restriction | same |
| Private replies | **750 calls/hour** per Page / IG account (posts, reels); 100/s (IG Live) | same |
| WhatsApp throughput | **80 mps per number** by default, auto-upgrade to 1,000; error **130429** when exceeded; a pair rate limit exists (number not stated) | <https://developers.facebook.com/docs/whatsapp/throughput> |
| WhatsApp messaging limit | Unique users reached **outside** a window in a rolling 24 h: 250 → 2,000 → 10,000 → 100,000 → unlimited, **per business portfolio**. In-window replies appear not to count. | <https://developers.facebook.com/docs/whatsapp/messaging-limits> |

**For our queues:** our volumes are orders of magnitude below every per-second cap. The binding limits are these:
- **40 msg/s** on a Messenger Page. Throttle a broadcast to ≤ 20/s.
- **750 private replies/hour.** Throttle comment auto-private-replies per Page.
- **250 unique out-of-window WhatsApp recipients/day**, until the portfolio is verified or scaled. This affects templates and retargeting, not the inbox.
- **131049** on WhatsApp marketing. Never retry within 24 h.

## Q6. Contradictions with our code and docs

1. **HUMAN_AGENT app review.**
   - `docs/api/inbox.md` (§ Verified vs assumed, 2026-11-15 and 2026-11-16) and `MessengerDriver.php` say whether it needs review "could NOT be confirmed".
   - **Now confirmed:** App Review **and** Business Verification (feature reference).
   - The switch stays off by default. Its help text should say "requires" instead of "may require".
2. **`messaging_type` for proactive sends.** `MessengerDriver` and `InstagramDriver` send every message as `RESPONSE`. Meta defines proactive in-window messages as **Updates** (`UPDATE`). Follow-ups (F8) and broadcasts (F9) should send `UPDATE`; replies and auto-replies stay `RESPONSE`. Welcome and auto-answers reply to a message, so `RESPONSE` is right.
   - The literal value `UPDATE` is printed in the legacy reference, which did not load; the new page names the type "Updates". Medium confidence on the exact string.
3. **"Free" on WhatsApp.** Doc 10 (F2, F3, F8) says replies are "sent free". They are free of **LLM tokens** only. On WhatsApp every non-template reply — AI, saved reply, welcome or follow-up — is a billable *service* message past 1,000 per number per month (since 2026-10-01). The analytics "AI spend saved" (F10) must not present Meta charges as zero.
4. **Messenger 30-second rule.** 09's AI debounce is 8 s, plus the LLM call and `TypingDelay`. An *automated* Page that answers late breaches "Automated bots must respond to user input within 30 seconds".
   - **Go-live step:** set the Page to *hybrid* in Page Settings › Advanced Messaging.
   - In addition, cap the AI path (debounce + generation + typing delay) at about 25 s, or hand over.
5. **Instagram comments need a second permission set.** `InstagramDriver` rides the Messenger path, where `comments` webhooks are **not supported**. F7 comments need the Facebook Login "Set A" (`instagram_manage_comments` etc.) subscribed through the Instagram webhook object, on the same Page-linked account. — **built 2026-12-18** (owner decision): Instagram comments come into the Comments inbox through "Continue with Facebook" (`instagram_manage_comments` added to the Instagram scopes), `InstagramCommentParser` + `InstagramCommentsDriver`. The `comments` field must still be subscribed on the app's Instagram webhook object in the App Dashboard. Instagram Login (`instagram_business_*`) is not built. See docs/api/inbox.md, "Instagram comments".
6. **Retired tags.** None of our code uses CONFIRMED_EVENT_UPDATE, ACCOUNT_UPDATE or POST_PURCHASE_UPDATE (`grep`, 2026-11-29). Order updates on Messenger need **Messenger Utility Messages** (templates) — built 2026-12-18 (docs/api/inbox.md, "Messenger utility messages").
7. **Click-to-ad windows are not modelled.** Messenger and Instagram windows extend up to 7 days after a click-to-ad first message; WhatsApp's free entry point is 7 days. `ReplyWindow` assumes 24 h. That is conservative (it never over-sends), so nothing breaks.
8. **WhatsApp AI and data.** 09 does not mention that WhatsApp Platform data must not train or improve any AI model (§4.7). The AI provider must be used on no-training terms, and our own learning loop (F4) must stay non-ML (it is: rule matching).
9. **"Meta does not charge a failed template"** (`inbox.md`, assumed). **Now confirmed:** charges apply only when a message is delivered.

---

## Implications for our build

1. **F9 broadcasts (Messenger / Instagram).**
   - Audience: people whose last inbound message is **< 23 h** old at send time. Re-check per recipient in the send job, as F8 does with `window_closing`.
   - Send as `messaging_type: UPDATE`. Never tag a broadcast.
   - Throttle to ≤ 20 msg/s per Page.
   - Keep the store-wide frequency cap.
   - Add an opt-out line, e.g. "Reply STOP to stop offers". Messenger's policy does not demand it; WhatsApp's best practice does, and it protects the block rate.
2. **F9 on WhatsApp.**
   - Inside the window, free-form is allowed.
   - Outside it, only a **marketing** template to customers with marketing opt-in (the retargeting engine already enforces this).
   - Handle **131049** with no retry for 24 h.
3. **F8 follow-ups.**
   - Switch them to `UPDATE`.
   - A discount is allowed inside the window, but it must be a real coupon (rule 1).
   - Never send a reminder or a discount with HUMAN_AGENT.
   - WhatsApp reminders count toward the service-message bill.
4. **AI and automatic replies.**
   - Add an optional disclosure line, on by default, e.g. "🤖 Automatic reply — type 'agent' for a person", in both languages. It is Meta's best practice, a cheap safeguard against unverified local law, and doubles as WhatsApp's mandatory escalation path.
   - Keep handover-to-human.
   - Set the Page to *hybrid*.
   - Bound the time to the first reply on Messenger at about 25 s.
5. **AI provider contract.** Confirm the provider does not train on our API traffic, as WhatsApp §4.7 requires. Never fine-tune a shared model on WhatsApp chats.
6. **F6 comments.**
   - One private reply per comment, within 7 days of the comment, checked server-side before queueing.
   - A dedicated queue throttled to ≤ 750/hour per Page.
   - Hide, delete and like through the endpoints in Q3.
   - Never like a comment twice: Meta errors on it, so store `liked_at`.
7. **App Review request**, one Meta app, after Business Verification. Request:
   - `pages_show_list`, `pages_manage_metadata`, `pages_messaging`, `pages_read_engagement`, `pages_read_user_content`, `pages_manage_engagement`;
   - `instagram_basic`, `instagram_manage_messages`, `instagram_manage_comments`;
   - the **Human Agent** feature;
   - `business_management` only if the Continue-with-Facebook flow needs it;
   - WhatsApp: `whatsapp_business_messaging` and `whatsapp_business_management`. These are standard for the Cloud API and were not re-read here.
   - Screencasts must show:
     - a human replying from our inbox;
     - Human Agent thread ownership in the inbox (required for Instagram);
     - comment reply, hide, delete and like.
8. **Messaging copy.** Doc 10 and the analytics must not call WhatsApp replies "free". Use "no AI cost".

## Still unverified

- Whether "human-sent only" for HUMAN_AGENT is written as an explicit prohibition of automated sends (intent clear, wording not found).
- The literal `messaging_type` string `UPDATE`: the new docs name the type "Updates"; the legacy reference with the enum did not load.
- Whether Bangladeshi law requires disclosing an automated chat. No source found; recommend disclosing anyway.
- Whether an own-Page app on Standard Access can message non-role customers. Assume no: plan for Advanced Access.
- Whether the Facebook `feed` webhook omits `from` for commenters without Advanced Access to `pages_read_user_content`.
- Whether a Facebook private reply means "one per comment" or "one per person"; we assume one per comment.
- `pages_read_user_engagement` — named only in the comments guide; it may be a documentation error.
- The exact Facebook hide parameter permission, and the Instagram `hide=true` parameter name (endpoint confirmed, parameter not printed).
- Liking an Instagram comment as the business: no endpoint found.
- Whether Meta penalises identical repeated public comment replies (AiPraktor's "variants").
- Whether the Instagram Send API accepts `messaging_type: RESPONSE` / `UPDATE`; Instagram samples omit it.
- The WhatsApp pair-rate limit (number not stated), and whether in-window replies count toward the portfolio messaging limit (implied no).
- Bangladesh's post-2026-10-01 utility and service rates: re-pull from Meta's calculator before budgeting.
- The 2026-01-15 effective date of WhatsApp §4.7, and Meta's "customer service is fine" statement. Both come from press (TechCrunch 2025-10-18); the primary terms carry no date.
