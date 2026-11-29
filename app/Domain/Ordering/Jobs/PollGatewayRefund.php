<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Jobs;

use App\Domain\Ordering\Actions\Returns\PollRefundStatus;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One refund-status poll (PollRefundStatus), queued by `toymart:payments:refunds` so the
 * provider calls run on a worker, never in the scheduler. Unique per refund while queued, so
 * an overlapping schedule tick does not ask twice. On `critical`: a customer is waiting for
 * money.
 */
final class PollGatewayRefund implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $uniqueFor = 1800;

    public function __construct(public readonly int $refundId)
    {
        $this->onQueue('critical');
    }

    public function uniqueId(): string
    {
        return (string) $this->refundId;
    }

    public function handle(PollRefundStatus $poll): void
    {
        $poll->handle($this->refundId);
    }
}
