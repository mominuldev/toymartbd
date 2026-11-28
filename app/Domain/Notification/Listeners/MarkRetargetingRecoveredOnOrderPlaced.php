<?php

declare(strict_types=1);

namespace App\Domain\Notification\Listeners;

use App\Domain\Notification\Actions\MarkRetargetingRecovered;
use App\Domain\Ordering\Events\OrderPlaced;

/** OrderPlaced (after commit) → credit the retargeting message that brought the customer back. */
final readonly class MarkRetargetingRecoveredOnOrderPlaced
{
    public function __construct(private MarkRetargetingRecovered $mark) {}

    public function handle(OrderPlaced $event): void
    {
        $this->mark->handle($event->orderId);
    }
}
