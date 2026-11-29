<?php

declare(strict_types=1);

namespace App\Domain\Finance\Listeners\Payments;

use App\Domain\Finance\Actions\RecordGatewayFees;
use App\Domain\Ordering\Events\OrderDelivered;
use App\Domain\Payment\Events\PaymentStatusChanged;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * OrderDelivered, or a payment turning `paid` after delivery → the order's gateway fees
 * ({@see RecordGatewayFees} decides whether both have happened). Queued after commit.
 */
final class RecordGatewayFee implements ShouldQueue
{
    public bool $afterCommit = true;

    public function __construct(private readonly RecordGatewayFees $record) {}

    public function viaQueue(): string
    {
        return 'critical';
    }

    public function handle(OrderDelivered|PaymentStatusChanged $event): void
    {
        // The stored value: Finance may use Payment's events, not its enums (deptrac).
        if ($event instanceof PaymentStatusChanged && $event->to !== 'paid') {
            return;
        }

        $this->record->handle($event->orderId);
    }
}
