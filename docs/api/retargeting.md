# Retargeting campaigns (Figma B · 52 / B · 53)

Admin API under `/api/v1/admin`. Retargeting messages are **marketing** (`NotificationCategory::Marketing`):
off until the customer opts in, an explicit opt-out always wins, never in the Dhaka quiet hours, and at
most one marketing message per customer per frequency cap across every campaign and the cart-reminder
and birthday automations. Every count, cost and revenue figure is computed by the server (rule 1).

## Data model

`retargeting_campaigns` (Notification domain)

| column | meaning |
|---|---|
| `name`, `audience` | `lapsed`, `vip_at_risk`, `abandoned_cart`, `birthday` (`back_in_stock`, `viewed_not_bought` exist as enum cases and are refused: no data yet) |
| `filters` | JSON: `last_order` (`any`, `90_180`, `180_365`, `365_plus`), `district_id`, `min_lifetime_value` (segment audiences only) |
| `channel` | `sms` or `whatsapp` (email is refused: the email send path handles order messages only) |
| `template_key` | a staff-made **marketing** template (`notification_templates.kind = marketing`) on that channel |
| `coupon_id`, `coupon_code` | an active shared coupon; the message only names the code, checkout prices it |
| `utm_campaign` | the link's `utm_campaign`; the link is the storefront home in the customer's language |
| `timing`, `delay`, `send_on` | `trigger` with `delay` (segments: days after the last order, 30–730; carts: hours after the cart was left, 1–48; birthdays: days before, 1–30) or `once` (segments only) on a Dhaka date |
| `window_from`, `window_to` | Dhaka send window, always intersected with the store quiet hours (Automations) |
| `frequency_cap_days` | at least `config('retargeting.frequency_cap_days')` (7); counted store-wide |
| `stop_on_order`, `stop_on_reply` | stop rules (opt-out is always on) |
| `status` | `draft` → (Schedule) → `scheduled` / `live` → `paused` / `completed` |
| audit | `created_by`, `updated_by`, `scheduled_by/at`, `paused_by/at`, `completed_at`, `last_run_at` |

`retargeting_sends`: one row per message — UNIQUE (`campaign_id`, `customer_id`, `subject`), with the
`notification_logs` id, a SHA-256 `phone_hash` (never the number, rule 20), the `cart_id` for a cart
message, and `recovered_order_id` / `recovered_at`. The subject is what the message is about: `once`,
`last_order:{Dhaka date}`, `cart:{id}` or `child:{id}:{year}`. Skips are not stored; they are re-checked
on the next run, so a later opt-in still counts.

## Endpoints

| Method | Path | Permission |
|---|---|---|
| GET | `/retargeting/overview?from=&to=` | marketing.view |
| GET | `/retargeting/options` | marketing.view |
| POST | `/retargeting/reach` | marketing.view (reads only) |
| GET | `/retargeting/campaigns?filter[status]=` | marketing.view |
| GET | `/retargeting/campaigns/{id}` | marketing.view |
| POST | `/retargeting/campaigns` | marketing.manage (saves a draft) |
| PUT | `/retargeting/campaigns/{id}` | marketing.manage (draft or paused only) |
| DELETE | `/retargeting/campaigns/{id}` | marketing.manage (draft that never sent) |
| POST | `/retargeting/test` | marketing.manage (one staff number; throttled 6/min) |
| POST | `/retargeting/campaigns/{id}/schedule` | **marketing.send_campaigns** (also resumes) |
| POST | `/retargeting/campaigns/{id}/pause` | **marketing.send_campaigns** |

`filter[status]` is an allowlist; anything else is a 400 (rule 16). Schedule is refused (422) while the
audience is unavailable, the channel cannot send (`blocker`: `template_missing`, `template_inactive`,
`not_approved`, `whatsapp_off`, `channel_unavailable`), a dated campaign's day has passed, or nobody
can be reached right now.

## Sending

`toymart:retargeting:run`, every 10 minutes (`routes/console.php`). Only campaigns someone scheduled are
touched. Per live campaign inside its window, outside quiet hours, whose channel can send, it queues up
to `retargeting.batch` messages, one transaction per customer: lock the customer row, re-check the stop
rules and eligibility (blocked, valid phone, explicit marketing opt-in on the channel — or the
`birthday` purpose consent for the birthday audience — opt-out, frequency cap), insert the UNIQUE send
row and a `notification_logs` row (category marketing, masked recipient + hash), and dispatch the
existing `SendNotification` job **after commit** (rule 4). A retry of that job sends nothing twice (it
only sends a `queued` log). A WhatsApp send that fails falls back to SMS only with SMS marketing consent
(`QueueSmsFallback`). WhatsApp is billed at `retargeting.whatsapp_marketing_rate` once the owner sets it.

## Figures and attribution

`OrderPlaced` → `MarkRetargetingRecovered`: the order is credited to a message sent before it and within
`retargeting.attribution_days` (7). A message about that very cart wins, otherwise the latest (last
touch); one order credits one message. An order from a cart the cart reminder messaged belongs to the
cart reminder, so it is never counted twice. Revenue counts the order's grand total only once it is
delivered or completed (rule 10), as cart recovery does.

Per campaign: `sent` (accepted, an SMS fallback included), `delivered` (WhatsApp receipts; null for
SMS), `clicked` (always null — no per-message click tracking for campaigns yet), `orders`,
`delivered_orders`, `revenue`, `cost`. The overview adds the cart reminder (its restore-link opens are
the only tracked clicks) and the birthday automation.

## Not built (shown as "not available yet")

Back-in-stock (no notify-me list), viewed-not-bought (view events are anonymous), Meta custom-audience
upload, campaign email, per-message click tracking, and STOP-reply processing (an SMS reply is not
received; a WhatsApp reply lands in the Inbox but does not change preferences). `stop_on_reply` is stored
but has no effect yet: each campaign sends one message per customer per subject, so there is no later
message to stop.
