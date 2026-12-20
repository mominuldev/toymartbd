<?php

declare(strict_types=1);

namespace App\Domain\Marketing\Listeners;

use App\Domain\Marketing\Actions\ReverseOrderMarketingUsage;
use App\Domain\Ordering\Events\OrderCancelled;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * OrderCancelled → give back the order's coupon and promotion usage (flash units, budget,
 * per-phone counts).
 *
 * Queued after commit on `critical`, with retries and backoff (audit C-5): it used to run
 * synchronously inside the cancel request, so a lock wait or deadlock that outlived the
 * Action's own three attempts left the units consumed for good and answered 500 on a cancel
 * that had already committed. Now a failure is retried by the worker and, past the last try,
 * lands in `failed_jobs` where `queue:retry` re-drives it. Safe to repeat: the Action deletes
 * the order's usage rows, so a second run finds nothing to give back.
 */
final class ReverseUsageOnOrderCancelled implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @var list<int> seconds */
    public array $backoff = [5, 30, 120, 600];

    public function __construct(private readonly ReverseOrderMarketingUsage $reverse) {}

    public function viaQueue(): string
    {
        return 'critical';
    }

    public function handle(OrderCancelled $event): void
    {
        $this->reverse->handle($event->orderId);
    }
}
