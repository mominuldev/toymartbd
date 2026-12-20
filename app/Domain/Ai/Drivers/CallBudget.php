<?php

declare(strict_types=1);

namespace App\Domain\Ai\Drivers;

/**
 * How long one AI provider call may take, by where it runs (audit A-11). Inside an admin web
 * request PHP-FPM kills the request at 120 s (`request_terminate_timeout`), possibly after the
 * provider has billed — so a request gets `ai.http_timeout` seconds and no retry, and fails
 * cleanly with a message instead. Queue workers and console commands keep the long budget.
 */
final class CallBudget
{
    public static function timeout(): float
    {
        return self::background() ? (float) config('ai.background_timeout', 120) : (float) config('ai.http_timeout', 45);
    }

    public static function retries(): int
    {
        return self::background() ? 2 : 0;
    }

    private static function background(): bool
    {
        return app()->runningInConsole();
    }
}
