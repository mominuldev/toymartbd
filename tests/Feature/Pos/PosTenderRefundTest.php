<?php

declare(strict_types=1);

use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Models\OrderReturn;
use App\Domain\Payment\Enums\RefundStatus;
use App\Domain\Payment\Models\Refund;
use App\Models\Enums\Role;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Orders\Support;
use Tests\Feature\Pos\PosKit;
use Tests\Feature\Returns\ReturnsKit;

/*
 * Audit FU-P3: a return of a POS sale paid at the counter by bKash, Nagad or Card is refunded
 * by hand, like cash — there is no provider to call. Before the fix a counter bKash refund
 * went to the bKash API and failed every time (`not_refundable_online`), and a Nagad or Card
 * one found no driver and stuck in `processing`: never paid, never on the ledger.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    Mail::fake();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '', 'returns.approval_threshold' => '5000.00']);
    $this->branch = PosKit::branch();
    $this->cashier = PosKit::cashier();
    $this->session = PosKit::open($this->branch, $this->cashier);
    $this->brick = PosKit::variant($this->branch, 10, '1850.00', '1100.00');
});

/** A one-unit POS sale tendered by $tender, returned and inspected; its refund approved. */
function ptrApprovedRefund(array $tender): Refund
{
    $orderId = PosKit::charge(test()->session, [test()->brick->id => 1], [$tender], '1850.00')->assertCreated()->json('order_id');
    $line = Order::query()->with('items')->findOrFail($orderId)->items->sole();
    ReturnsKit::actingAs(Role::Manager);
    test()->postJson("/api/v1/admin/orders/{$orderId}/returns", ['items' => [['order_item_id' => $line->id, 'quantity' => 1]], 'reason' => 'defective'])->assertCreated();
    $return = OrderReturn::query()->latest('id')->firstOrFail();
    test()->postJson("/api/v1/admin/returns/{$return->id}/inspect", ['items' => [['order_item_id' => $line->id, 'resellable' => 1, 'damaged' => 0]]])->assertOk();
    $refund = $return->refresh()->refund;
    test()->postJson("/api/v1/admin/refunds/{$refund->id}/approve")->assertOk();

    return $refund->refresh();
}

it('pays a counter-tender refund by hand and books its cash-out once', function (array $tender, string $via, ?string $reference): void {
    $refund = ptrApprovedRefund($tender);
    $returnId = OrderReturn::query()->where('refund_id', $refund->id)->value('id');
    $this->getJson("/api/v1/admin/returns/{$returnId}")->assertOk()->assertJsonPath('refund.payout', 'manual');

    // A manual payout needs its method.
    $this->postJson("/api/v1/admin/refunds/{$refund->id}/pay", [], ['Idempotency-Key' => (string) Str::uuid()])->assertStatus(422);

    $this->postJson("/api/v1/admin/refunds/{$refund->id}/pay", array_filter(['method' => $via, 'reference' => $reference]), ['Idempotency-Key' => (string) Str::uuid()])
        ->assertOk()->assertJsonPath('status', 'completed');

    expect($refund->refresh()->status)->toBe(RefundStatus::Completed)
        ->and($refund->amount->toDecimal())->toBe('1850.00')
        ->and(DB::table('financial_transactions')->where('source_type', 'refund_payout')->where('source_id', $refund->id)->count())->toBe(1);
    Http::assertNothingSent();
    Support::assertStockInvariants();
    FinanceKit::assertFinanceInvariant();
})->with([
    'bKash at the counter' => [['method' => 'bkash', 'amount' => '1850', 'reference' => 'BK7Q2A9'], 'bkash', 'RF-BK-1'],
    'Nagad at the counter' => [['method' => 'nagad', 'amount' => '1850', 'reference' => 'NG-55'], 'nagad', 'RF-NG-1'],
    'Card at the counter, refunded in cash' => [['method' => 'card', 'amount' => '1850', 'reference' => 'APR-551'], 'cash', null],
]);
