<?php

declare(strict_types=1);

use App\Domain\Finance\Services\FinanceInvariant;
use App\Domain\Finance\Services\RefundsOwed;
use App\Domain\Ordering\Actions\Returns\PayRefund;
use App\Domain\Ordering\Actions\Returns\PollRefundStatus;
use App\Domain\Ordering\Enums\OrderEventType;
use App\Domain\Ordering\Enums\OrderPaymentStatus;
use App\Domain\Ordering\Enums\ReturnStatus;
use App\Domain\Ordering\Jobs\PollGatewayRefund;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderEvent;
use App\Domain\Ordering\Models\OrderReturn;
use App\Domain\Payment\DTOs\RefundResult;
use App\Domain\Payment\Enums\PaymentMethod;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Gateways\NullGateway;
use App\Domain\Payment\Models\Payment;
use App\Domain\Payment\Models\Refund;
use App\Domain\Payment\Services\PaymentGatewayRegistry;
use App\Models\Enums\Role;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\Feature\Payment\Sslcommerz\Fixtures;
use Tests\Feature\Returns\ReturnsKit;

/*
 * The refund-status poller (`toymart:payments:refunds`): a gateway refund the provider
 * accepted but has not settled stays `processing`; the poller re-queries it through the
 * driver's ChecksRefundStatus capability and settles it through PayRefund::settle() — the
 * same step the synchronous path uses. Idempotent, no HTTP inside a transaction, never a
 * guessed `failed`. NullGateway and hand-authored SSLCommerz fixtures; no network.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '', 'returns.approval_threshold' => '2000.00']);
    NullGateway::reset();
    $this->variant = ReturnsKit::variant(10, '500.00', '300.00');
});

/** A delivered order paid by $method, one unit returned and inspected, its refund approved. */
function rpApprovedRefund(PaymentMethod $method): Refund
{
    $order = ReturnsKit::deliveredOrder([test()->variant->id => 2], $method);
    $line = ReturnsKit::line($order, test()->variant->id);
    ReturnsKit::actingAs(Role::Manager);
    test()->postJson("/api/v1/admin/orders/{$order->id}/returns", ['items' => [['order_item_id' => $line->id, 'quantity' => 1]], 'reason' => 'defective'])->assertCreated();
    $return = OrderReturn::query()->latest('id')->firstOrFail();
    test()->postJson("/api/v1/admin/returns/{$return->id}/inspect", ['items' => [['order_item_id' => $line->id, 'resellable' => 1, 'damaged' => 0]]])->assertOk();
    $refund = $return->refresh()->refund;
    test()->postJson("/api/v1/admin/refunds/{$refund->id}/approve")->assertOk();

    return $refund->refresh();
}

function rpPay(Refund $refund): Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/admin/refunds/{$refund->id}/pay", [], ['Idempotency-Key' => (string) Str::uuid()]);
}

function rpCashOut(int $refundId): int
{
    return DB::table('financial_transactions')->where('source_type', 'refund_payout')->where('source_id', $refundId)->count();
}

describe('through the driver capability (NullGateway)', function (): void {
    beforeEach(function (): void {
        app(PaymentGatewayRegistry::class)->register(PaymentMethod::Bkash, NullGateway::class);
        NullGateway::$nextRefund = new RefundResult(RefundStatus::Processing, 'NULL-RF-1', ['fixture' => 'refund.accepted']);
        $this->refund = rpApprovedRefund(PaymentMethod::Bkash);
        rpPay($this->refund)->assertOk()->assertJsonPath('status', 'processing');
        $this->refund->refresh();
    });

    it('keeps the provider reference on a processing answer', function (): void {
        expect($this->refund->status)->toBe(RefundStatus::Processing)
            ->and($this->refund->gateway_reference)->toBe('NULL-RF-1')
            ->and(rpCashOut($this->refund->id))->toBe(0);
    });

    it('leaves a still-processing refund alone and stamps when it was checked', function (): void {
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Processing)
            ->and($this->refund->gateway_checked_at)->not->toBeNull()
            ->and(NullGateway::$refundStatusCalls)->toBe(['NULL-RF-1'])
            ->and(rpCashOut($this->refund->id))->toBe(0);
    });

    it('settles a completed refund exactly like the synchronous path, once', function (): void {
        NullGateway::$nextRefundStatus = new RefundResult(RefundStatus::Completed, 'NULL-RF-1', ['fixture' => 'refund-status.completed']);
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        $refund = $this->refund->refresh();
        $order = Order::query()->findOrFail($refund->order_id);
        expect($refund->status)->toBe(RefundStatus::Completed)
            ->and($refund->processed_at)->not->toBeNull()
            ->and(OrderReturn::query()->where('refund_id', $refund->id)->first()?->status)->toBe(ReturnStatus::Closed)
            ->and($order->payment_status)->toBe(OrderPaymentStatus::PartiallyRefunded)
            ->and(rpCashOut($refund->id))->toBe(1)
            // The second run found nothing processing: no second query.
            ->and(NullGateway::$refundStatusCalls)->toHaveCount(1)
            ->and(NullGateway::$refundCalls)->toHaveCount(1);
        expect(app(FinanceInvariant::class)->drift())->toBe([]);
    });

    it('marks a definite provider failure failed, so staff can pay again', function (): void {
        NullGateway::$nextRefundStatus = new RefundResult(RefundStatus::Failed, 'NULL-RF-1', ['fixture' => 'refund-status.failed']);
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Failed)->and(rpCashOut($this->refund->id))->toBe(0);
    });

    it('treats a provider error as still processing', function (): void {
        app(PaymentGatewayRegistry::class)->register(PaymentMethod::Bkash, ThrowingRefundGateway::class);
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Processing);
    });

    it('pays once when polls repeat or a late, different answer arrives after completion', function (): void {
        NullGateway::$nextRefundStatus = new RefundResult(RefundStatus::Completed, 'NULL-RF-1');
        $stale = clone $this->refund;
        $job = new PollGatewayRefund($this->refund->id);
        $job->handle(app(PollRefundStatus::class));
        $job->handle(app(PollRefundStatus::class));

        // Two polls that asked before the first one settled: their answers land late.
        $pay = app(PayRefund::class);
        $pay->settle($stale, new RefundResult(RefundStatus::Completed, 'NULL-RF-1'), askedAbout: 'NULL-RF-1');
        $pay->settle($stale, new RefundResult(RefundStatus::Failed, 'NULL-RF-1'), askedAbout: 'NULL-RF-1');
        rpPay($this->refund)->assertOk()->assertJsonPath('status', 'completed');

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Completed)
            ->and(rpCashOut($this->refund->id))->toBe(1)
            ->and(OrderEvent::query()->where('order_id', $this->refund->order_id)->where('type', OrderEventType::RefundPaid)->count())->toBe(1)
            ->and(NullGateway::$refundCalls)->toHaveCount(1);
        expect(app(FinanceInvariant::class)->drift())->toBe([]);
    });

    it('never settles a retry with the answer to the failed attempt before it', function (RefundStatus $late): void {
        $pay = app(PayRefund::class);
        $pay->settle($this->refund, new RefundResult(RefundStatus::Failed, 'NULL-RF-1'));
        NullGateway::$nextRefund = new RefundResult(RefundStatus::Processing, 'NULL-RF-2');
        rpPay($this->refund)->assertOk()->assertJsonPath('status', 'processing');

        $pay->settle($this->refund, new RefundResult($late, 'NULL-RF-1'), askedAbout: 'NULL-RF-1');

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Processing)
            ->and($this->refund->gateway_reference)->toBe('NULL-RF-2')
            ->and(rpCashOut($this->refund->id))->toBe(0);
    })->with([RefundStatus::Failed, RefundStatus::Completed]);

    it('drops the failed attempt\'s reference on a retry, so nothing polls it', function (): void {
        app(PayRefund::class)->settle($this->refund, new RefundResult(RefundStatus::Failed, 'NULL-RF-1'));
        NullGateway::$nextRefund = new RefundResult(RefundStatus::Processing);
        rpPay($this->refund)->assertOk()->assertJsonPath('status', 'processing');
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->gateway_reference)->toBeNull()->and(NullGateway::$refundStatusCalls)->toBe([]);
    });

    it('does not settle two refunds from one shared provider reference', function (): void {
        NullGateway::$nextRefundStatus = new RefundResult(RefundStatus::Completed, 'NULL-RF-1');
        $other = $this->refund->replicate();
        $other->save();
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Processing)
            ->and($other->refresh()->status)->toBe(RefundStatus::Processing)
            ->and(NullGateway::$refundStatusCalls)->toBe([]);
    });

    it('lists a stuck refund under "owed back to a customer" until it is settled', function (): void {
        $owed = app(RefundsOwed::class)->asOf();
        expect(collect($owed['refunds'])->firstWhere('id', $this->refund->id)['status'])->toBe('processing');

        NullGateway::$nextRefundStatus = new RefundResult(RefundStatus::Completed, 'NULL-RF-1');
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();
        expect(collect(app(RefundsOwed::class)->asOf()['refunds'])->firstWhere('id', $this->refund->id))->toBeNull();
    });

    it('queues one unique job per processing refund on critical', function (): void {
        Queue::fake();
        $this->artisan('toymart:payments:refunds')->assertSuccessful();

        Queue::assertPushedOn('critical', PollGatewayRefund::class, fn (PollGatewayRefund $job): bool => $job->refundId === $this->refund->id);
        Queue::assertPushed(PollGatewayRefund::class, 1);
    });

    it('opens no transaction around the provider call (rule 4)', function (): void {
        NullGateway::$nextRefundStatus = new RefundResult(RefundStatus::Completed, 'NULL-RF-1');
        app(PaymentGatewayRegistry::class)->register(PaymentMethod::Bkash, LevelRecordingGateway::class);
        LevelRecordingGateway::$levels = [];
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        // RefreshDatabase wraps each test in one transaction; the call must add none.
        expect(LevelRecordingGateway::$levels)->toBe([1]);
    });
});

it('skips a refund whose driver cannot be queried', function (): void {
    $refund = rpApprovedRefund(PaymentMethod::Bkash);
    Refund::query()->whereKey($refund->id)->update(['status' => RefundStatus::Processing->value, 'gateway_reference' => 'X-1']);
    app(PaymentGatewayRegistry::class)->register(PaymentMethod::Bkash, App\Domain\Payment\Gateways\CashOnDeliveryGateway::class);

    $this->artisan('toymart:payments:refunds', ['--sync' => true])->expectsOutputToContain('"skipped":1')->assertSuccessful();
    expect($refund->refresh()->status)->toBe(RefundStatus::Processing);
});

describe('SSLCommerz (hand-authored fixtures)', function (): void {
    beforeEach(function (): void {
        Fixtures::configure();
        $this->refund = rpApprovedRefund(PaymentMethod::Sslcommerz);
        Payment::query()->whereKey($this->refund->payment_id)->update(['gateway_reference' => '2611121600301ABCDEF', 'transaction_id' => 'TMB-26-1-P1']);
        // The refund API and the refund query share one URL: a query carries refund_ref_id only.
        $this->queryAnswer = null;
        Http::fake([Fixtures::SANDBOX.'/*' => function (Request $r) {
            $isQuery = str_contains($r->url(), 'refund_ref_id=') && ! str_contains($r->url(), 'refund_amount=');
            if (! $isQuery) {
                return Http::response(Fixtures::load('refund.initiated', ['tran_id' => 'TMB-26-1-P1']));
            }

            return Http::response(is_string($this->queryAnswer) ? Fixtures::load($this->queryAnswer, ['tran_id' => 'TMB-26-1-P1']) : $this->queryAnswer);
        }]);
        rpPay($this->refund)->assertOk()->assertJsonPath('status', 'processing');
        $this->refund->refresh();
    });

    it('keeps refund_ref_id from the initiate answer and completes on `refunded`', function (): void {
        expect($this->refund->gateway_reference)->toBe('5f1b2c3d4e5f6');

        $this->queryAnswer = 'refund-query.refunded';
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Completed)->and(rpCashOut($this->refund->id))->toBe(1);
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'refund_ref_id=5f1b2c3d4e5f6') && ! str_contains($r->url(), 'refund_amount'));
        expect(app(FinanceInvariant::class)->drift())->toBe([]);
    });

    it('stays processing on `processing`, and on the ambiguous `cancelled` (never a guessed failure)', function (string $fixture): void {
        $this->queryAnswer = $fixture;
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Processing)->and(rpCashOut($this->refund->id))->toBe(0);
        Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'refund_ref_id=5f1b2c3d4e5f6') && ! str_contains($r->url(), 'refund_amount'));
    })->with(['refund-query.processing', 'refund-query.cancelled']);

    it('stays processing when SSLCommerz is unreachable or refuses the credentials', function (): void {
        $this->queryAnswer = ['APIConnect' => 'FAILED'];
        $this->artisan('toymart:payments:refunds', ['--sync' => true])->assertSuccessful();

        expect($this->refund->refresh()->status)->toBe(RefundStatus::Processing);
    });
});

/** A driver whose refund-status query throws (transport failure). */
final class ThrowingRefundGateway implements App\Domain\Payment\Contracts\ChecksRefundStatus, App\Domain\Payment\Contracts\PaymentGateway
{
    public function method(): PaymentMethod
    {
        return PaymentMethod::Bkash;
    }

    public function initiate(Payment $payment, App\Domain\Payment\DTOs\PaymentContext $context): App\Domain\Payment\DTOs\GatewayResult
    {
        throw new LogicException('unused');
    }

    public function verify(Payment $payment): App\Domain\Payment\DTOs\GatewayResult
    {
        throw new LogicException('unused');
    }

    public function refund(Payment $payment, App\Support\Money $amount, string $reason): RefundResult
    {
        throw new LogicException('unused');
    }

    public function queryRefund(Payment $payment, string $gatewayReference): RefundResult
    {
        throw new RuntimeException('connection reset');
    }
}

/** Records the transaction depth at the provider call. */
final class LevelRecordingGateway implements App\Domain\Payment\Contracts\ChecksRefundStatus, App\Domain\Payment\Contracts\PaymentGateway
{
    /** @var list<int> */
    public static array $levels = [];

    public function method(): PaymentMethod
    {
        return PaymentMethod::Bkash;
    }

    public function initiate(Payment $payment, App\Domain\Payment\DTOs\PaymentContext $context): App\Domain\Payment\DTOs\GatewayResult
    {
        throw new LogicException('unused');
    }

    public function verify(Payment $payment): App\Domain\Payment\DTOs\GatewayResult
    {
        throw new LogicException('unused');
    }

    public function refund(Payment $payment, App\Support\Money $amount, string $reason): RefundResult
    {
        throw new LogicException('unused');
    }

    public function queryRefund(Payment $payment, string $gatewayReference): RefundResult
    {
        self::$levels[] = DB::transactionLevel();

        return new RefundResult(RefundStatus::Completed, $gatewayReference);
    }
}
