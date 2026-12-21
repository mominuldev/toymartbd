<?php

declare(strict_types=1);

namespace App\Domain\Payment\DTOs;

use App\Domain\Payment\Enums\PaymentStatus;
use App\Support\Money;

/**
 * A driver's normalised answer (initiate / verify / collection). `payload` keeps the
 * provider's raw answer verbatim (DATABASE-DESIGN §1.7). `amount` is the provider's
 * authoritative paid amount — PaymentTransitions refuses `paid` when it differs.
 * `reviewReason` is set by a driver whose provider accepted the money but warned about it
 * (SSLCommerz `risk_level = 1`): the payment is applied, then flagged so the order is held
 * for a person — never cancelled (rules 23, 24b).
 */
final readonly class GatewayResult
{
    /** @param  array<string, mixed>  $payload */
    public function __construct(
        public PaymentStatus $status,
        public ?Money $amount = null,
        public ?string $transactionId = null,
        public ?string $gatewayReference = null,
        public ?string $redirectUrl = null,
        public ?string $failureReason = null,
        public ?Money $fee = null,
        public array $payload = [],
        public ?string $reviewReason = null,
    ) {}

    /**
     * The provider did not give an answer we can act on: it was unreachable, its answer was
     * unreadable or refused our keys, or it named a status, id or invoice we cannot trust. Every
     * driver marks such an answer `payload.unchanged`; one that is a definite "not paid" (bKash
     * `Initiated`, SSLCommerz "no transaction") also carries `payload.not_paid`. The expiry
     * sweeper never expires on an answer like this (audit FU-P2): the customer may have paid.
     */
    public function couldNotConfirm(): bool
    {
        return isset($this->payload['unchanged']) && ($this->payload['not_paid'] ?? false) !== true;
    }
}
