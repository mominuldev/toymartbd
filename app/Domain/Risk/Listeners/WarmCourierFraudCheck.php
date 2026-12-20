<?php

declare(strict_types=1);

namespace App\Domain\Risk\Listeners;

use App\Domain\Ordering\Events\OrderPlaced;
use App\Domain\Risk\Services\CourierFraudCheck;
use App\Support\PhoneNumber;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\DB;

/**
 * Order placed → ask BD Courier about the shipping phone, once, so the order board's courier
 * line and the order's fraud-check panel are ready when staff look (rule 24e). Queued after
 * commit on the `courier` queue — the call is external and never runs in a transaction (rule 4).
 * Skipped when BD Courier is not connected or a fresh answer is already stored (each call is
 * billed). Informational only: it never holds, confirms or cancels the order (rules 23, 24b).
 */
final readonly class WarmCourierFraudCheck implements ShouldQueue
{
    public function __construct(private CourierFraudCheck $check) {}

    public function viaQueue(): string
    {
        return 'courier';
    }

    public function handle(OrderPlaced $event): void
    {
        $phone = DB::table('orders')->where('id', $event->orderId)->value('shipping_phone');
        $parsed = is_string($phone) ? PhoneNumber::tryParse($phone) : null;
        if ($parsed !== null) {
            $this->check->warm($parsed);
        }
    }
}
