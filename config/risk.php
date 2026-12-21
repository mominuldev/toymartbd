<?php

declare(strict_types=1);

/*
|--------------------------------------------------------------------------
| Order risk (DATABASE-DESIGN §5.2, CLAUDE.md rules 23, 24b, 33b)
|--------------------------------------------------------------------------
|
| DEFAULTS only. The live values are the owner's "Risk rules" form (settings key
| `risk.rules`, App\Domain\Risk\Services\RiskSettings); these apply until it is saved.
| The score is advisory: a risky order is put ON HOLD for a call, never cancelled.
|
| Launch scope (rule 33b): our own order history only — no courier fraud data yet.
| Owner confirmed 2026-11-13: these weights, the level thresholds and the ৳3,000
| first-order hold stay as they are; a watch-listed phone holds every order; verifying
| a held order confirms it (on_hold → confirmed).
|
*/

return [
    // Rule 33b: a first order from an unknown phone at or above this grand total is held
    // for verification regardless of score. Decimal string, BDT.
    'first_order_hold_threshold' => env('RISK_FIRST_ORDER_HOLD_THRESHOLD', '3000.00'),

    // §5.2 signal weights (App\Domain\Risk\Enums\RiskFactor). Must total ≤ 100 so the
    // breakdown always sums to the score.
    'weights' => [
        'cancellation_rate' => 25,
        'courier_return_rate' => 25,
        'failed_delivery' => 15,
        'first_order' => 10,
        'value_above_norm' => 10,
        'address_quality' => 5,
        'rapid_repeat' => 5,
    ],

    // `value_above_norm`: the order is more than this multiple of the phone's average
    // delivered order. `rapid_repeat`: another order from the phone within this many minutes.
    'value_norm_multiplier' => '2',
    'rapid_repeat_minutes' => 10,

    // §5.2 level thresholds: 0–39 low, 40–69 medium, 70–100 high. High is held.
    'levels' => [
        'medium' => 40,
        'high' => 70,
    ],

    // BD Courier — a courier fraud-check aggregator with its own published, key-based API
    // (DATABASE-DESIGN §3.6, CLAUDE.md rule 24e). One call answers a phone's delivery history
    // at every courier. The key is saved in Fraud & risk › Risk rules (encrypted, rule 20); its
    // answer is shown beside our score and never added to it (rule 24).
    'bdcourier' => [
        'base_url' => env('BDCOURIER_BASE_URL', 'https://api.bdcourier.com'),
        // The only hosts a saved or tested base URL may point at (audit FU-R1): the saved key and
        // every looked-up phone go there. The default base URL's host is always allowed. Comma-
        // separated; add a host only when BD Courier itself publishes it.
        'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('BDCOURIER_ALLOWED_HOSTS', 'api.bdcourier.com'))))),
        // How long a stored answer is reused before BD Courier is asked again (each call is billed).
        'ttl_hours' => (int) env('BDCOURIER_TTL_HOURS', 24),
        'timeout' => 10,
    ],
];
