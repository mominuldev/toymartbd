<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Contracts;

use App\Domain\Fulfilment\DTOs\CourierPayment;
use App\Domain\Fulfilment\DTOs\KnownCourierPayments;
use Carbon\CarbonImmutable;

/**
 * OPTIONAL capability of a {@see CourierGateway}: report the COD payments the courier has
 * ALREADY PAID us, parcel by parcel, through its officially published API (rule 24a).
 *
 * Steadfast: `GET /payments` + `/payments/{id}`. Carrybee: the `order.paid` webhook names the
 * invoice, `GET /orders/{id}/details` gives the amounts. Pathao and RedX only say THAT a parcel
 * was paid and never how much, so they do not implement this: their statements are uploaded.
 *
 * Makes external calls: never call it inside a database transaction (rule 4). Payments are
 * yielded one by one, so those read before a transport failure are still usable.
 */
interface ReportsPayments
{
    /** Whether credentials are saved; without them there is nothing to ask. */
    public function canReportPayments(): bool;

    /** @return iterable<CourierPayment> paid on or after $since and not already known */
    public function paymentsSince(CarbonImmutable $since, KnownCourierPayments $known): iterable;
}
