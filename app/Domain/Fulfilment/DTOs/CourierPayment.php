<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\DTOs;

use App\Support\Money;
use Carbon\CarbonImmutable;

/** One COD payment a courier has paid out, as the courier's API reported it. */
final readonly class CourierPayment
{
    /**
     * @param  CarbonImmutable  $paidOn  the Dhaka date the courier paid
     * @param  list<CourierPaymentLine>  $lines
     * @param  Money|null  $total  what the courier says it paid; null when it reports none
     */
    public function __construct(
        public string $reference,
        public CarbonImmutable $paidOn,
        public array $lines,
        public ?Money $total = null,
        public ?string $note = null,
    ) {}
}
