<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Retargeting campaigns (Figma B · 52 / B · 53, docs/api/retargeting.md)
|--------------------------------------------------------------------------
|
| Retargeting is MARKETING (NotificationCategory::Marketing): off until the customer opts in,
| an explicit opt-out always wins, never in the Dhaka quiet hours (Automations › quiet hours),
| and at most one marketing message per customer per `frequency_cap_days` across every
| campaign AND the cart-reminder and birthday automations. Every value is a PLACEHOLDER for
| the owner to confirm.
|
*/

return [

    // Kill switch for the scheduler run. Campaigns still start as drafts and need an explicit
    // Schedule (marketing.send_campaigns) to send anything; this stops even scheduled ones.
    'enabled' => (bool) env('RETARGETING_ENABLED', true),

    // Store-wide floor: at most one marketing message per customer in this many days. A
    // campaign may only choose a longer gap, never a shorter one.
    'frequency_cap_days' => (int) env('RETARGETING_FREQUENCY_CAP_DAYS', 7),

    // An order the customer places within this many days of a campaign message is that
    // campaign's recovered order. Revenue counts only once the order is delivered (rule 10).
    'attribution_days' => (int) env('RETARGETING_ATTRIBUTION_DAYS', 7),

    // The default send window, Dhaka time. Always intersected with the store's quiet hours.
    'window' => ['from' => '10:00', 'to' => '20:00'],

    // Messages queued per campaign per scheduler run (the run repeats every 10 minutes).
    'batch' => (int) env('RETARGETING_BATCH', 200),

    // Meta's WhatsApp MARKETING-category rate per message (decimal string, BDT). Unknown until
    // the owner confirms it (rule 32b: utility ≈ ৳0.45 is NOT this rate). Null = not confirmed:
    // the builder shows the WhatsApp estimate as unconfirmed instead of a number.
    'whatsapp_marketing_rate' => env('RETARGETING_WHATSAPP_MARKETING_RATE'),

];
