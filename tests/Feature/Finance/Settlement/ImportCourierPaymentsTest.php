<?php

declare(strict_types=1);

use App\Domain\Finance\Actions\ConfirmCourierSettlement;
use App\Domain\Finance\Actions\ImportCourierSettlement;
use App\Domain\Finance\Actions\RecordCodReceived;
use App\Domain\Finance\DTOs\SettlementLine;
use App\Domain\Finance\Enums\SettlementVariance;
use App\Domain\Finance\Exceptions\SettlementRefused;
use App\Domain\Finance\Models\CourierSettlement;
use App\Domain\Finance\Services\Receivables;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Ordering\Actions\MarkOrderDelivered;
use App\Domain\Ordering\Models\Order;
use App\Domain\Payment\Models\Payment;
use App\Models\Enums\Role;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Database\Seeders\DeliverySeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\Feature\Finance\FinanceKit;

/*
 * COD payments fetched from the couriers whose published API reports them (§4.5): imported for
 * review, never booked by the import, never booked twice.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->seed(DeliverySeeder::class);
});

function paidParcel(string $courier, string $consignment, string $status = 'delivered'): Order
{
    $order = FinanceKit::shippedOrder();
    if ($status === 'delivered') {
        FinanceKit::deliver($order);
    }
    DB::table('shipments')->insert([
        'order_id' => $order->id, 'provider_id' => DB::table('courier_providers')->where('code', $courier)->value('id'),
        'number' => 'SHP-'.Str::random(8), 'consignment_id' => $consignment, 'status' => $status, 'cod_amount' => '1170.00',
        'declared_value' => '1170.00', 'charge' => '130.00', 'cod_fee' => '11.70', 'delivered_at' => $status === 'delivered' ? now() : null,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return $order->refresh();
}

function connectSteadfast(): void
{
    CourierProvider::query()->where('code', 'steadfast')->firstOrFail()->forceFill(['credentials' => ['api_key' => 'k', 'secret_key' => 's']])->save();
}

function fakeSteadfastPayments(string $day): void
{
    $body = static fn (string $name): string => json_encode(json_decode(str_replace('{{day}}', $day, (string) file_get_contents(base_path("tests/Fixtures/Steadfast/{$name}.json"))), true)['body']);
    Http::fake([
        '*/api/v1/payments?page=*' => Http::response($body('payments')),
        '*/api/v1/payments/23644645' => Http::response($body('payment')),
    ]);
}

function connectCarrybee(): void
{
    CourierProvider::query()->where('code', 'carrybee')->firstOrFail()->forceFill([
        'credentials' => ['client_id' => 'id', 'client_secret' => 'secret', 'client_context' => 'context', 'store_id' => 'a1b2c3d4'],
    ])->save();
}

function carrybeePaid(string $consignment, string $at): void
{
    DB::table('webhook_receipts')->insert([
        'provider' => 'courier:carrybee', 'external_event_id' => 'e-'.$consignment, 'signature_valid' => true, 'source' => 'webhook',
        'payload' => json_encode(['consignment_id' => $consignment, 'merchant_order_ref' => null, 'raw_status' => 'order.paid', 'body' => ['event' => 'order.paid', 'timestamptz' => $at, 'invoice_id' => 'FORGED']]),
        'headers' => '[]', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function carrybeeDetails(string $invoice = 'IX212124433'): void
{
    Http::fake(['*/api/v2/orders/*/details' => static fn (Request $r) => Http::response(['error' => false, 'message' => 'Order details', 'data' => [
        'transfer_status' => 'delivered', 'consignment_id' => explode('/', $r->url())[6], 'collected_amount' => '1170', 'cod_fee' => 11.7,
        'delivery_fee' => '130.00', 'invoice_id' => $invoice, 'payment_status' => 'string',
    ]])]);
}

it('imports a paid Steadfast payment for review and books nothing', function (): void {
    connectSteadfast();
    paidParcel('steadfast', '88677860');
    $day = now('Asia/Dhaka')->subDay()->toDateString();
    fakeSteadfastPayments($day);

    $this->artisan('toymart:couriers:import-payments')->assertSuccessful();

    // Only the recent `paid` one: not the `ready` one, not the one from 2025.
    $settlement = CourierSettlement::query()->sole();
    $lines = $settlement->items()->orderBy('id')->get();
    expect($settlement->reference)->toBe('SFC-23644645')
        ->and($settlement->source)->toBe('api')
        ->and($settlement->received_at->toDateString())->toBe($day)
        ->and($lines[0]->variance_type)->toBe(SettlementVariance::None)
        ->and($lines[0]->charges->toDecimal())->toBe('130.00')
        // A cancelled parcel's cod_amount was never collected.
        ->and($lines[1]->cod_amount->toDecimal())->toBe('0.00')
        ->and($lines[1]->variance_type)->toBe(SettlementVariance::UnknownConsignment)
        // The courier paid 10 less than the lines: shown, not hidden.
        ->and($settlement->net_received->toDecimal())->toBe('1018.30')
        ->and($settlement->adjustments->toDecimal())->toBe('-10.00');
    expect(DB::table('financial_transactions')->where('type', 'cod_received')->count())->toBe(0);

    // A second run neither duplicates it nor fetches its detail again.
    $this->artisan('toymart:couriers:import-payments')->assertSuccessful();
    expect(CourierSettlement::query()->count())->toBe(1)
        ->and(Http::recorded(static fn (Request $r): bool => str_ends_with($r->url(), '/23644645')))->toHaveCount(1);
});

it('skips a payment with none of our parcels, and a courier that is not connected', function (): void {
    $this->artisan('toymart:couriers:import-payments')->assertSuccessful();
    Http::assertNothingSent();

    connectSteadfast();
    fakeSteadfastPayments(now('Asia/Dhaka')->subDay()->toDateString());
    $this->artisan('toymart:couriers:import-payments')->assertSuccessful();
    expect(CourierSettlement::query()->count())->toBe(0);
});

it('reports a courier failure without importing anything', function (): void {
    connectSteadfast();
    Http::fake(['*/payments*' => Http::response('', 401)]);

    $this->artisan('toymart:couriers:import-payments')->assertFailed();
    Http::assertSentCount(1); // never retried: repeated 401s lock the key
    expect(CourierSettlement::query()->count())->toBe(0);
});

it('groups Carrybee parcels by the invoice its API reports, once the invoice is quiet', function (): void {
    connectCarrybee();
    paidParcel('carrybee', 'FX1');
    paidParcel('carrybee', 'FX2');
    carrybeeDetails();
    carrybeePaid('FX1', '2026-12-20T19:00:00+00:00'); // 21 Dec in Dhaka
    carrybeePaid('FX2', '2026-12-20T18:30:00+00:00');

    $this->artisan('toymart:couriers:import-payments carrybee')->assertSuccessful();
    expect(CourierSettlement::query()->count())->toBe(0);

    $this->travel(3)->hours();
    $this->artisan('toymart:couriers:import-payments carrybee')->assertSuccessful();
    $settlement = CourierSettlement::query()->sole();
    expect($settlement->reference)->toBe('IX212124433') // re-queried, not the webhook's word
        ->and($settlement->received_at->toDateString())->toBe('2026-12-21')
        ->and($settlement->variance_count)->toBe(0)
        ->and($settlement->net_received->toDecimal())->toBe('2056.60');

    // A parcel announced late is not lost.
    paidParcel('carrybee', 'FX3');
    carrybeePaid('FX3', '2026-12-21T05:00:00+00:00');
    $this->travel(3)->hours();
    $this->artisan('toymart:couriers:import-payments carrybee')->assertSuccessful();
    expect(CourierSettlement::query()->orderBy('id')->pluck('reference')->all())->toBe(['IX212124433', 'IX212124433-2'])
        ->and(CourierSettlement::query()->orderByDesc('id')->first()?->items()->pluck('consignment_id')->all())->toBe(['FX3']);
});

it('never books the same parcel from two statements reviewed side by side', function (): void {
    $order = paidParcel('steadfast', 'SF1');
    $line = new SettlementLine(1, 'SF1', Money::of('1170.00'), Money::of('130.00'), Money::of('11.70'), Money::zero());
    $import = app(ImportCourierSettlement::class);
    $first = $import->handle('steadfast', 'SFC-1', CarbonImmutable::now('Asia/Dhaka'), [$line], 'api');
    $second = $import->handle('steadfast', 'typed by hand', CarbonImmutable::now('Asia/Dhaka'), [$line], 'manual');
    $confirm = app(ConfirmCourierSettlement::class);

    $confirm->handle($first, null);
    expect(fn () => $confirm->handle($second, null))->toThrow(SettlementRefused::class);

    expect($second->items()->sole()->variance_type)->toBe(SettlementVariance::AlreadySettled)
        ->and($second->refresh()->variance_count)->toBe(1)
        ->and(app(Receivables::class)->forOrder($order->id)->toDecimal())->toBe('0.00');
    FinanceKit::assertFinanceInvariant();
});

it('flags a line whose money was recorded by hand after the import', function (): void {
    $order = paidParcel('steadfast', 'SF1');
    $settlement = app(ImportCourierSettlement::class)->handle('steadfast', 'SFC-1', CarbonImmutable::now('Asia/Dhaka'),
        [new SettlementLine(1, 'SF1', Money::of('1170.00'), Money::of('130.00'), Money::of('11.70'), Money::zero())], 'api');
    app(RecordCodReceived::class)->handle($order, Money::of('1170.00'), CarbonImmutable::now('Asia/Dhaka'), null, null, null);

    expect(fn () => app(ConfirmCourierSettlement::class)->handle($settlement, null))->toThrow(SettlementRefused::class)
        ->and($settlement->items()->sole()->variance_type)->toBe(SettlementVariance::ExceedsReceivable)
        ->and(DB::table('financial_transactions')->where('type', 'cod_received')->count())->toBe(1);
});

it('shows on the order what the courier still holds, although the customer owes nothing', function (): void {
    FinanceKit::actingAs(Role::SuperAdmin);
    $order = FinanceKit::shippedOrder();
    $url = "/api/v1/admin/orders/{$order->id}";
    $this->getJson($url)->assertOk()->assertJsonPath('cod_receivable.outstanding', '0.00');

    Payment::factory()->create(['order_id' => $order->id, 'method' => 'cod', 'status' => 'pending', 'amount' => '1170.00']);
    app(MarkOrderDelivered::class)->handle($order);
    $this->getJson($url)->assertOk()
        ->assertJsonPath('totals.due_total', '0.00')
        ->assertJsonPath('cod_receivable', ['collectable' => '1170.00', 'received' => '0.00', 'outstanding' => '1170.00']);

    $this->postJson("/api/v1/admin/finance/orders/{$order->id}/cod-receipts", ['amount' => '1000.00', 'received_on' => now('Asia/Dhaka')->toDateString()], ['Idempotency-Key' => 'cod-receivable-1'])->assertCreated();
    $this->getJson($url)->assertJsonPath('cod_receivable', ['collectable' => '1170.00', 'received' => '1000.00', 'outstanding' => '170.00']);
});
