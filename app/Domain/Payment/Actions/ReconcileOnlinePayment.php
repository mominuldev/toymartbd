<?php

declare(strict_types=1);

namespace App\Domain\Payment\Actions;

use App\Domain\Payment\DTOs\GatewayResult;
use App\Domain\Payment\Enums\PaymentStatus;
use App\Domain\Payment\Exceptions\InvalidPaymentTransition;
use App\Domain\Payment\Exceptions\PaymentAmountMismatch;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Services\PaymentGatewayRegistry;
use App\Domain\Payment\Services\PaymentTransitions;
use Illuminate\Support\Facades\DB;

/**
 * Apply the provider's AUTHORITATIVE answer to an online payment (rule 19) — the one path
 * every online status change takes: a verified IPN, the browser return, the expiry
 * sweeper, an admin re-check.
 *
 *   1. no transaction: the provider call (`verify()` by tran_id), unless the caller already
 *      holds the re-queried answer (the validation API for a signed `val_id`) — rule 4;
 *   2. a short transaction: PaymentTransitions::apply;
 *   3. a refused `paid` (amount or currency mismatch, or the attempt already closed) is
 *      NEVER written as paid: the payment is flagged for review instead, and Ordering
 *      holds the order — or, when the order is already closed, opens a refund for the
 *      money that arrived after close (audit C-1);
 *   4. a `paid` the provider itself warned about (`GatewayResult::$reviewReason`, e.g.
 *      SSLCommerz `risk_level = 1`) is applied — the money did arrive — and flagged in the
 *      same transaction, so Ordering holds the order for a person (never cancels it,
 *      rule 24b — audit FU-P6).
 *
 * Returns what happened, for the webhook receipt and the caller.
 */
final readonly class ReconcileOnlinePayment
{
    public const string APPLIED = 'applied';

    public const string UNCHANGED = 'unchanged';

    public const string FLAGGED = 'flagged';

    public const string IGNORED = 'ignored';

    public function __construct(
        private PaymentGatewayRegistry $gateways,
        private PaymentTransitions $transitions,
    ) {}

    /** @return array{outcome: string, payment: Payment, reason: string|null} */
    public function handle(Payment $payment, ?GatewayResult $answer = null): array
    {
        $answer ??= $this->gateways->for($payment->method)->verify($payment);
        $before = $payment->status;

        try {
            $applied = DB::transaction(function () use ($payment, $answer): Payment {
                $wasPaid = Payment::query()->lockForUpdate()->whereKey($payment->id)->value('status') === PaymentStatus::Paid->value;
                $applied = $this->transitions->apply($payment, $answer);
                // Only on the transition to paid: a later re-check of a paid payment staff have
                // already reviewed must not flag it again.
                if ($answer->reviewReason !== null && ! $wasPaid && $applied->status === PaymentStatus::Paid) {
                    $applied = $this->transitions->flagForReview($applied, $answer->reviewReason);
                }

                return $applied;
            });
        } catch (PaymentAmountMismatch) {
            return $this->flag($payment, $answer->failureReason === 'currency_mismatch' ? 'currency_mismatch' : 'amount_mismatch');
        } catch (InvalidPaymentTransition) {
            if ($answer->status === PaymentStatus::Paid) {
                // The transition was refused before the amount was compared: compare it now. Only
                // an exact amount is "paid after close" — the money a refund then goes back
                // through (audit C-1); anything else stays a mismatch for a person.
                if ($answer->amount === null || ! $answer->amount->equals($payment->amount)) {
                    return $this->flag($payment, 'amount_mismatch');
                }

                return $this->flag($payment, Payment::PAID_AFTER_CLOSE, $answer);
            }

            return ['outcome' => self::IGNORED, 'payment' => $payment->refresh(), 'reason' => 'closed'];
        }

        return [
            'outcome' => $applied->status === $before ? self::UNCHANGED : self::APPLIED,
            'payment' => $applied,
            'reason' => $answer->failureReason ?? ($applied->status !== $before ? $answer->reviewReason : null),
        ];
    }

    /** @return array{outcome: string, payment: Payment, reason: string} */
    private function flag(Payment $payment, string $reason, ?GatewayResult $answer = null): array
    {
        $flagged = DB::transaction(fn (): Payment => $this->transitions->flagForReview($payment, $reason, $answer));

        return ['outcome' => self::FLAGGED, 'payment' => $flagged, 'reason' => $reason];
    }
}
