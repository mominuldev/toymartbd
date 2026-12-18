<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Unified inbox (Figma B · 22) — docs/api/inbox.md
|--------------------------------------------------------------------------
|
| NO WhatsApp Business account, Meta app or Facebook Page connection exists yet
| (2026-11-15). Every channel therefore defaults to the `log` driver, which sends
| nothing and records a masked line, and every channel reports `verified = false`.
| The Meta drivers (`cloud`, `messenger`) are written against Meta's published docs
| and hand-authored fixtures only; never claim they work live until an owner has
| connected a real account and someone has watched a real message arrive.
|
| Credentials are read from `settings` first (keys `inbox.*`, group notification,
| secrets with `is_encrypted`, rule 20) and fall back to these env values —
| App\Domain\Inbox\Services\InboxChannelSettings.
|
*/

return [
    // AI auto-reply (docs/_design/09-inbox-ai-auto-reply.md). Never instant: wait for the customer
    // to finish typing (a burst of messages gets one answer), then show "typing…" for a time that
    // grows with the reply's length. Meta keeps the indicator up ~20 s (Messenger) / 25 s
    // (WhatsApp), so the typing time stays under that.
    'auto_reply' => [
        'debounce_seconds' => 8,
        'typing_min_seconds' => 4,
        'typing_max_seconds' => 15,
        'typing_chars_per_second' => 14,
        // Messenger requires an automated reply within 30 s of the customer's message
        // (docs/_research/meta-messaging-policy-2026.md). Typing pauses are cut so a reply
        // to a customer message goes out within this many seconds of it, on every channel.
        'reply_within_seconds' => 25,
    ],

    // Outbound sends and webhook processing: queued, after commit (rule 4).
    'queue' => env('INBOX_QUEUE', 'notify'),
    'tries' => 3,
    'backoff' => [30, 120],

    // Meta's customer-service window: free-form replies only within 24 h of the
    // customer's last message (WhatsApp send-messages guide; Messenger send-messages guide).
    'service_window_hours' => 24,

    // Graph API version used in Meta's current examples (v27.0, read 2026-11-15).
    'graph_version' => env('META_GRAPH_VERSION', 'v27.0'),
    'graph_base_url' => env('META_GRAPH_BASE_URL', 'https://graph.facebook.com'),
    'timeout' => 10,

    'whatsapp' => [
        // log | cloud
        'driver' => env('INBOX_WHATSAPP_DRIVER', 'log'),
        'phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID'),
        // WhatsApp Business Account id (digits, not secret): template sync reads
        // GET /{waba-id}/message_templates with the access token below.
        'business_account_id' => env('WHATSAPP_BUSINESS_ACCOUNT_ID'),
        'access_token' => env('WHATSAPP_ACCESS_TOKEN'),
        'app_secret' => env('WHATSAPP_APP_SECRET'),
        'verify_token' => env('WHATSAPP_VERIFY_TOKEN'),
    ],

    'messenger' => [
        // log | messenger
        'driver' => env('INBOX_MESSENGER_DRIVER', 'log'),
        'page_id' => env('MESSENGER_PAGE_ID'),
        'page_access_token' => env('MESSENGER_PAGE_ACCESS_TOKEN'),
        'app_secret' => env('MESSENGER_APP_SECRET'),
        'verify_token' => env('MESSENGER_VERIFY_TOKEN'),
        // Reply with Meta's HUMAN_AGENT message tag for up to 7 days after the customer's last
        // message (instead of 24 h). Off by default: Meta may require app review for the tag.
        // Admin → Integrations → Messaging overrides it (`inbox.messenger.human_agent`).
        'human_agent' => (bool) env('MESSENGER_HUMAN_AGENT', false),
        // "Continue with Facebook" also asks for the Messenger utility-messages permission (order
        // updates, MetaPageLogin::utilityScopes). Off by default: add the permission to the Meta
        // app first, or the login fails with "Invalid Scopes". Reconnect the Page after turning it on.
        'utility_scope' => (bool) env('MESSENGER_UTILITY_SCOPE', false),
        'utility_scope_name' => env('MESSENGER_UTILITY_SCOPE_NAME', 'pages_utility_messaging'),
        // "Continue with Facebook" (Inbox › Channels › Facebook Page): Toy Mart's own Meta app id
        // and, optionally, its Facebook Login for Business configuration id. Without a config id the
        // login asks for the Page permissions by name (`scope`). The app secret above signs the
        // code exchange. Admin → Integrations → Messaging overrides both.
        'app_id' => env('META_APP_ID'),
        'login_config_id' => env('META_LOGIN_CONFIG_ID'),
    ],

    // Instagram Direct (F7): reached through the connected Facebook Page — the Page token, the Meta
    // app secret and the verify token are Messenger's (above); nothing Instagram-only is secret.
    // NO Instagram account exists yet (2026-11-29): `log` by default, never verified. The account
    // id and @username are read from the Page at "Continue with Facebook"
    // (`GET /{page-id}?fields=instagram_business_account{id,username}`) and saved in `settings`.
    // Admin → Integrations → Facebook Page › Instagram ("Also answer Instagram messages") switches
    // the driver between `log` and `instagram`.
    'instagram' => [
        // log | instagram
        'driver' => env('INBOX_INSTAGRAM_DRIVER', 'log'),
        'account_id' => env('INSTAGRAM_ACCOUNT_ID'),
        // Meta: "Message text must be UTF-8 and be 1,000 bytes or less" (instagram-messaging
        // send-message). Longer replies go as several messages, split on whitespace.
        'max_text_bytes' => 1000,
    ],

    // How long a Facebook login stays valid between leaving for Facebook and choosing the Page.
    'oauth_ttl_minutes' => 10,

    // Live chat (docs/api/live-chat.md): the storefront widget over /api/v1/storefront/live-chat/*.
    // It always uses its own LiveChatDriver (no provider, nothing to configure); this key is unused
    // and kept only so InboxChannelSettings::KEYS stays valid. The widget's settings live in
    // `settings` (`inbox.live_chat.settings`, Integrations › Live chat).
    'live_chat' => [
        'driver' => 'live_chat',
    ],

    // Quick actions compose links from these. The tracking link is always the
    // full storefront URL, never an SMS short link (OrderTrackingLink).
    'storefront_url' => env('STOREFRONT_URL', 'https://smartjunior.com.bd'),

    // F1b: photos, videos and voice notes in saved replies (docs/_design/10-inbox-free-replies.md §19).
    // Photos come from the media library; audio and video are uploaded here, ≤ 16 MB (WhatsApp's
    // audio/video cap, the smallest of the channels). `ffmpeg`: an ffmpeg binary path; when set, a
    // recording in a format WhatsApp or Instagram refuse (WebM/Ogg Opus from Chrome/Firefox) is
    // converted to AAC in M4A on upload. Unset = stored as recorded.
    'media' => [
        'max_bytes' => 16 * 1048576,
        'max_seconds' => 300,
        'ffmpeg' => env('INBOX_FFMPEG_PATH'),
        // The JPEG copy of a library image that chats receive (Instagram takes PNG/JPEG only).
        'image_max_px' => 1600,
        'image_quality' => 82,
        // A composer photo with more pixels than this is refused before it is decoded.
        'image_max_pixels' => 40_000_000,
        // F1c: photos, videos, voice notes and files customers send are copied to this PRIVATE disk (served
        // to staff only, through the admin API) by a queued job after commit. 25 MB is Messenger's and
        // Instagram's attachment cap; WhatsApp documents can be larger and stay "too large to save".
        // Production: `inbox_r2`, a private Cloudflare R2 bucket (owner decision 2026-11-29).
        'inbound_disk' => env('INBOX_INBOUND_DISK', 'local'),
        // Owner decision 2026-11-29: deleted 90 days after we received them, like the webhook receipts
        // below, by toymart:inbox:expire-inbound-media (daily).
        'inbound_retention_days' => 90,
        'inbound_max_bytes' => 25 * 1048576,
        'inbound_timeout' => 30,
        'inbound_tries' => 3,
        'inbound_backoff' => 60,
        // F1c: a composer upload or a saved-reply file that no reply and no sent message uses is deleted
        // after this many hours by toymart:inbox:prune-media (daily).
        'orphan_grace_hours' => 24,
    ],

    // Raw verified webhook payloads are kept this long for disputes, then pruned.
    'receipt_retention_days' => 90,
];
