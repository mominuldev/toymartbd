<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Notifications (P4-NOT-01..03, P4-I18N-03)
|--------------------------------------------------------------------------
|
| The SMS rate is the owner's REVE rate (৳0.26 a segment, non-masking sender,
| 2026-11-13). Every OTHER cost and business value below is a PLACEHOLDER until
| the owner confirms it (CLAUDE.md "Known gaps"; UI-UX-DESIGN-SPEC §10): WhatsApp
| utility at ≈৳0.45 (docs/_research/agent4-bd-market-and-payments.md §4) is not a
| contracted rate — no WhatsApp account exists.
|
| Channel policy (rules 32b, 39): order updates go over Messenger utility first to a
| customer with a linked Messenger chat (owner decision 2026-12-18, when switched on),
| then WhatsApp utility, SMS only as the fallback; OTP goes over SMS, never WhatsApp.
|
*/

return [

    // Queue for every send (SYSTEM-ARCHITECTURE §6 queue table): 3 tries, then dead-letter.
    'queue' => env('NOTIFICATIONS_QUEUE', 'notify'),
    'tries' => 3,
    'backoff' => [30, 120],

    'sms' => [
        // log | null | reve (owner's provider, 2026-11-13) | sms_net_bd (UNVERIFIED skeleton).
        // Admin → Integrations → Messaging overrides this and cost_per_segment below.
        'driver' => env('SMS_DRIVER', 'log'),
        'log_channel' => env('SMS_LOG_CHANNEL'),
        // Owner's REVE rate (2026-11-13): ৳0.26 per SMS segment, non-masking numeric sender.
        // Applied by every driver except `null`, so cost accounting is visible in dev too.
        'cost_per_segment' => env('SMS_COST_PER_SEGMENT', '0.26'),
        'drivers' => [
            // REVE SMS reseller endpoint (App\Domain\Notification\Drivers\ReveSmsGateway).
            // Entered at Admin → Integrations → Messaging (encrypted in `settings`); these env
            // values are only the fallback when nothing is saved there. Never commit them.
            'reve' => [
                'base_url' => env('SMS_REVE_BASE_URL', 'https://smpp.ajuratech.com:7790'),
                'api_key' => env('SMS_REVE_API_KEY'),
                'secret_key' => env('SMS_REVE_SECRET_KEY'),
                'sender_id' => env('SMS_REVE_SENDER_ID'),
                'timeout' => (int) env('SMS_REVE_TIMEOUT', 10),
            ],
            'sms_net_bd' => [
                'base_url' => env('SMS_NET_BD_BASE_URL', 'https://api.sms.net.bd'),
                'api_key' => env('SMS_NET_BD_API_KEY'),
                'sender_id' => env('SMS_NET_BD_SENDER_ID'),
                'timeout' => 10,
                'verified' => false,
            ],
        ],
    ],

    'whatsapp' => [
        // log | null | cloud (WhatsApp Cloud API on the Inbox's number — UNVERIFIED, no account yet).
        // Admin → Integrations → Messaging overrides this (messaging.whatsapp_driver).
        'driver' => env('WHATSAPP_DRIVER', 'log'),
        // PLACEHOLDER: ≈৳0.45 utility rate (PRD §6a). Meta's pricing moves; confirm before launch.
        'cost_per_message' => env('WHATSAPP_COST_PER_MESSAGE', '0.45'),
        // Fallback for Admin → Integrations → Messaging. Default OFF: no WhatsApp account yet,
        // and with the `log` driver a WhatsApp send "succeeds", so the SMS fallback never fires.
        'enabled' => (bool) env('WHATSAPP_ENABLED', false),
    ],

    // Messenger utility messages (order updates on the Facebook Page, `pages_utility_messaging`).
    // Sent through the Inbox's Page and its linked chats; Admin → Integrations → Messaging
    // overrides `enabled`. Default OFF: Meta's App Review for the permission comes first.
    'messenger' => [
        'enabled' => (bool) env('MESSENGER_UTILITY_ENABLED', false),
        // PLACEHOLDER: Meta's Messenger utility price for Bangladesh is not confirmed
        // (docs/_research/meta-messaging-policy-2026.md). Booked per sent message.
        'cost_per_message' => env('MESSENGER_UTILITY_COST_PER_MESSAGE', '0.00'),
    ],

    'email' => [
        'enabled' => (bool) env('NOTIFICATION_EMAIL_ENABLED', true),
        'cost_per_message' => '0.00',
    ],

    // PLACEHOLDER business values rendered into templates (UI-UX-DESIGN-SPEC §10).
    'hotline' => env('STORE_HOTLINE', '09600123456'),
    // SMS short links (SmsLinkShortener): days each kind keeps redirecting before it is pruned.
    // A cart-restore link dies with its restore token (cart_recovery.restore_ttl_days) instead.
    'short_links' => [
        // Null (the default) = OFF: SMS carry full URLs. Set NOTIFICATION_SHORT_LINK_BASE only once
        // the domain is registered and points at THIS host (or use `{APP_URL host}/s`), then run
        // config:cache and route:cache and restart the queue workers. An unsafe value also
        // stays off (ShortLinkBase, docs/api/short-links.md).
        'base' => env('NOTIFICATION_SHORT_LINK_BASE'),
        'ttl_days' => [
            'tracking' => 120,
            'review' => 60,
            'cart_recovery' => 7,
            'birthday' => 30,
            'campaign' => 30,
            'other' => 30,
        ],
    ],
    'store_url' => env('STORE_PUBLIC_DOMAIN', 'smartjunior.com.bd'),
];
