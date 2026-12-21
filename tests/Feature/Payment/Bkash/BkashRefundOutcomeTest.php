<?php

declare(strict_types=1);

use App\Domain\Ordering\Actions\Returns\PayRefund;
use App\Domain\Ordering\Actions\Returns\PollRefundStatus;
use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Exceptions\ReturnNotAllowed;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Payment\DTOs\PaymentContext;
use App\Domain\Payment\DTOs\RefundResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Gateways\Bkash\BkashGateway;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\Services\PaymentTransitions;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Payment\Bkash\Fixtures;

/*
 * Audit FU-P1: a bKash refund whose outcome is unknown (timeout, unreadable answer, Refund
 * Status not listing it yet or not answering) stays `processing` — never `failed`, which staff
 * could pay again and refund the customer twice. The refund poller finds it on the payment
 * once bKash lists it. Also FU-P4: refunds still processing count against what was captured.
 * The real driver against the hand-authored bKash sandbox; no network.
 */

beforeEach(function (): void {
    Fixtures::configure();
    $this->bkash = Fixtures::sandbox();
    $this->gateway = app(BkashGateway::class);
});

/** A bKash order paid online through the driver. */
function bkoPaid(string $amount = '1250.00'): Payment
{
    $order = Order::factory()->create(['payment_method' => 'bkash', 'grand_total' => $amount]);
    $payment = DB::transaction(fn (): Payment => app(PaymentTransitions::class)->open($order->id, PaymentMethod::Bkash, Money::of($amount)));
    $result = test()->gateway->initiate($payment, new PaymentContext('TMB-2611-0001', 'Rahim', '01712345678', successUrl: 'https://shop.example.test/api/payments/bkash/TMB-2611-0001/success'));
    DB::transaction(fn () => app(PaymentTransitions::class)->apply($payment, $result));
    $payment->refresh();
    test()->bkash->complete((string) $payment->transaction_id);
    DB::transaction(fn () => app(PaymentTransitions::class)->apply($payment, test()->gateway->verify($payment)));

    return $payment->refresh();
}

function bkoApproved(Payment $payment, string $amount, RefundStatus $status = RefundStatus::Approved, ?string $reference = null): Refund
{
    return Refund::query()->create([
        'order_id' => $payment->order_id, 'payment_id' => $payment->id, 'amount' => Money::of($amount), 'reason' => 'not received',
        'type' => 'partial', 'method' => PaymentMethod::Bkash, 'status' => $status, 'gateway_reference' => $reference, 'approved_at' => now(),
    ]);
}

function bkoPaidEvents(Payment $payment): int
{
    return OrderEvent::query()->where('order_id', $payment->order_id)->where('type', OrderEventType::RefundPaid->value)->count();
}

function bkoPoll(): void
{
    test()->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();
}

describe('the driver', function (): void {
    it('answers processing, never failed, when a timed-out refund is not listed yet or Refund Status is down', function (string $statusMode): void {
        $payment = bkoPaid();
        $this->bkash->refund = 'timeout';
        $this->bkash->refundStatus = $statusMode;

        $result = $this->gateway->refund($payment, Money::of('300.00'), 'not received');

        expect($result->status)->toBe(RefundStatus::Processing)
            ->and($result->gatewayReference)->toBeNull()
            ->and($result->payload['review'])->toBe('outcome_unknown')
            ->and($result->payload['refund_status_checked'])->toBe($statusMode === 'empty');
    })->with(['empty', 'down']);

    it('still fails a refund bKash refused with an error code', function (): void {
        $this->bkash->refund = 'refused';

        expect($this->gateway->refund(bkoPaid(), Money::of('50.00'), 'x')->status)->toBe(RefundStatus::Failed);
    });

    it('finds an unconfirmed refund only by its exact amount, and never answers failed', function (): void {
        $payment = bkoPaid();
        $this->bkash->lastRefundAmount = '300.00';

        $found = $this->gateway->findUnconfirmedRefund($payment, Money::of('300.00'));
        expect($found->status)->toBe(RefundStatus::Completed)->and($found->gatewayReference)->toStartWith('RFD');
        expect($this->gateway->findUnconfirmedRefund($payment, Money::of('120.00'))->status)->toBe(RefundStatus::Processing);

        $this->bkash->refundStatus = 'down';
        expect($this->gateway->findUnconfirmedRefund($payment, Money::of('300.00'))->status)->toBe(RefundStatus::Processing);
    });
});

describe('paying and polling', function (): void {
    it('does not pay a timed-out refund twice, and the poller completes it once bKash lists it', function (): void {
        $payment = bkoPaid();
        $refund = bkoApproved($payment, '300.00');
        $this->bkash->refund = 'timeout';
        $this->bkash->refundStatus = 'empty';

        $first = app(PayRefund::class)->handle($refund);
        expect($first->status)->toBe(RefundStatus::Processing)->and($first->gateway_reference)->toBeNull();

        // Staff press Pay again: nothing goes to bKash.
        expect(app(PayRefund::class)->handle($refund)->status)->toBe(RefundStatus::Processing)
            ->and($this->bkash->calls['refund'])->toBe(1);

        // Not listed yet: still processing, never failed.
        bkoPoll();
        expect($refund->refresh()->status)->toBe(RefundStatus::Processing)
            ->and($refund->gateway_checked_at)->not->toBeNull()
            ->and(bkoPaidEvents($payment))->toBe(0);

        // bKash now lists it: completed once, with bKash's refund id.
        $this->bkash->refundStatus = 'ok';
        $this->bkash->lastRefundAmount = '300.00';
        bkoPoll();
        bkoPoll();
        expect($refund->refresh()->status)->toBe(RefundStatus::Completed)
            ->and($refund->gateway_reference)->toStartWith('RFD')
            ->and(bkoPaidEvents($payment))->toBe(1)
            ->and($this->bkash->calls['refund'])->toBe(1);
    });

    it('settles one bKash refund onto one of our refunds only', function (): void {
        $payment = bkoPaid();
        $a = bkoApproved($payment, '300.00', RefundStatus::Processing);
        $b = bkoApproved($payment, '300.00', RefundStatus::Processing);
        $this->bkash->lastRefundAmount = '300.00';

        // The sandbox lists one completed ৳300 refund: it settles one refund, not both.
        bkoPoll();
        expect([$a->refresh()->status, $b->refresh()->status])->toEqualCanonicalizing([RefundStatus::Completed, RefundStatus::Processing])
            ->and(bkoPaidEvents($payment))->toBe(1);

        // A late answer naming a reference another refund already holds changes nothing.
        $done = $a->status === RefundStatus::Completed ? $a : $b;
        $open = $a->status === RefundStatus::Completed ? $b : $a;
        expect(app(PayRefund::class)->settle($open, new RefundResult(RefundStatus::Completed, $done->gateway_reference))->status)->toBe(RefundStatus::Processing);
    });

    it('never polls a processing refund to failed through the payment lookup', function (): void {
        $payment = bkoPaid();
        $refund = bkoApproved($payment, '300.00', RefundStatus::Processing);
        $this->bkash->refundStatus = 'down';

        expect(app(PollRefundStatus::class)->handle($refund->id))->toBe(RefundStatus::Processing->value);
    });

    it('counts refunds still processing against what was captured (FU-P4)', function (): void {
        $payment = bkoPaid('1250.00');
        bkoApproved($payment, '1000.00', RefundStatus::Processing);
        $second = bkoApproved($payment, '300.00');

        expect(fn () => app(PayRefund::class)->handle($second))->toThrow(ReturnNotAllowed::class);
        expect($this->bkash->calls['refund'])->toBe(0);
    });
});
