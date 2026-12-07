<?php

declare(strict_types=1);

use App\Domain\Notification\Drivers\ReveSmsGateway;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\RoleMatrix;

/*
 * SMS balance at Admin → Integrations → Messaging. The REVE call is
 * POST {base_url}/api/v2/balance {apikey, secretkey, clienttransid}, from the provider's
 * SMSServer Postman collection (2026-12-08), which has NO sample response, so the bodies
 * below are plausible shapes rather than observed ones. What matters, and is pinned here:
 * a figure only when the provider plainly gives one, and never a zero instead of an error.
 */

const BAL_URL = '/api/v1/admin/settings/messaging/balance';

beforeEach(function (): void {
    Http::preventStrayRequests();
    config([
        'notifications.sms.driver' => 'reve',
        'notifications.sms.drivers.reve' => [
            'base_url' => 'https://smpp.example.test:7790',
            'api_key' => 'bal-api-key-0000-KEY1',
            'secret_key' => 'bal-secret-000-SEC2',
            'sender_id' => '8809612345678',
            'timeout' => 5,
        ],
    ]);
});

function balanceAdmin(): void
{
    (new RolesAndPermissionsSeeder)->run();
    test()->actingAs(User::factory()->withRole(Role::SuperAdmin)->create()->refresh(), 'web');
}

it('posts the credentials in a JSON body, never the URL', function (): void {
    Http::fake(['smpp.example.test:7790/api/v2/balance' => Http::response(['Status' => '0', 'Balance' => '1234.56'])]);

    $balance = app(ReveSmsGateway::class)->balance();

    expect($balance->status->value)->toBe('available')->and($balance->amount)->toBe('1234.56');
    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
        && $r->url() === 'https://smpp.example.test:7790/api/v2/balance'
        && ! str_contains($r->url(), 'bal-api-key')
        && $r['apikey'] === 'bal-api-key-0000-KEY1'
        && $r['secretkey'] === 'bal-secret-000-SEC2'
        && is_string($r['clienttransid']) && $r['clienttransid'] !== '');
});

it('reads a balance field in any case, nested one level, or a bare-number body', function (mixed $body, string $expected): void {
    Http::fake(['*' => is_string($body) ? Http::response($body, 200, ['Content-Type' => 'text/plain']) : Http::response($body)]);

    expect(app(ReveSmsGateway::class)->balance()->amount)->toBe($expected);
})->with([
    'Balance string' => [['Balance' => '250.00'], '250.00'],
    'lowercase number' => [['balance' => 42], '42'],
    'thousands comma' => [['currentBalance' => '1,250.75'], '1250.75'],
    'nested' => [['Status' => '0', 'data' => ['balance' => '9.5']], '9.5'],
    'plain text' => ['  318.40 ', '318.40'],
]);

it('reports the provider’s error and never a zero', function (array $body, string $expected): void {
    Http::fake(['*' => Http::response($body)]);

    $balance = app(ReveSmsGateway::class)->balance();

    expect($balance->status->value)->toBe('unavailable')
        ->and($balance->amount)->toBeNull()
        ->and($balance->error)->toBe($expected);
})->with([
    'bad keys' => [['Status' => '109', 'Text' => 'Invalid api key/secret key'], 'reve 109: Invalid api key/secret key'],
    'unknown shape' => [['Status' => '0', 'Text' => ''], 'reve: unexpected balance response (HTTP 200).'],
    'non-numeric balance' => [['Balance' => 'N/A'], 'reve: unexpected balance response (HTTP 200).'],
]);

it('says the provider is unreachable on a connection failure, without logging a credential', function (): void {
    Http::fake(fn () => throw new ConnectionException('timed out'));
    Log::spy();

    $balance = app(ReveSmsGateway::class)->balance();

    expect($balance->status->value)->toBe('unavailable')->and($balance->error)->toBe('reve: could not reach the SMS provider.');
    Log::shouldHaveReceived('warning')->withArgs(fn (string $m, array $c): bool => ! str_contains(json_encode($c) ?: '', 'bal-'));
});

it('is not configured, and calls nobody, when a credential is missing', function (): void {
    config(['notifications.sms.drivers.reve.secret_key' => null]);
    Http::fake();

    $balance = app(ReveSmsGateway::class)->balance();

    expect($balance->status->value)->toBe('not_configured')->and($balance->error)->toContain('secret_key');
    Http::assertNothingSent();
});

it('serves the balance at GET /settings/messaging/balance', function (): void {
    balanceAdmin();
    Http::fake(['*' => Http::response(['Balance' => '500.25'])]);

    $this->getJson(BAL_URL)
        ->assertOk()
        ->assertJsonPath('driver', 'reve')
        ->assertJsonPath('status', 'available')
        ->assertJsonPath('amount', '500.25')
        ->assertJsonPath('error', null)
        ->assertJsonStructure(['checked_at']);
});

it('answers unsupported for a driver with no balance API, without calling anyone', function (string $driver): void {
    balanceAdmin();
    config(['notifications.sms.driver' => $driver]);
    Http::fake();

    $this->getJson(BAL_URL)->assertOk()->assertJsonPath('status', 'unsupported')->assertJsonPath('amount', null);
    Http::assertNothingSent();
})->with(['log', 'null']);

it('guards GET /settings/messaging/balance with settings.manage_integrations', function (Role $role, bool $allowed): void {
    Http::fake(['*' => Http::response(['Balance' => '1'])]);
    RoleMatrix::assertFor($this, $role, $allowed, fn () => $this->getJson(BAL_URL));
})->with(RoleMatrix::dataset(Permission::SettingsManageIntegrations));
