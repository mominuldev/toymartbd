<?php

declare(strict_types=1);

use App\Domain\Catalog\Models\ProductVariant;
use App\Domain\Purchasing\Models\Supplier;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Tests\Feature\Purchasing\PurchasingKit as Kit;

/*
 * Audit FU-A2: the PO and receipt previews gate cost exactly as the saved PO and receipt do —
 * the supplier's last price, the PO's unit costs and the moving-average cost need
 * catalog.view_cost. A custom role (rule 20b) with purchasing.create / purchasing.receive alone
 * still sees what it typed (line totals, the extra costs it entered), never the rest.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    config(['services.storefront.url' => '', 'services.storefront.revalidate_secret' => '']);
    (new RolesAndPermissionsSeeder)->run();
    $this->supplier = Supplier::factory()->create();
    $this->variant = ProductVariant::factory()->create();
    // An earlier PO from this supplier: its unit cost is "what they last charged".
    $this->po = Kit::purchase([[$this->variant, 10, '50']], $this->supplier);
});

function quoteUser(Permission ...$permissions): User
{
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo(...array_map(static fn (Permission $p): string => $p->value, $permissions));
    test()->actingAs($user, 'web');

    return $user;
}

it('hides the supplier\'s last price from the PO quote without catalog.view_cost', function (bool $viewCost): void {
    quoteUser(...($viewCost ? [Permission::PurchasingCreate, Permission::CatalogViewCost] : [Permission::PurchasingCreate]));

    $this->postJson('/api/v1/admin/purchases/quote', [
        'supplier_id' => $this->supplier->id,
        'lines' => [['variant_id' => $this->variant->id, 'quantity' => 3, 'unit_cost' => '60']],
    ])->assertOk()
        // What the user typed is theirs to see.
        ->assertJsonPath('total', '180.00')
        ->assertJsonPath('lines.0.line_total', '180.00')
        ->assertJsonPath('cost_visible', $viewCost)
        ->assertJsonPath('lines.0.last_unit_cost', $viewCost ? '50.0000' : null);
})->with(['with catalog.view_cost' => true, 'without' => false]);

it('hides PO costs and average cost from the receipt quote without catalog.view_cost', function (bool $viewCost): void {
    quoteUser(...($viewCost ? [Permission::PurchasingReceive, Permission::CatalogViewCost] : [Permission::PurchasingReceive]));

    $response = $this->postJson("/api/v1/admin/purchases/{$this->po->id}/receipts/quote", [
        'lines' => [['purchase_item_id' => $this->po->items[0]->id, 'quantity' => 4]],
        'freight' => '20',
    ])->assertOk()
        ->assertJsonPath('units', 4)
        ->assertJsonPath('freight', '20.00')
        ->assertJsonPath('landed_total', '20.00')
        ->assertJsonPath('cost_visible', $viewCost)
        ->assertJsonPath('lines.0.quantity', 4);

    $hidden = ['goods_value', 'payable_amount', 'lines.0.unit_cost', 'lines.0.line_value', 'lines.0.allocated_cost', 'lines.0.landed_unit_cost', 'lines.0.avg_cost_before', 'lines.0.avg_cost_after'];
    foreach ($hidden as $path) {
        $viewCost ? expect($response->json($path))->not->toBeNull() : expect($response->json($path))->toBeNull();
    }
    if ($viewCost) {
        $response->assertJsonPath('goods_value', '200.00')->assertJsonPath('payable_amount', '220.00');
    }
})->with(['with catalog.view_cost' => true, 'without' => false]);

it('shows cost on both quotes to every default role that can reach them', function (Role $role): void {
    expect($role->permissions())->toContain(Permission::CatalogViewCost);
})->with(fn (): array => array_values(array_filter(Role::cases(), static fn (Role $r): bool => in_array(Permission::PurchasingCreate, $r->permissions(), true) || in_array(Permission::PurchasingReceive, $r->permissions(), true))));
