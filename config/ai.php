<?php

declare(strict_types=1);

/*
 * Provider-call budgets (audit A-11; App\Domain\Ai\Drivers\CallBudget). Keys, models, features
 * and the monthly cap are owner settings stored in the database (Settings › AI), not here.
 */
return [
    // Seconds for one call made inside an admin web request, with no retry: under PHP-FPM's
    // 120 s request_terminate_timeout, so the request fails cleanly instead of being killed.
    'http_timeout' => (int) env('AI_HTTP_TIMEOUT', 45),

    // Seconds for one call from a queue worker or a console command (two retries).
    'background_timeout' => (int) env('AI_BACKGROUND_TIMEOUT', 120),
];
