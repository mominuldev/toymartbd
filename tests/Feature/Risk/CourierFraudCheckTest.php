<?php

declare(strict_types=1);

use App\Domain\Ordering\Events\OrderPlaced;
use App\Domain\Risk\Actions\SaveBdCourierAccount;
use App\Domain\Risk\Enums\DeliveryBand;
use App\Domain\Risk\Listeners\WarmCourierFraudCheck;
use App\Domain\Risk\Models\FraudCheckAccount;
use App\Domain\Risk\Models\FraudCheckLookup;
use App\Domain\Risk\Services\BdCourierClient;
use App\Models\AuditSensitive;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use Database\Seeders\DeliverySeeder;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Finance\FinanceKit;
use Tests\Feature\Risk\RiskKit;
use Tests\Support\RoleMatrix;

/*
 * Courier fraud check through BD Courier (rule 24e): the cross-courier record of a phone, kept
 * apart from our score (rule 24), never zeros when it cannot answer (rule 33b), never holding or
 * cancelling anything (rules 23, 24b), and a key that never leaves the server (rule 20).
 */

const BDC_KEY = 'bdc_test_key_9f3a1c7e';

function bdcFixture(string $name): array
{
    return json_decode((string) file_get_contents(base_path("tests/Fixtures/BdCourier/{$name}.json")), true, flags: JSON_THROW_ON_ERROR);
}

function bdcConnect(): void
{
    app(SaveBdCourierAccount::class)->handle(BDC_KEY, null, null);
}

beforeEach(fn () => $this->seed(DeliverySeeder::class));

it('parses the live answer into six known couriers in fixed order, with server totals and bands', function (): void {
    bdcConnect();
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('courier-check-live'))]);
    FinanceKit::actingAs(Role::Manager);

    $res = $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk();

    $res->assertJsonPath('connected', true)
        ->assertJsonPath('source', 'bdcourier')
        ->assertJsonPath('summary.parcels', 75)
        ->assertJsonPath('summary.delivered', 71)
        ->assertJsonPath('summary.returned', 4)
        ->assertJsonPath('summary.rate', 95)
        ->assertJsonPath('summary.band', 'trusted')
        ->assertJsonPath('summary.couriers_with_history', 4);

    $codes = array_column($res->json('couriers'), 'code');
    expect(array_slice($codes, 0, 6))->toBe(['steadfast', 'pathao', 'redx', 'paperfly', 'ecourier', 'carrybee']);
    // Zero-parcel couriers we do not know (parceldex, courrierfast) are dropped.
    expect($codes)->not->toContain('parceldex');

    $pathao = collect($res->json('couriers'))->firstWhere('code', 'pathao');
    expect($pathao)->toMatchArray(['parcels' => 40, 'delivered' => 36, 'returned' => 4, 'rate' => 90, 'band' => 'trusted']);
    // eCourier is absent from the answer: listed as no record, rate null — never 0 % (rule 33b).
    $ecourier = collect($res->json('couriers'))->firstWhere('code', 'ecourier');
    expect($ecourier)->toMatchArray(['parcels' => 0, 'rate' => null, 'band' => 'no_record']);
    $carrybee = collect($res->json('couriers'))->firstWhere('code', 'carrybee');
    expect($carrybee)->toMatchArray(['name' => 'CarryBee', 'band' => 'no_record']);
    $steadfast = collect($res->json('couriers'))->firstWhere('code', 'steadfast');
    expect($steadfast['counted_on'])->toBe('2026-12-06');

    // The request went with the shop's key as a bearer token and the national-format phone.
    Http::assertSent(fn (ClientRequest $r): bool => $r->hasHeader('Authorization', 'Bearer '.BDC_KEY) && $r['phone'] === '01712345678');
    // The key is nowhere in the answer.
    expect($res->getContent())->not->toContain(BDC_KEY);
});

it('reuses a stored answer for 24 hours and asks again on refresh', function (): void {
    bdcConnect();
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('courier-check-live'))]);
    FinanceKit::actingAs(Role::Manager);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk();
    $this->getJson('/api/v1/admin/risk/fraud-check?phone=+8801712345678')->assertOk();
    Http::assertSentCount(1);
    expect(FraudCheckLookup::query()->count())->toBe(1);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678&refresh=1')->assertOk();
    Http::assertSentCount(2);

    $this->travel(25)->hours();
    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk();
    Http::assertSentCount(3);
});

it('says "not connected" — never zeros — when no key is saved, and calls nobody', function (): void {
    Http::fake();
    FinanceKit::actingAs(Role::Manager);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('connected', false)
        ->assertJsonPath('reason', 'not_connected')
        ->assertJsonPath('summary', null)
        ->assertJsonPath('couriers', []);
    Http::assertNothingSent();
});

it('reads BD Courier\'s documented "Phone number not found" as no history — not an outage, no fallback', function (): void {
    bdcConnect();
    connectSteadfastFraudCheck();
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('error-phone-not-found'))]);
    FinanceKit::actingAs(Role::Manager);

    $res = $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('connected', true)
        ->assertJsonPath('source', 'bdcourier')
        ->assertJsonPath('fallback_from', null)
        ->assertJsonPath('summary.parcels', 0)
        ->assertJsonPath('summary.rate', null)
        ->assertJsonPath('summary.band', 'no_record');
    expect(array_column($res->json('couriers'), 'code'))->toBe(['steadfast', 'pathao', 'redx', 'paperfly', 'ecourier', 'carrybee'])
        ->and(array_unique(array_column($res->json('couriers'), 'band')))->toBe(['no_record']);
    // Steadfast was never asked: BD Courier did answer.
    Http::assertSentCount(1);
});

it('reads a paid plan and flags a key with no active plan', function (): void {
    FinanceKit::actingAs(Role::SuperAdmin);
    Http::fake([
        'api.bdcourier.com/check-connection' => Http::response(bdcFixture('check-connection')),
        'api.bdcourier.com/my-plan' => Http::sequence()->push(bdcFixture('my-plan-paid'))->push(bdcFixture('my-plan-none')),
    ]);

    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['api_key' => BDC_KEY])->assertOk()
        ->assertJsonPath('plan.active', true)
        ->assertJsonPath('plan.name', 'Paid Plan')
        ->assertJsonPath('plan.calls_used', 50)
        ->assertJsonPath('plan.call_limit', 100)
        ->assertJsonPath('plan.calls_left', 50);
    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['api_key' => BDC_KEY])->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('plan.active', false)
        ->assertJsonPath('plan.call_limit', null);
});

it('reports a refused key and a broken answer without caching either', function (): void {
    bdcConnect();
    FinanceKit::actingAs(Role::Manager);

    Http::fake(['api.bdcourier.com/courier-check' => Http::sequence()
        ->push(bdcFixture('error-401-bad-key'), 401)
        ->push(['status' => 'success', 'data' => 'nope'])]);
    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('connected', false)
        ->assertJsonPath('reason', 'credentials_rejected');

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678&refresh=1')->assertOk()
        ->assertJsonPath('connected', false)
        ->assertJsonPath('reason', 'provider_error');

    expect(FraudCheckLookup::query()->count())->toBe(0);
});

it('answers for an order\'s own phone on the order detail route', function (): void {
    bdcConnect();
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('courier-check-live'))]);
    FinanceKit::actingAs(Role::OrderOperator);
    $order = RiskKit::heldOrder();

    $this->getJson("/api/v1/admin/orders/{$order->id}/fraud-check")->assertOk()
        ->assertJsonPath('summary.parcels', 75);
    // The order is untouched: the courier record never holds, confirms or cancels (rules 23, 24b).
    expect($order->fresh()->status)->toBe($order->status)
        ->and($order->fresh()->risk_score)->toBe($order->risk_score);
});

it('shows the stored rate on the order board without calling BD Courier', function (): void {
    bdcConnect();
    Http::fake();
    $order = RiskKit::heldOrder();
    FraudCheckLookup::query()->create([
        'source' => 'bdcourier', 'phone' => RiskKit::PHONE, 'total_parcels' => 12, 'total_delivered' => 4, 'total_returned' => 8,
        'couriers' => [], 'reports' => [], 'fetched_at' => now(),
    ]);
    FinanceKit::actingAs(Role::Manager);

    $row = collect($this->getJson('/api/v1/admin/orders')->assertOk()->json('data'))->firstWhere('id', $order->id);
    expect($row['courier_delivery'])->toMatchArray(['rate' => 33, 'parcels' => 12, 'band' => 'risky'])
        // Our score is still our score — the courier figure is beside it, not in it (rule 24).
        ->and($row['risk_score'])->toBe($order->risk_score);
    Http::assertNothingSent();
});

it('shows the stored rate on the verification queue without calling BD Courier, and null when never checked', function (): void {
    bdcConnect();
    Http::fake();
    $checked = RiskKit::heldOrder();
    FraudCheckLookup::query()->create([
        'source' => 'bdcourier', 'phone' => RiskKit::PHONE, 'total_parcels' => 31, 'total_delivered' => 19, 'total_returned' => 12,
        'couriers' => [], 'reports' => [], 'fetched_at' => now(),
    ]);
    FinanceKit::actingAs(Role::OrderOperator);

    $rows = collect($this->getJson('/api/v1/admin/risk/queue')->assertOk()->json('data'));
    $row = $rows->firstWhere('id', $checked->id);
    expect($row['courier_delivery'])->toMatchArray(['rate' => 61, 'parcels' => 31, 'band' => 'watch'])
        ->and($row['courier_delivery']['fetched_at'])->toBeString()
        // Our score stays ours — the courier figure sits beside it, never in it (rule 24).
        ->and($row['order_risk']['score'])->toBe($checked->risk_score)
        ->and($row['ours'])->not->toHaveKey('courier_delivery');

    // The order's own pane carries the same stored line, still without asking BD Courier.
    $this->getJson('/api/v1/admin/risk/orders/'.$checked->id)->assertOk()
        ->assertJsonPath('order.courier_delivery.parcels', 31);

    // A phone BD Courier was never asked about: null — "not checked yet", never a zero (rule 33b).
    FraudCheckLookup::query()->delete();
    $row = collect($this->getJson('/api/v1/admin/risk/queue')->assertOk()->json('data'))->firstWhere('id', $checked->id);
    expect($row['courier_delivery'])->toBeNull();
    Http::assertNothingSent();
});

it('warms the cache once after an order is placed, only when connected', function (): void {
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('courier-check-live'))]);
    $order = RiskKit::heldOrder();
    $listener = app(WarmCourierFraudCheck::class);

    $listener->handle(new OrderPlaced($order->id, (int) $order->customer_id));
    Http::assertNothingSent();

    bdcConnect();
    $listener->handle(new OrderPlaced($order->id, (int) $order->customer_id));
    $listener->handle(new OrderPlaced($order->id, (int) $order->customer_id));
    Http::assertSentCount(1);
    expect(FraudCheckLookup::query()->where('phone', RiskKit::PHONE)->count())->toBe(1);
});

it('saves the key encrypted, shows only its last four characters, and audits without it', function (): void {
    $user = FinanceKit::actingAs(Role::SuperAdmin);

    $this->putJson('/api/v1/admin/risk/providers/bdcourier', [])->assertStatus(422);

    $res = $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['api_key' => BDC_KEY])->assertOk()
        ->assertJsonPath('connected', true)
        ->assertJsonPath('key_hint', '••••1c7e');
    expect($res->getContent())->not->toContain(BDC_KEY);

    $raw = (string) DB::table('fraud_check_accounts')->where('code', 'bdcourier')->value('credentials');
    expect($raw)->not->toContain(BDC_KEY)
        ->and(FraudCheckAccount::query()->first()?->apiKey())->toBe(BDC_KEY);

    $audit = AuditSensitive::query()->latest('id')->first();
    expect(json_encode($audit?->after))->not->toContain(BDC_KEY)
        ->and($audit?->user_id)->toBe($user->id);

    // A blank key keeps the saved one; the base URL can change on its own.
    $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['api_key' => '', 'base_url' => 'https://api.bdcourier.com/courier-check'])->assertOk()
        ->assertJsonPath('key_hint', '••••1c7e')
        ->assertJsonPath('base_url', 'https://api.bdcourier.com');
    $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['base_url' => 'http://insecure.example'])->assertStatus(422);

    $this->deleteJson('/api/v1/admin/risk/providers/bdcourier')->assertNoContent();
    $this->getJson('/api/v1/admin/risk/providers/bdcourier')->assertOk()->assertJsonPath('connected', false);
});

it('tests a key and reads back the plan', function (): void {
    Http::fake([
        'api.bdcourier.com/check-connection' => Http::sequence()
            ->push(bdcFixture('check-connection'))
            ->push(bdcFixture('error-401-bad-key'), 401)
            ->push(['status' => 'error', 'message' => 'API call limit exceeded'], 429),
        'api.bdcourier.com/my-plan' => Http::response(bdcFixture('my-plan-free')),
    ]);
    FinanceKit::actingAs(Role::SuperAdmin);

    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', [])->assertOk()
        ->assertJsonPath('ok', false)->assertJsonPath('reason', 'no_key');

    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['api_key' => BDC_KEY])->assertOk()
        ->assertJsonPath('ok', true)
        ->assertJsonPath('plan.name', 'Free Basic')
        ->assertJsonPath('plan.calls_used', 6)
        ->assertJsonPath('plan.call_limit', 50)
        ->assertJsonPath('plan.calls_left', 44);
    // Testing never saves the key.
    expect(FraudCheckAccount::query()->count())->toBe(0);

    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['api_key' => 'wrong'])->assertOk()
        ->assertJsonPath('ok', false)->assertJsonPath('reason', 'credentials_rejected');

    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['api_key' => BDC_KEY])->assertOk()
        ->assertJsonPath('ok', false)->assertJsonPath('reason', 'limit_reached')
        ->assertJsonPath('plan.call_limit', 50);
});

it('bands a delivered share on the server', function (?int $rate, DeliveryBand $band): void {
    expect(DeliveryBand::fromRate($rate))->toBe($band);
})->with([
    [null, DeliveryBand::NoRecord], [100, DeliveryBand::Trusted], [90, DeliveryBand::Trusted], [89, DeliveryBand::Good],
    [75, DeliveryBand::Good], [74, DeliveryBand::Watch], [50, DeliveryBand::Watch], [49, DeliveryBand::Risky], [0, DeliveryBand::Risky],
]);

it('keeps reporter names out of the reports and sorts them newest first', function (): void {
    $reports = BdCourierClient::parseReports(['reports' => [
        ['courierName' => 'Paperfly', 'details' => 'Refused twice', 'created_at' => '2026-09-28T10:00:00Z', 'reporter_name' => 'অন্য দোকান', 'customer_name' => 'রাহেলা'],
        ['courier_name' => 'Red X', 'details' => 'Phone off', 'created_at' => '2026-11-12T10:00:00Z'],
    ]]);

    expect($reports[0]['courier'])->toBe('redx')
        ->and($reports[1]['courier_name'])->toBe('Paperfly')
        ->and(json_encode($reports, JSON_UNESCAPED_UNICODE))->not->toContain('অন্য দোকান')->not->toContain('রাহেলা');
});

function connectSteadfastFraudCheck(): void
{
    App\Domain\Fulfilment\Models\CourierProvider::query()->where('code', 'steadfast')->firstOrFail()
        ->forceFill(['credentials' => ['api_key' => 'k', 'secret_key' => 's'], 'verified' => false])->save();
}

function steadfastScore(): array
{
    return json_decode((string) file_get_contents(base_path('tests/Fixtures/Steadfast/fraud_check_score.json')), true)['body'];
}

it('falls back to the connected couriers\' own checks when the BD Courier plan limit is reached', function (int $status, array $body): void {
    bdcConnect();
    connectSteadfastFraudCheck();
    Http::fake([
        'api.bdcourier.com/courier-check' => Http::response($body, $status),
        'https://portal.packzy.com/api/v1/fraud_check/score/*' => Http::response(steadfastScore()),
    ]);
    FinanceKit::actingAs(Role::Manager);

    $res = $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('connected', true)
        ->assertJsonPath('source', 'couriers')
        ->assertJsonPath('fallback_from.source', 'bdcourier')
        ->assertJsonPath('fallback_from.reason', 'limit_reached');

    // Only connected couriers stand in; Steadfast reports a rate and a volume band, not counts.
    expect(array_column($res->json('couriers'), 'code'))->toBe(['steadfast']);
    expect($res->json('couriers.0'))->toMatchArray(['rate' => 10, 'band' => 'risky', 'rate_only' => true, 'parcels' => 0, 'parcel_range' => '10+'])
        // No counted parcels: the overall rate is unknown, never 0 % (rule 33b).
        ->and($res->json('summary.rate'))->toBeNull()
        ->and($res->json('summary.band'))->toBe('no_record');
    // A failed BD Courier call is never cached as a record.
    expect(FraudCheckLookup::query()->count())->toBe(0);
})->with([
    'HTTP 429' => [429, ['status' => 'error', 'message' => 'Too many requests']],
    'limit message' => [403, ['status' => 'error', 'message' => 'Your monthly API call limit has been exceeded.']],
]);

it('uses the connected couriers when no BD Courier key is saved, and not when the switch is off', function (): void {
    connectSteadfastFraudCheck();
    Http::fake(['https://portal.packzy.com/api/v1/fraud_check/score/*' => Http::response(steadfastScore())]);
    FinanceKit::actingAs(Role::SuperAdmin);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('source', 'couriers')
        ->assertJsonPath('fallback_from.reason', 'not_connected');

    $this->getJson('/api/v1/admin/risk/providers/bdcourier')->assertJsonPath('use_courier_checks', true);
    $this->putJson('/api/v1/admin/risk/fraud-check/settings', ['use_courier_checks' => false])->assertOk()
        ->assertJsonPath('use_courier_checks', false);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('connected', false)
        ->assertJsonPath('source', 'bdcourier')
        ->assertJsonPath('reason', 'not_connected')
        ->assertJsonPath('fallback_from', null);
});

it('keeps BD Courier as the answer when it answers, even with couriers connected', function (): void {
    bdcConnect();
    connectSteadfastFraudCheck();
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('courier-check-live'))]);
    FinanceKit::actingAs(Role::Manager);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('source', 'bdcourier')
        ->assertJsonPath('fallback_from', null);
    Http::assertSentCount(1);
});

it('guards PUT /risk/fraud-check/settings', function (Role $role, bool $allowed): void {
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->putJson('/api/v1/admin/risk/fraud-check/settings', ['use_courier_checks' => true]));
})->with(RoleMatrix::dataset(Permission::RiskManageRules));

// ---- 403 role matrix (rule 21)

it('guards GET /risk/fraud-check', function (Role $role, bool $allowed): void {
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678'));
})->with(RoleMatrix::dataset(Permission::RiskView));

it('guards GET /orders/{order}/fraud-check', function (Role $role, bool $allowed): void {
    $order = RiskKit::heldOrder();
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson("/api/v1/admin/orders/{$order->id}/fraud-check"));
})->with(RoleMatrix::dataset(Permission::OrdersView));

it('guards GET /risk/providers/bdcourier', function (Role $role, bool $allowed): void {
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson('/api/v1/admin/risk/providers/bdcourier'));
})->with(RoleMatrix::dataset(Permission::RiskView));

it('guards PUT /risk/providers/bdcourier', function (Role $role, bool $allowed): void {
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['api_key' => BDC_KEY]));
})->with(RoleMatrix::dataset(Permission::RiskManageRules));

it('guards DELETE /risk/providers/bdcourier', function (Role $role, bool $allowed): void {
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->deleteJson('/api/v1/admin/risk/providers/bdcourier'), 204);
})->with(RoleMatrix::dataset(Permission::RiskManageRules));

it('guards POST /risk/providers/bdcourier/test', function (Role $role, bool $allowed): void {
    Http::fake();
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', []));
})->with(RoleMatrix::dataset(Permission::RiskManageRules));

it('sends the key and phones only to BD Courier\'s own host (audit FU-R1)', function (): void {
    bdcConnect();
    FinanceKit::actingAs(Role::Manager);
    Http::fake(['api.bdcourier.com/courier-check' => Http::response(bdcFixture('courier-check-live'))]);

    // Another https host — a stranger's, or an internal one — is refused for save and test.
    foreach (['https://evil.example', 'https://10.0.0.5', 'https://user:pw@api.bdcourier.com', 'https://api.bdcourier.com:8443'] as $url) {
        $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['base_url' => $url])->assertStatus(422);
        $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['base_url' => $url])->assertStatus(422);
        $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['api_key' => 'typed', 'base_url' => $url])->assertStatus(422);
    }
    Http::assertNothingSent();
    expect(app(App\Domain\Risk\Services\BdCourierAccount::class)->baseUrl())->toBe('https://api.bdcourier.com');

    // A URL saved before the allowlist is never called: the default is used instead.
    $account = FraudCheckAccount::query()->firstOrFail();
    $account->credentials = [...$account->credentials, 'base_url' => 'https://evil.example'];
    $account->save();
    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()->assertJsonPath('connected', true);
    Http::assertSent(fn (ClientRequest $r): bool => str_starts_with($r->url(), 'https://api.bdcourier.com/'));
    Http::assertNotSent(fn (ClientRequest $r): bool => str_contains($r->url(), 'evil.example'));
});

it('needs the key typed again to move it to another allowed address, and audits the move (audit FU-R1)', function (): void {
    config(['risk.bdcourier.allowed_hosts' => ['api.bdcourier.com', 'api2.bdcourier.com']]);
    bdcConnect();
    FinanceKit::actingAs(Role::SuperAdmin);
    Http::fake(['api2.bdcourier.com/*' => Http::response(bdcFixture('check-connection'))]);

    // The saved key is not sent to a new address unless it is typed.
    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', ['base_url' => 'https://api2.bdcourier.com'])->assertStatus(422)
        ->assertJsonPath('errors.0.field', 'api_key');
    $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['base_url' => 'https://api2.bdcourier.com'])->assertStatus(422);
    Http::assertNothingSent();

    $this->putJson('/api/v1/admin/risk/providers/bdcourier', ['api_key' => BDC_KEY, 'base_url' => 'https://api2.bdcourier.com'])->assertOk()
        ->assertJsonPath('base_url', 'https://api2.bdcourier.com');
    expect(AuditSensitive::query()->latest('id')->first()?->after['base_url'] ?? null)
        ->toBe(['from' => null, 'to' => 'https://api2.bdcourier.com']);

    // Testing the saved address with the saved key still works.
    $this->postJson('/api/v1/admin/risk/providers/bdcourier/test', [])->assertOk()->assertJsonPath('ok', true);
});

it('never stores an empty answer as zeros (audit FU-R2)', function (array $body): void {
    bdcConnect();
    FinanceKit::actingAs(Role::Manager);
    Http::fake(['api.bdcourier.com/courier-check' => Http::response($body)]);

    $this->getJson('/api/v1/admin/risk/fraud-check?phone=01712345678')->assertOk()
        ->assertJsonPath('connected', false)
        ->assertJsonPath('reason', 'provider_error');
    expect(FraudCheckLookup::query()->count())->toBe(0)
        ->and(BdCourierClient::parse($body))->toBeNull();
})->with([
    'empty data' => [['status' => 'success', 'data' => []]],
    'empty object' => [['data' => new stdClass]],
    'empty courierData' => [['status' => 'success', 'courierData' => []]],
    'summary only' => [['status' => 'success', 'data' => ['summary' => ['total_parcel' => 0]]]],
    'entries without counts' => [['status' => 'success', 'data' => ['pathao' => ['name' => 'Pathao']]]],
]);
