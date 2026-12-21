<?php

declare(strict_types=1);

namespace App\Domain\Ordering\Actions\Returns;

use App\Domain\Payment\Contracts\ChecksRefundStatus;
use App\Domain\Payment\Contracts\FindsUnconfirmedRefund;
use App\Domain\Payment\DTOs\RefundResult;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Exceptions\UnsupportedPaymentMethod;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\Services\PaymentGatewayRegistry;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Re-query the provider about one `processing` gateway refund and settle it through the
 * same step the synchronous path uses ({@see PayRefund::settle()}), so a refund completed
 * by the poll writes exactly what a synchronous completion writes (processed_at, the
 * return closed, the order event, payment_status re-derived, RefundPaid → Finance's cash-out
 * entry after commit).
 *
 * Only for drivers with the {@see ChecksRefundStatus} capability (rule 5) — SSLCommerz today —
 * or, for a refund with no provider reference (its outcome was unknown), the
 * {@see FindsUnconfirmedRefund} capability — bKash, which lists a payment's refunds (audit FU-P1).
 * A refund nothing can ask about is skipped, and stamped as checked so it does not hold the
 * front of the poller's queue. The provider call happens with no transaction open (rule 4); settle() locks order → refund
 * and ignores a refund that is no longer `processing`, so a second poll, a racing staff
 * action or a replayed job changes nothing (idempotent).
 */
final readonly class PollRefundStatus
{
    public const string SKIPPED = 'skipped';

    public function __construct(private PaymentGatewayRegistry $gateways, private PayRefund $pay) {}

    /** @return string the refund's status after the poll, or `skipped` (nothing to ask) */
    public function handle(int $refundId): string
    {
        $refund = Refund::query()->find($refundId);
        if ($refund === null || $refund->status !== RefundStatus::Processing || $refund->payment_id === null) {
            return self::SKIPPED;
        }
        $payment = Payment::query()->find($refund->payment_id);
        if ($payment === null) {
            return self::SKIPPED;
        }

        try {
            $driver = $this->gateways->for($payment->method);
        } catch (UnsupportedPaymentMethod) {
            $driver = null;
        }

        $reference = $refund->gateway_reference !== null && $refund->gateway_reference !== '' ? $refund->gateway_reference : null;
        if ($reference === null) {
            return $driver instanceof FindsUnconfirmedRefund
                ? $this->findUnconfirmed($driver, $refund, $payment)
                : $this->skip($refund);
        }

        // Two refunds sharing one reference: the provider's answer cannot say which was paid
        // (SSLCommerz answers `processing` when a refund "has already been initiated").
        if (Refund::query()->where('payment_id', $payment->id)->where('gateway_reference', $reference)->whereKeyNot($refund->id)->exists()) {
            Log::warning('refund.poll_shared_reference', ['refund_id' => $refund->id]);

            return $this->skip($refund);
        }
        if (! $driver instanceof ChecksRefundStatus) {
            return self::SKIPPED;
        }

        try {
            $result = $driver->queryRefund($payment, $reference);
        } catch (Throwable $e) {
            Log::warning('refund.poll_error', ['refund_id' => $refund->id, 'exception' => $e::class]);
            $result = new RefundResult(RefundStatus::Processing, $reference, ['error' => $e::class]);
        }

        // One statement, no lock held: only the poller's own bookkeeping.
        Refund::query()->whereKey($refund->id)->update(['gateway_checked_at' => now()]);

        if ($result->status === RefundStatus::Processing && isset($result->payload['review'])) {
            Log::warning('refund.poll_unconfirmed_status', ['refund_id' => $refund->id, 'review' => $result->payload['review']]);
        }

        return $this->pay->settle($refund, $result, askedAbout: $reference)->status->value;
    }

    /** A refund whose outcome was unknown (no provider reference): look for it on the payment. */
    private function findUnconfirmed(FindsUnconfirmedRefund $driver, Refund $refund, Payment $payment): string
    {
        try {
            $result = $driver->findUnconfirmedRefund($payment, $refund->amount);
        } catch (Throwable $e) {
            Log::warning('refund.poll_error', ['refund_id' => $refund->id, 'exception' => $e::class]);
            $result = new RefundResult(RefundStatus::Processing, payload: ['error' => $e::class]);
        }
        // Only `completed` or `processing` settles from here: not being listed is never a failure.
        if ($result->status === RefundStatus::Failed) {
            $result = new RefundResult(RefundStatus::Processing, payload: $result->payload);
        }

        Refund::query()->whereKey($refund->id)->update(['gateway_checked_at' => now()]);

        return $this->pay->settle($refund, $result)->status->value;
    }

    private function skip(Refund $refund): string
    {
        Refund::query()->whereKey($refund->id)->update(['gateway_checked_at' => now()]);

        return self::SKIPPED;
    }
}
