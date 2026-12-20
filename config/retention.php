<?php

declare(strict_types=1);

/*
 * Data retention for the tables that grow with traffic (audit A-4/D-18; owner decision
 * 2026-12-21, AUDIT §10 item 4). Applied nightly by `toymart:data:retention`.
 * DATABASE-DESIGN §14 lists every table's policy, including the ones kept forever.
 */
return [
    // Browser shop events (view_item, add_to_cart, begin_checkout) and server purchase events.
    'tracking_events_days' => (int) env('RETENTION_TRACKING_EVENTS_DAYS', 90),

    // Recommendation impressions/clicks/add-to-carts: rolled up per Dhaka day, placement and
    // event into recommendation_event_days first, so the funnel keeps its history.
    'recommendation_events_days' => (int) env('RETENTION_RECOMMENDATION_EVENTS_DAYS', 180),

    // The message log (SMS, WhatsApp, Messenger, e-mail sends and their delivery status).
    'notification_logs_days' => (int) env('RETENTION_NOTIFICATION_LOGS_DAYS', 365),

    // Gateway and courier webhook bodies and headers (names, phones, addresses): blanked
    // after this many days. The row stays — it is what stops a replayed webhook being
    // processed twice.
    'webhook_payload_days' => (int) env('RETENTION_WEBHOOK_PAYLOAD_DAYS', 30),
];
