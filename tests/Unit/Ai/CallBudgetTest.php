<?php

declare(strict_types=1);

use App\Domain\Ai\Drivers\CallBudget;

/*
 * Audit A-11: inside a web request PHP-FPM kills the request at 120 s, possibly after the
 * provider billed. A request gets 45 s and no retry; workers and commands keep 120 s and two.
 */

function callBudgetAs(bool $console): void
{
    $property = new ReflectionProperty(app(), 'isRunningInConsole');
    $property->setValue(app(), $console);
}

afterEach(fn () => callBudgetAs(true));

it('gives a web request a short budget with no retry, under the FPM kill', function (): void {
    callBudgetAs(false);

    expect(CallBudget::timeout())->toBe(45.0)->and(CallBudget::retries())->toBe(0)
        ->and(CallBudget::timeout() * (CallBudget::retries() + 1))->toBeLessThan(120.0);
});

it('keeps the long budget and two retries for queue workers and commands', function (): void {
    callBudgetAs(true);

    expect(CallBudget::timeout())->toBe(120.0)->and(CallBudget::retries())->toBe(2);
});
