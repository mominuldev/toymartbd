<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Online payments (P4-PAY-02/03/04)
|--------------------------------------------------------------------------
|
| COD needs no configuration (rule 33). An online gateway is offered only when its
| `payment_gateways` row is active, it has credentials, and — in production — the row
| is `verified` (rule 33a spirit). No merchant account exists yet (Gate 1 decision 5):
| everything below is sandbox-shaped and every business value is a PLACEHOLDER.
|
| Credentials never appear in logs, exceptions or stored payloads (rule 20).
|
*/

return [
    'online' => [
        // PLACEHOLDER: how long an unpaid online order keeps its stock reservation, counted
        // from the latest payment attempt. The sweeper then expires it and releases stock.
        'expiry_minutes' => (int) env('PAYMENT_ONLINE_EXPIRY_MINUTES', 30),
        // PLACEHOLDER: payment attempts (sessions) one order may open.
        'max_attempts' => (int) env('PAYMENT_ONLINE_MAX_ATTEMPTS', 5),
        // PLACEHOLDER: when the sweeper cannot confirm an attempt with its provider (unreachable,
        // unreadable, keys refused), it never expires it and asks again next sweep. This many
        // minutes past the window it flags the payment for review instead — the order is held
        // for a person, never cancelled (audit FU-P2).
        'unconfirmed_review_minutes' => (int) env('PAYMENT_ONLINE_UNCONFIRMED_REVIEW_MINUTES', 120),
    ],

    'sslcommerz' => [
        'store_id' => env('SSLCOMMERZ_STORE_ID'),
        'store_password' => env('SSLCOMMERZ_STORE_PASSWORD'),
        // Published v4 hosts (docs/_research/agent4-bd-market-and-payments.md §1.2).
        'hosts' => [
            'sandbox' => 'https://sandbox.sslcommerz.com',
            'live' => 'https://securepay.sslcommerz.com',
        ],
        'timeout_seconds' => (int) env('SSLCOMMERZ_TIMEOUT', 15),
        // Where the customer's browser returns: the storefront's route handler, which
        // forwards the signed POST to the API. Defaults to STOREFRONT_URL.
        'return_base_url' => env('SSLCOMMERZ_RETURN_URL', env('STOREFRONT_URL')),
        // PLACEHOLDER: SSLCommerz requires cus_email; checkout's email is optional.
        'fallback_email' => env('SSLCOMMERZ_FALLBACK_EMAIL', 'orders@smartjunior.com.bd'),
        // Optional IPN source-IP allowlist (comma separated). Empty = not enforced; the
        // signature + validation re-query are the controls either way. Published IPs:
        // sandbox 103.26.139.87; live 103.26.139.81, 103.132.153.81.
        'ipn_allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('SSLCOMMERZ_IPN_ALLOWED_IPS', ''))))),
    ],

    // PayStation (docs/_research/paystation-api.md — read 2026-11-19, page behind a
    // Cloudflare challenge, so built from search extracts of the official page only).
    // Keys live in payment_gateways.credentials per mode (GatewayCredentials); these env
    // values fill the SANDBOX set only — a live key always comes from the admin.
    'paystation' => [
        'merchant_id' => env('PAYSTATION_MERCHANT_ID'),
        'password' => env('PAYSTATION_PASSWORD'),
        'hosts' => [
            'sandbox' => 'https://sandbox.paystation.com.bd',
            'live' => 'https://api.paystation.com.bd',
        ],
        'timeout_seconds' => (int) env('PAYSTATION_TIMEOUT', 15),
        // The storefront's route handler the customer returns to (callback_url).
        'return_base_url' => env('PAYSTATION_RETURN_URL', env('STOREFRONT_URL')),
        // PLACEHOLDER: PayStation requires cust_email; checkout's email is optional.
        'fallback_email' => env('PAYSTATION_FALLBACK_EMAIL', 'orders@smartjunior.com.bd'),
        // Optional IPN source-IP allowlist (comma separated). PayStation publishes no IPs,
        // so empty = not enforced; the IPN is only a trigger to re-query either way.
        'ipn_allowed_ips' => array_values(array_filter(array_map('trim', explode(',', (string) env('PAYSTATION_IPN_ALLOWED_IPS', ''))))),
    ],

    // bKash Tokenized Checkout, without agreement (docs/_research/bkash-api.md — built from
    // developer.bka.sh, read 2026-11-28). No merchant account exists: sandbox-shaped, the row
    // stays unverified. Keys live in payment_gateways.credentials per mode (GatewayCredentials);
    // these env values fill the SANDBOX set only — a live key always comes from the admin.
    'bkash' => [
        'username' => env('BKASH_USERNAME'),
        'password' => env('BKASH_PASSWORD'),
        'app_key' => env('BKASH_APP_KEY'),
        'app_secret' => env('BKASH_APP_SECRET'),
        'hosts' => [
            // Published on every Tokenized Checkout page (v2).
            'sandbox' => 'https://tokenized.sandbox.bka.sh/v2/tokenized-checkout',
            // NOT published: bKash supplies the live base URL at onboarding. Until it is set,
            // live mode counts as not configured and can take no payment.
            'live' => env('BKASH_LIVE_BASE_URL'),
        ],
        // bKash documents a 30 s timeout on every call; a slower Execute is settled by Query.
        'timeout_seconds' => (int) env('BKASH_TIMEOUT', 30),
        // The docs' header table says "Bearer token", but every curl sample sends the bare
        // id_token (`authorization: id_token`). `plain` follows the samples; switch to
        // `bearer` if the sandbox refuses it. UNVERIFIED until a sandbox key exists.
        'authorization' => env('BKASH_AUTHORIZATION_SCHEME', 'plain'),
        // The storefront's route handler the customer returns to (callbackURL).
        'return_base_url' => env('BKASH_RETURN_URL', env('STOREFRONT_URL')),
    ],
];
