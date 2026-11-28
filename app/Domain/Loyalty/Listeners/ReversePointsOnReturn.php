<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\Actions\ReversePointsForOrder;
use App\Domain\Ordering\Events\OrderReturned;
use Illuminate\Contracts\Queue\ShouldQueue;

/** OrderReturned → the points still standing on the order, and its first-order bonus, taken back. */
final readonly class ReversePointsOnReturn implements ShouldQueue
{
    public function __construct(private ReversePointsForOrder $reverse) {}

    public function viaQueue(): string
    {
        return 'reports';
    }

    public function handle(OrderReturned $event): void
    {
        $this->reverse->onReturn($event->orderId);
    }
}
