<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\DTOs;

use App\Support\Money;

/** One parcel in a {@see CourierPayment}. A null charge or fee = the courier did not report it. */
final readonly class CourierPaymentLine
{
    public function __construct(
        public string $consignmentId,
        public Money $collected,
        public ?Money $charge = null,
        public ?Money $codFee = null,
    ) {}
}
