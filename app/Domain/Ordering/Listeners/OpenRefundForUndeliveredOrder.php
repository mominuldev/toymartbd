<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Listeners;

use App\Domain\Ordering\Actions\Returns\OpenUndeliveredOrderRefund;
use App\Domain\Ordering\Events\OrderCancelled;
use App\Domain\Ordering\Events\OrderReturned;
use App\Domain\Payment\Events\PaymentFlaggedForReview;
use App\Domain\Payment\Models\Payment;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Audit C-1: money taken on an order that was never delivered gets a `requested` refund —
 * when a paid order is cancelled, when it comes back to origin undelivered, and when a payment
 * lands after the order closed. Queued after commit with retries, so a failure never fails the
 * cancel or the courier return; the Action is idempotent, so a retry or a replayed event
 * opens nothing twice.
 */
final class OpenRefundForUndeliveredOrder implements ShouldQueue
{
    public bool $afterCommit = true;

    public int $tries = 5;

    /** @var list<int> seconds */
    public array $backoff = [5, 30, 120, 600];

    public function __construct(private readonly OpenUndeliveredOrderRefund $open) {}

    public function viaQueue(): string
    {
        return 'critical';
    }

    public function handle(OrderCancelled|OrderReturned|PaymentFlaggedForReview $event): void
    {
        match (true) {
            $event instanceof OrderCancelled => $this->open->handle($event->orderId, OpenUndeliveredOrderRefund::CANCELLED, $event->userId),
            // A customer's full return was delivered first: its refund comes from InspectReturn.
            // The Action itself skips an order that was delivered.
            $event instanceof OrderReturned => $this->open->handle($event->orderId, OpenUndeliveredOrderRefund::RETURNED_UNDELIVERED, $event->userId),
            // Only late money; an order still open stays on hold for a person (HoldOrderOnPaymentReview).
            $event instanceof PaymentFlaggedForReview => $event->reason === Payment::PAID_AFTER_CLOSE
                ? $this->open->handle($event->orderId, OpenUndeliveredOrderRefund::PAID_AFTER_CLOSE)
                : [],
        };
    }
}
