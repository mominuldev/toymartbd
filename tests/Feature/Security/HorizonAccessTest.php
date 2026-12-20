<?php

declare(strict_types=1);

use App\Domain\Staff\Services\TwoFactor;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\Enums\SettingGroup;
use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

/*
 * The Horizon dashboard outside APP_ENV=local (audit S-13): an active staff member with
 * settings.view who has met the two-factor requirement, the same bar as the admin.
 */

beforeEach(function (): void {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('refuses a guest', function (): void {
    $this->get('/horizon')->assertForbidden();
});

it('refuses staff without settings.view', function (): void {
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo(Permission::OrdersView->value);

    $this->actingAs($user, 'web')->get('/horizon')->assertForbidden();
});

it('lets an active staff member with settings.view in', function (): void {
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo(Permission::SettingsView->value);

    $this->actingAs($user, 'web')->get('/horizon')->assertOk();
});

it('lets the owner in', function (): void {
    $this->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web')->get('/horizon')->assertOk();
});

it('refuses a deactivated account, even the owner', function (): void {
    $owner = User::factory()->withRole(Role::SuperAdmin)->create(['is_active' => false])->refresh();

    $this->actingAs($owner, 'web')->get('/horizon')->assertForbidden();
});

it('refuses an owner who has not enrolled in two-factor while it is required', function (): void {
    config(['auth.two_factor.enforce' => true]);
    Setting::put(TwoFactor::SETTING, true, SettingGroup::System);
    $owner = User::factory()->withRole(Role::SuperAdmin)->create()->refresh();

    $this->actingAs($owner, 'web')->get('/horizon')->assertForbidden();
});
