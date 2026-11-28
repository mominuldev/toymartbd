<?php

declare(strict_types=1);

namespace App\Domain\Loyalty\Listeners;

use App\Domain\Loyalty\Actions\EarnPointsForOrder;
use App\Domain\Ordering\Events\OrderDelivered;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * OrderDelivered → points (rule 10: earned on delivery only; rule 2: Loyalty listens, Ordering
 * never calls it). Queued after the delivery commits; a replay is a no-op (the row is keyed
 * `earn:order:{id}`).
 */
final readonly class EarnPointsOnDelivery implements ShouldQueue
{
    public function __construct(private EarnPointsForOrder $earn) {}

    public function viaQueue(): string
    {
        return 'reports';
    }

    public function handle(OrderDelivered $event): void
    {
        $this->earn->handle($event->orderId);
    }
}
