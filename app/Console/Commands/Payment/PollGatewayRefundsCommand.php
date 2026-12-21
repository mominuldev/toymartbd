<?php

declare(strict_types=1);

namespace App\Console\Commands\Payment;

use App\Domain\Ordering\Actions\Returns\PollRefundStatus;
use App\Domain\Ordering\Jobs\PollGatewayRefund;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Models\Refund;
use Illuminate\Console\Command;

/**
 * The refund-status poller: every gateway refund still `processing` (the provider accepted
 * it but has not yet said the money went back — SSLCommerz: 5–7 working days) is re-queried
 * through its driver's ChecksRefundStatus capability and settled by PayRefund::settle().
 * Least recently checked first. Queues one PollGatewayRefund job per refund; `--sync` runs
 * them inline (ops, tests). A refund with no provider reference (its outcome was unknown) is
 * included: a driver that lists a payment's refunds (bKash) can still settle it. Refunds whose
 * driver cannot be queried are skipped by the job and go to the back of the queue.
 */
final class PollGatewayRefundsCommand extends Command
{
    protected $signature = 'toymart:payments:refunds
        {--limit=100 : Refunds to poll in one run}
        {--sync : Poll inline instead of queueing}';

    protected $description = 'Re-query the payment gateway for refunds still processing and settle them';

    public function handle(PollRefundStatus $poll): int
    {
        $ids = Refund::query()
            ->where('status', RefundStatus::Processing->value)
            ->whereNotNull('payment_id')
            ->orderByRaw('gateway_checked_at IS NOT NULL')
            ->orderBy('gateway_checked_at')
            ->orderBy('id')
            ->limit(max(1, (int) $this->option('limit')))
            ->pluck('id');

        $counts = [];
        foreach ($ids as $id) {
            if ($this->option('sync')) {
                $outcome = $poll->handle((int) $id);
                $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;

                continue;
            }
            PollGatewayRefund::dispatch((int) $id);
        }

        $this->info($this->option('sync')
            ? 'Polled '.$ids->count().' refund(s): '.(json_encode($counts) ?: '{}')
            : 'Queued '.$ids->count().' refund poll(s).');

        return self::SUCCESS;
    }
}
