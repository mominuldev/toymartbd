<?php

declare(strict_types=1);

namespace App\Domain\Payment\Contracts;

use App\Domain\Payment\DTOs\RefundResult;
use App\Domain\Payment\Models\Payment;
use App\Support\Money;

/**
 * Optional driver capability (rule 5), for a provider whose refund outcome can be unknown with
 * no refund reference to ask about (bKash: a timeout before `refundTrxId` came back), but whose
 * status call lists the refunds of a PAYMENT. The refund poller (`toymart:payments:refunds`)
 * asks it about a `processing` refund that has no `gateway_reference`.
 *
 * Network I/O: call only OUTSIDE a transaction (rule 4). The answer is conservative —
 * `completed` (with the provider's refund reference) only when the provider lists a completed
 * refund of exactly this amount that none of our refunds already records; otherwise
 * `processing`. Never `failed`: not being listed is not proof the refund did not happen, and a
 * failed refund can be paid again (audit FU-P1).
 */
interface FindsUnconfirmedRefund
{
    public function findUnconfirmedRefund(Payment $payment, Money $amount): RefundResult;
}
