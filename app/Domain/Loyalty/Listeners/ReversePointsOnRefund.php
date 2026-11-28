<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\Actions\ReversePointsForOrder;
use App\Domain\Ordering\Events\RefundApproved;
use App\Support\Money;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * RefundApproved → a share of the order's points taken back, in proportion to the refund.
 * Only for a delivered order (`recognised`): an order refunded before delivery never earned.
 */
final readonly class ReversePointsOnRefund implements ShouldQueue
{
    public function __construct(private ReversePointsForOrder $reverse) {}

    public function viaQueue(): string
    {
        return 'reports';
    }

    public function handle(RefundApproved $event): void
    {
        if (! $event->recognised) {
            return;
        }

        $this->reverse->onRefund($event->refundId, $event->orderId, Money::of($event->amount), $event->occurredOn);
    }
}
