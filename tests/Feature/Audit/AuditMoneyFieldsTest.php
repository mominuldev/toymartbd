<?php

declare(strict_types=1);

use App\Models\AuditSensitive;
use App\Models\Enums\AuditAction;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/*
 * Audit FU-A3: audit.view is not a money permission (it is not in revealsMoney()), so the
 * activity log shows a money field — cost price, refund, capital, supplier payment and ad
 * spend amounts — only to a reader holding the permission that reads that figure on its own
 * screen. Without it the field is listed as changed, `hidden: true`, both values null; the
 * export writes "hidden". The public selling price is not withheld.
 */

/** One row per money-carrying action, newest last: [action, before, after, the money field, its permission]. */
function moneyRows(): array
{
    return [
        [AuditAction::CostChanged, ['cost_price' => '1050.00'], ['cost_price' => '1120.00'], 'cost_price', Permission::CatalogViewCost],
        [AuditAction::RefundCreated, null, ['order_id' => 1, 'amount' => '850.00'], 'amount', Permission::RefundsView],
        [AuditAction::RefundApproved, ['status' => 'requested'], ['status' => 'approved', 'amount' => '850.00'], 'amount', Permission::RefundsView],
        [AuditAction::CapitalEntryRecorded, null, ['kind' => 'drawing', 'amount' => '25000.00'], 'amount', Permission::FinanceView],
        [AuditAction::CapitalEntryReversed, ['reversed' => false], ['reversed' => true, 'amount' => '25000.00'], 'amount', Permission::FinanceView],
        [AuditAction::SupplierPaymentReversed, ['reversed' => false], ['reversed' => true, 'amount' => '4200.00'], 'amount', Permission::FinanceView],
        [AuditAction::AdSpendCreated, null, ['campaign' => 'Eid', 'amount' => '3000.00'], 'amount', Permission::ReportsView],
        [AuditAction::AdSpendUpdated, ['campaign' => 'Eid', 'amount' => '3000.00'], ['campaign' => 'Eid', 'amount' => '3500.00'], 'amount', Permission::ReportsView],
        [AuditAction::AdSpendDeleted, ['campaign' => 'Eid', 'amount' => '3500.00'], null, 'amount', Permission::ReportsView],
    ];
}

function auditReader(Permission ...$permissions): User
{
    (new RolesAndPermissionsSeeder)->run();
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo(...array_map(static fn (Permission $p): string => $p->value, [Permission::AuditView, Permission::ReportsExport, ...$permissions]));
    test()->actingAs($user, 'web');

    foreach (moneyRows() as [$action, $before, $after]) {
        AuditSensitive::query()->create(['action' => $action, 'before' => $before, 'after' => $after]);
    }
    AuditSensitive::query()->create(['action' => AuditAction::PriceChanged, 'before' => ['price' => '1500.00'], 'after' => ['price' => '1450.00']]);

    return $user;
}

/** @return array<string, array<string, mixed>> kind => the money field's change */
function moneyChanges(mixed $data): array
{
    $out = [];
    foreach ((array) $data as $row) {
        foreach ($row['changes'] as $change) {
            if (in_array($change['field'], ['cost_price', 'amount', 'price'], true)) {
                $out[$row['action']] = $change;
            }
        }
    }

    return $out;
}

it('hides every money amount from audit.view alone, and keeps the public price', function (): void {
    auditReader();

    $changes = moneyChanges($this->getJson('/api/v1/admin/audit')->assertOk()->json('data'));

    foreach (moneyRows() as [$action, , , $field]) {
        expect($changes[$action->value])->toBe(['field' => $field, 'before' => null, 'after' => null, 'hidden' => true]);
    }
    expect($changes['price_changed'])->toBe(['field' => 'price', 'before' => '1500.00', 'after' => '1450.00', 'hidden' => false]);

    $response = $this->get('/api/v1/admin/audit/export', ['Accept' => 'application/json'])->assertOk();
    $csv = (string) file_get_contents($response->baseResponse->getFile()->getPathname());
    expect($csv)->toContain('cost_price: hidden')->toContain('amount: hidden')
        ->not->toContain('1120.00')->not->toContain('850.00')->not->toContain('25000.00')->not->toContain('4200.00')->not->toContain('3500.00');
});

it('shows each amount with the permission that reads it on its own screen, and only that one', function (Permission $permission): void {
    auditReader($permission);

    $changes = moneyChanges($this->getJson('/api/v1/admin/audit')->assertOk()->json('data'));

    foreach (moneyRows() as [$action, , , , $needs]) {
        expect($changes[$action->value]['hidden'])->toBe($needs !== $permission, $action->value);
    }
    expect($changes['cost_changed']['after'] ?? null)->toBe($permission === Permission::CatalogViewCost ? '1120.00' : null);
})->with([Permission::CatalogViewCost, Permission::RefundsView, Permission::FinanceView, Permission::ReportsView]);

it('hides nothing from the default roles that hold audit.view', function (Role $role): void {
    expect($role->permissions())->toContain(Permission::CatalogViewCost, Permission::RefundsView, Permission::FinanceView, Permission::ReportsView);
})->with(fn (): array => array_values(array_filter(Role::cases(), static fn (Role $r): bool => in_array(Permission::AuditView, $r->permissions(), true))));
