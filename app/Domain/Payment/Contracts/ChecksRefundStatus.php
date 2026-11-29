<?php

declare(strict_types=1);

namespace App\Domain\Payment\Contracts;

use App\Domain\Payment\DTOs\RefundResult;
use App\Domain\Payment\Models\Payment;

/**
 * Optional driver capability (rule 5): the provider settles a refund asynchronously and
 * publishes a status query for it. A driver whose refund() can answer `processing`
 * implements this, and the refund poller (`toymart:payments:refunds`) re-queries it until
 * the provider gives a definite answer.
 *
 * Network I/O: call only OUTSIDE a transaction (rule 4). The answer must be conservative —
 * `completed` only when the provider says the money went back, `failed` only when it says
 * the refund definitely did not happen (a failed refund can be paid again, so a wrong
 * `failed` risks paying twice); anything uncertain is `processing`.
 */
interface ChecksRefundStatus
{
    /** @param  string  $gatewayReference  the provider's refund reference kept on `refunds.gateway_reference` */
    public function queryRefund(Payment $payment, string $gatewayReference): RefundResult;
}
