<?php

declare(strict_types=1);

use App\Domain\Inventory\Models\StockLocation;
use App\Domain\Pos\Actions\ChargeSale;
use App\Domain\Pos\Actions\HoldSale;
use App\Domain\Pos\Actions\OpenRegisterSession;
use App\Domain\Pos\DTOs\SaleData;
use App\Domain\Pos\DTOs\TenderInput;
use App\Domain\Pos\Enums\CounterTender;
use App\Domain\Pos\Models\PosSession;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use App\Support\Money;
use App\Support\PhoneNumber;
use Database\Seeders\RolesAndPermissionsSeeder;
use Tests\Feature\Pos\PosKit;

/*
 * Audit FU-A1 (rule 20): the POS returns a customer's full number only to customers.view_pii,
 * or when the cashier typed that exact number. A role created under rule 20b with pos.use
 * alone still sells to anyone whose number it types, but cannot harvest numbers from the
 * name search, the recent list, the due quote/collection or the held-sales list.
 */

const PII_MASKED = '018****2310';

/** A drawer opened by `$user`, with ৳500 on Rahima's due and a parked cart carrying her number. */
function piiDrawer(User $user, int $variantId): PosSession
{
    $drawer = app(OpenRegisterSession::class)->handle(StockLocation::query()->where('code', 'ctg')->sole()->id, 'R-'.$user->id, Money::of('1000'), $user->id);
    app(ChargeSale::class)->handle(new SaleData(
        sessionId: $drawer->id,
        lines: [$variantId => 1],
        tenders: [new TenderInput(CounterTender::Due, Money::of('500'))],
        expectedTotal: Money::of('500'),
        cashierId: $user->id,
        phone: PhoneNumber::parse(PosKit::PHONE),
        customerName: 'Rahima Akter',
        canSellOnDue: true,
    ));
    app(HoldSale::class)->handle($drawer, [$variantId => 1], null, PhoneNumber::parse(PosKit::PHONE), 'Rahima', $user->id, 'Rahima Akter');

    return $drawer;
}

function piiUser(bool $viewPii): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo(...array_map(static fn (Permission $p): string => $p->value, $viewPii ? [Permission::PosUse, Permission::CustomersViewPii] : [Permission::PosUse]));
    test()->actingAs($user, 'web');

    return $user;
}

beforeEach(function (): void {
    $this->toy = PosKit::variant(PosKit::branch(), 50, '500.00');
});

it('masks the customer search for pos.use without customers.view_pii, except the exact typed number', function (): void {
    piiDrawer(piiUser(false), $this->toy->id);

    foreach (['/pos/customers/search?q=rahima', '/pos/customers/search', '/pos/customers/search?q=552310'] as $url) {
        $this->getJson('/api/v1/admin'.$url)->assertOk()
            ->assertJsonPath('data.0.name', 'Rahima Akter')
            ->assertJsonPath('data.0.phone', null)
            ->assertJsonPath('data.0.phone_masked', PII_MASKED);
    }
    // The cashier typed the whole number: echoing it back reveals nothing, and the sale needs it.
    $this->getJson('/api/v1/admin/pos/customers/search?q='.PosKit::PHONE)->assertOk()->assertJsonPath('data.0.phone', PosKit::PHONE);
    $this->getJson('/api/v1/admin/pos/customers/search?q=%2B88'.PosKit::PHONE)->assertOk()->assertJsonPath('data.0.phone', PosKit::PHONE);
});

it('masks the due quote, the due collection and the held-sales list, but resuming returns the number', function (): void {
    $drawer = piiDrawer(piiUser(false), $this->toy->id);
    $body = ['customer_phone' => PosKit::PHONE, 'tenders' => [['method' => 'cash', 'amount' => '200']]];

    $this->postJson("/api/v1/admin/pos/sessions/{$drawer->id}/due-collections/quote", $body)->assertOk()
        ->assertJsonPath('customer.phone', null)->assertJsonPath('customer.phone_masked', PII_MASKED);
    $this->withHeader('Idempotency-Key', 'pii-due-1')->postJson("/api/v1/admin/pos/sessions/{$drawer->id}/due-collections", $body)->assertCreated()
        ->assertJsonPath('customer.phone', null)->assertJsonPath('customer.phone_masked', PII_MASKED);

    $hold = $this->getJson("/api/v1/admin/pos/sessions/{$drawer->id}/holds")->assertOk()
        ->assertJsonPath('data.0.customer_phone', null)->assertJsonPath('data.0.customer_phone_masked', PII_MASKED)
        ->json('data.0.id');
    $this->postJson("/api/v1/admin/pos/holds/{$hold}/resume")->assertOk()->assertJsonPath('customer_phone', PosKit::PHONE);
    $this->postJson("/api/v1/admin/pos/sessions/{$drawer->id}/holds", ['lines' => PosKit::lines([$this->toy->id => 1]), 'customer_phone' => PosKit::PHONE])
        ->assertCreated()->assertJsonPath('customer_phone', PosKit::PHONE);
});

it('shows the full number with customers.view_pii', function (): void {
    $drawer = piiDrawer(piiUser(true), $this->toy->id);

    $this->getJson('/api/v1/admin/pos/customers/search?q=rahima')->assertOk()->assertJsonPath('data.0.phone', PosKit::PHONE)->assertJsonPath('data.0.phone_masked', PII_MASKED);
    $this->postJson("/api/v1/admin/pos/sessions/{$drawer->id}/due-collections/quote", ['customer_phone' => PosKit::PHONE, 'tenders' => []])->assertOk()
        ->assertJsonPath('customer.phone', PosKit::PHONE);
    $this->getJson("/api/v1/admin/pos/sessions/{$drawer->id}/holds")->assertOk()->assertJsonPath('data.0.customer_phone', PosKit::PHONE);
});

it('gives the default counter roles customers.view_pii, so the masking changes nothing for them', function (Role $role): void {
    expect($role->permissions())->toContain(Permission::PosUse, Permission::CustomersViewPii);
})->with([Role::OrderOperator, Role::Manager]);
