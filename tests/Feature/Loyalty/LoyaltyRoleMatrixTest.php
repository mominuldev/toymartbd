<?php

declare(strict_types=1);

use App\Domain\Customer\Models\Customer;
use App\Domain\Loyalty\DTOs\LoyaltyProgram;
use App\Models\Enums\Permission;
use Illuminate\Support\Str;
use Tests\Support\RoleMatrix;

/*
 * 403 role matrix for every loyalty endpoint (CLAUDE.md rule 21).
 */

beforeEach(function (): void {
    $this->customer = Customer::factory()->create();
});

it('guards the loyalty read endpoints with loyalty.view', function (string $uri): void {
    RoleMatrix::assert($this, Permission::LoyaltyView, fn () => $this->getJson('/api/v1/admin/loyalty/'.$uri));
})->with(['overview', 'members', 'ledger', 'settings']);

it('guards a customer\'s loyalty and ledger with loyalty.view', function (string $suffix): void {
    RoleMatrix::assert($this, Permission::LoyaltyView, fn () => $this->getJson("/api/v1/admin/customers/{$this->customer->id}/loyalty{$suffix}"));
})->with(['', '/ledger']);

it('guards PUT /loyalty/settings with settings.update', function (): void {
    $body = LoyaltyProgram::placeholder()->toArray();
    unset($body['earn_online']);
    RoleMatrix::assert($this, Permission::SettingsUpdate, fn () => $this->putJson('/api/v1/admin/loyalty/settings', $body));
});

it('guards POST /customers/{customer}/loyalty/adjustments with loyalty.adjust', function (): void {
    RoleMatrix::assert($this, Permission::LoyaltyAdjust, fn () => $this->postJson(
        "/api/v1/admin/customers/{$this->customer->id}/loyalty/adjustments",
        ['direction' => 'add', 'points' => 10, 'reason' => 'goodwill_late_delivery'],
        ['Idempotency-Key' => (string) Str::uuid()],
    ), 201);
});

it('refuses a guest with 401 on every loyalty endpoint', function (string $method, string $uri): void {
    $uri = str_replace('{c}', (string) $this->customer->id, $uri);
    $this->json($method, '/api/v1/admin/'.$uri, [], ['Idempotency-Key' => (string) Str::uuid()])
        ->assertUnauthorized()
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/unauthenticated');
})->with([
    ['GET', 'loyalty/overview'],
    ['GET', 'loyalty/members'],
    ['GET', 'loyalty/ledger'],
    ['GET', 'loyalty/settings'],
    ['PUT', 'loyalty/settings'],
    ['GET', 'customers/{c}/loyalty'],
    ['GET', 'customers/{c}/loyalty/ledger'],
    ['POST', 'customers/{c}/loyalty/adjustments'],
]);
