<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Finance\Reports\LedgerTotals;
use App\Domain\Finance\Reports\ReportPeriod;
use App\Domain\Finance\Services\DailySummaryRollup;
use App\Domain\Finance\Services\FinanceInvariant;
use App\Domain\Purchasing\Actions\RecordSupplierPayment;
use App\Domain\Purchasing\Actions\ReverseSupplierPayment;
use App\Domain\Purchasing\DTOs\SupplierPaymentData;
use App\Domain\Purchasing\Enums\SupplierPaymentMethod;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Models\SupplierPaymentReversal;
use App\Domain\Purchasing\Services\SupplierBalances;
use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Role;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Purchasing\PurchasingKit as Kit;

/*
 * Supplier payment reversal (P5 open item): a mistaken payment is undone by a reversal row and
 * the mirror ledger entry — never an edit or a delete (rule 8). Cash comes back in on the day
 * of the reversal, the P&L never moves (rule 10), and the PO and supplier balance follow.
 */

function supplierPay(Supplier $supplier, string $amount, ?int $purchaseId = null, string $date = '2026-11-20'): SupplierPayment
{
    return app(RecordSupplierPayment::class)->handle($supplier, new SupplierPaymentData(
        Money::of($amount), SupplierPaymentMethod::BankTransfer, CarbonImmutable::parse($date), $purchaseId, 'BRAC-77812'
    ));
}

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    $this->travelTo(CarbonImmutable::parse('2026-11-29 10:00', 'Asia/Dhaka'));
    $this->supplier = Supplier::factory()->create(['name' => 'Bongo Wooden Toys · বঙ্গ কাঠের খেলনা', 'opening_balance' => '0.00']);
    $this->variant = ProductVariant::factory()->create();
});

it('writes a reversal and the exact mirror ledger entry dated today, leaving the original untouched', function (): void {
    $payment = supplierPay($this->supplier, '2500.50', date: '2026-11-20');
    $reversal = app(ReverseSupplierPayment::class)->handle($this->supplier, $payment, 'Paid the wrong supplier', null);

    expect($reversal->amount->toDecimal())->toBe('2500.50')
        ->and($reversal->reversed_on->toDateString())->toBe('2026-11-29')
        ->and($reversal->reason)->toBe('Paid the wrong supplier');

    $rows = DB::table('financial_transactions')->where('type', 'supplier_payment')->orderBy('id')->get();
    expect($rows)->toHaveCount(2)
        ->and($rows[0]->direction)->toBe('out')
        ->and(substr((string) $rows[0]->occurred_on, 0, 10))->toBe('2026-11-20')
        ->and($rows[1]->direction)->toBe('in')
        ->and($rows[1]->source_type)->toBe('supplier_payment_reversal')
        ->and((int) $rows[1]->source_id)->toBe($reversal->id)
        ->and(bcadd((string) $rows[1]->amount, '0', 2))->toBe('2500.50')
        ->and(substr((string) $rows[1]->occurred_on, 0, 10))->toBe('2026-11-29')
        ->and((bool) $rows[1]->is_cash_movement)->toBeTrue()
        ->and((bool) $rows[1]->is_recognised_revenue)->toBeFalse()
        ->and($payment->refresh()->amount->toDecimal())->toBe('2500.50');
});

it('restores the PO paid and due amounts and the supplier balance', function (): void {
    $po = Kit::purchase([[$this->variant, 10, '100']], $this->supplier);
    Kit::receive($po, [$po->items[0]->id => 10]);
    $payment = supplierPay($this->supplier, '600', $po->id);
    supplierPay($this->supplier, '100');

    expect(app(SupplierBalances::class)->for($this->supplier)['balance']->toDecimal())->toBe('300.00');

    app(ReverseSupplierPayment::class)->handle($this->supplier, $payment, 'Bank returned the transfer', null);

    $po->refresh();
    $b = app(SupplierBalances::class)->for($this->supplier);
    expect($po->paid_amount->toDecimal())->toBe('0.00')
        ->and($po->due_amount->toDecimal())->toBe('1000.00')
        ->and($b['paid']->toDecimal())->toBe('100.00')
        ->and($b['balance']->toDecimal())->toBe('900.00');
});

it('nets cash to zero across the two days, never touches the P&L, and keeps both invariants', function (): void {
    $payment = supplierPay($this->supplier, '1200', date: '2026-11-29');
    app(ReverseSupplierPayment::class)->handle($this->supplier, $payment, 'Duplicate entry', null);

    $period = ReportPeriod::of('2026-11-29', '2026-11-29');
    $totals = app(LedgerTotals::class);
    $cash = $totals->cashByType($period)['supplier_payment'];
    $summary = app(DailySummaryRollup::class)->row('2026-11-29');

    expect($cash['in']->toDecimal())->toBe('1200.00')
        ->and($cash['out']->toDecimal())->toBe('1200.00')
        ->and($totals->recognisedByType($period))->toBe([])
        ->and($summary['net_cash'])->toBe('0.00')
        ->and($summary['net_profit'])->toBe('0.00')
        ->and($summary['supplier_payment'])->toBe('0.00')
        ->and(Kit::ledgerBalanced())->toBeTrue()
        ->and(app(FinanceInvariant::class)->drift())->toBe([]);
});

it('audits the reversal with the reason and never changes or deletes it', function (): void {
    $user = User::factory()->create();
    $payment = supplierPay($this->supplier, '50');
    $reversal = app(ReverseSupplierPayment::class)->handle($this->supplier, $payment, 'Typed 50 instead of 5', $user->id);

    $audit = AuditSensitive::query()->where('action', AuditAction::SupplierPaymentReversed)->sole();
    expect($audit->user_id)->toBe($user->id)
        ->and($audit->model_id)->toBe($payment->id)
        ->and($audit->after['reason'] ?? null)->toBe('Typed 50 instead of 5')
        ->and($audit->after['amount'] ?? null)->toBe('50.00')
        ->and(fn () => $reversal->update(['reason' => 'x']))->toThrow(LogicException::class)
        ->and(fn () => $reversal->delete())->toThrow(LogicException::class);
});

describe('over the API', function (): void {
    beforeEach(function (): void {
        $this->seed(RolesAndPermissionsSeeder::class);
        $this->actingAs(User::factory()->withRole(Role::Accountant)->create()->refresh(), 'web');
    });

    it('reverses with a reason, shows the reversal on the payment, and refuses a second time with 409', function (): void {
        $payment = supplierPay($this->supplier, '700');
        $url = "/api/v1/admin/suppliers/{$this->supplier->id}/payments/{$payment->id}/reverse";

        $this->postJson($url, ['reason' => 'ভুল সাপ্লায়ারকে পাঠানো · wrong supplier'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertCreated()
            ->assertJsonPath('id', $payment->id)
            ->assertJsonPath('reversal.amount', '700.00')
            ->assertJsonPath('reversal.reversed_on', '2026-11-29')
            ->assertJsonPath('reversal.reason', 'ভুল সাপ্লায়ারকে পাঠানো · wrong supplier');

        $this->getJson("/api/v1/admin/suppliers/{$this->supplier->id}/payments")
            ->assertOk()->assertJsonPath('data.0.reversal.amount', '700.00');
        $this->getJson("/api/v1/admin/suppliers/{$this->supplier->id}")
            ->assertOk()->assertJsonPath('balance.paid', '0.00');

        $this->postJson($url, ['reason' => 'again'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertStatus(409)
            ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/conflict');
        expect(SupplierPaymentReversal::query()->count())->toBe(1)
            ->and(DB::table('financial_transactions')->where('source_type', 'supplier_payment_reversal')->count())->toBe(1);
    });

    it('requires a reason and refuses another supplier\'s payment', function (): void {
        $payment = supplierPay($this->supplier, '700');
        $other = Supplier::factory()->create();

        $this->postJson("/api/v1/admin/suppliers/{$this->supplier->id}/payments/{$payment->id}/reverse", ['reason' => ''], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertUnprocessable();
        $this->postJson("/api/v1/admin/suppliers/{$other->id}/payments/{$payment->id}/reverse", ['reason' => 'Mistake'], ['Idempotency-Key' => (string) Str::uuid()])
            ->assertNotFound();
        expect(SupplierPaymentReversal::query()->count())->toBe(0);
    });
});
