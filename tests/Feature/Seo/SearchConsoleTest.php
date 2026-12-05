<?php

declare(strict_types=1);

use App\Domain\Seo\SearchConsole\SearchConsoleSettings;
use App\Http\Integrations\IntegrationHub;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Tests\Support\RoleMatrix;

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->seed(RolesAndPermissionsSeeder::class);
});

function gscStaff(Role $role = Role::ContentEditor): User
{
    $user = User::factory()->withRole($role)->create()->refresh();
    test()->flushHeaders();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    return $user;
}

test('guest cannot access search console endpoints', function (): void {
    $this->getJson('/api/v1/admin/seo/search-console/settings')->assertUnauthorized();
    $this->putJson('/api/v1/admin/seo/search-console/settings', [])->assertUnauthorized();
    $this->postJson('/api/v1/admin/seo/search-console/test')->assertUnauthorized();
    $this->getJson('/api/v1/admin/seo/search-console/performance')->assertUnauthorized();
    $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap')->assertUnauthorized();
});

test('staff without seo permissions receives 403', function (): void {
    gscStaff(Role::InventoryStaff);

    $this->getJson('/api/v1/admin/seo/search-console/settings')->assertForbidden();
    $this->putJson('/api/v1/admin/seo/search-console/settings', ['enabled' => true])->assertForbidden();
    $this->postJson('/api/v1/admin/seo/search-console/test')->assertForbidden();
    $this->getJson('/api/v1/admin/seo/search-console/performance')->assertForbidden();
    $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap')->assertForbidden();
});

test('staff with seo.view can read settings and performance, but cannot mutate', function (): void {
    $user = User::factory()->create()->refresh();
    $user->givePermissionTo('seo.view');
    test()->flushHeaders();
    auth()->forgetGuards();
    test()->actingAs($user, 'web');

    $this->getJson('/api/v1/admin/seo/search-console/settings')
        ->assertOk()
        ->assertJsonStructure([
            'enabled',
            'property_url',
            'verification_code',
            'has_credentials',
            'client_email_hint',
            'demo_mode',
            'is_connected',
        ]);

    $this->getJson('/api/v1/admin/seo/search-console/performance')
        ->assertOk()
        ->assertJsonStructure([
            'summary',
            'timeline',
            'top_queries',
            'top_pages',
            'period',
            'is_demo',
        ]);

    $this->putJson('/api/v1/admin/seo/search-console/settings', ['enabled' => true])->assertForbidden();
    $this->postJson('/api/v1/admin/seo/search-console/test')->assertForbidden();
    $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap')->assertForbidden();
});

test('updating search console settings validates and encrypts credentials', function (): void {
    gscStaff(Role::SuperAdmin);

    // Invalid JSON rejected
    $this->putJson('/api/v1/admin/seo/search-console/settings', [
        'service_account_json' => 'invalid-json-content',
    ])->assertUnprocessable()->assertJsonFragment(['field' => 'service_account_json']);

    // Valid update
    $fakeServiceAccount = json_encode([
        'type' => 'service_account',
        'project_id' => 'toymart-prod',
        'client_email' => 'gsc-crawler@toymart-prod.iam.gserviceaccount.com',
        'private_key' => '-----BEGIN RSA PRIVATE KEY-----\nMIIE...\n-----END RSA PRIVATE KEY-----',
    ], JSON_THROW_ON_ERROR);

    $response = $this->putJson('/api/v1/admin/seo/search-console/settings', [
        'enabled' => true,
        'property_url' => 'sc-domain:smartjuniorbd.com',
        'verification_code' => 'google-site-verification-12345',
        'service_account_json' => $fakeServiceAccount,
        'demo_mode' => false,
    ]);

    $response->assertOk()
        ->assertJson([
            'enabled' => true,
            'property_url' => 'sc-domain:smartjuniorbd.com',
            'verification_code' => 'google-site-verification-12345',
            'has_credentials' => true,
            'demo_mode' => false,
            'is_connected' => true,
        ]);

    expect($response->json('client_email_hint'))->toContain('@toymart-prod.iam.gserviceaccount.com');

    // Raw JSON is never returned in API responses
    $this->assertArrayNotHasKey('service_account_json', $response->json());
    $this->assertArrayNotHasKey('private_key', $response->json());

    // Settings class loads encrypted credentials properly
    $settings = app(SearchConsoleSettings::class);
    expect($settings->hasCredentials())->toBeTrue();
    expect($settings->clientEmailHint())->toContain('@toymart-prod.iam.gserviceaccount.com');
});

test('performance endpoint returns demo metrics when demo mode is active', function (): void {
    gscStaff(Role::ContentEditor);

    $this->putJson('/api/v1/admin/seo/search-console/settings', [
        'enabled' => true,
        'demo_mode' => true,
    ])->assertOk();

    $response = $this->getJson('/api/v1/admin/seo/search-console/performance?days=28');

    $response->assertOk()
        ->assertJson([
            'is_demo' => true,
            'period' => [
                'days' => 28,
            ],
        ]);

    $data = $response->json();
    expect($data['summary']['clicks'])->toBeGreaterThan(0);
    expect($data['summary']['impressions'])->toBeGreaterThan(0);
    expect($data['top_queries'])->not->toBeEmpty();
    expect($data['top_pages'])->not->toBeEmpty();
});

test('test endpoint returns demo success when demo mode is active', function (): void {
    gscStaff(Role::ContentEditor);

    $this->putJson('/api/v1/admin/seo/search-console/settings', [
        'enabled' => true,
        'demo_mode' => true,
    ])->assertOk();

    $this->postJson('/api/v1/admin/seo/search-console/test')
        ->assertOk()
        ->assertJson([
            'success' => true,
        ]);
});

test('submit sitemap endpoint simulates submission in demo mode', function (): void {
    gscStaff(Role::ContentEditor);

    $this->putJson('/api/v1/admin/seo/search-console/settings', [
        'enabled' => true,
        'demo_mode' => true,
        'property_url' => 'sc-domain:smartjuniorbd.com',
    ])->assertOk();

    $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap')
        ->assertOk()
        ->assertJson([
            'status' => 'submitted',
        ]);
});

test('storefront seo settings endpoint includes google verification code', function (): void {
    $settings = app(SearchConsoleSettings::class);
    $settings->save([
        'enabled' => true,
        'verification_code' => 'verification-token-xyz-123',
    ]);

    $token = User::factory()->create()->createToken('storefront', ['storefront:read'])->plainTextToken;
    auth()->forgetGuards();

    $response = $this->withToken($token)->getJson('/api/v1/storefront/seo/settings');

    $response->assertOk()
        ->assertJson([
            'google_site_verification' => 'verification-token-xyz-123',
        ]);
});

test('integration hub displays search console status dynamically', function (): void {
    $settings = app(SearchConsoleSettings::class);

    // 1. Not connected
    $settings->save(['enabled' => false, 'demo_mode' => false]);
    $hub = app(IntegrationHub::class)->all(null);
    $gsc = collect($hub)->firstWhere('key', 'search_console');
    expect($gsc)->not->toBeNull();
    expect($gsc['status'])->toBe('not_connected');

    // 2. Demo mode
    $settings->save(['enabled' => true, 'demo_mode' => true]);
    $hub = app(IntegrationHub::class)->all(null);
    $gsc = collect($hub)->firstWhere('key', 'search_console');
    expect($gsc['status'])->toBe('test_mode');
});

test('guards every search console endpoint across the role matrix', function (): void {
    RoleMatrix::assert($this, Permission::SeoView, fn () => $this->getJson('/api/v1/admin/seo/search-console/settings'));
    RoleMatrix::assert($this, Permission::SeoView, fn () => $this->getJson('/api/v1/admin/seo/search-console/performance'));
    RoleMatrix::assert($this, Permission::SeoManage, fn () => $this->putJson('/api/v1/admin/seo/search-console/settings', ['enabled' => false]));
    RoleMatrix::assert($this, Permission::SeoManage, fn () => $this->postJson('/api/v1/admin/seo/search-console/test'));
    RoleMatrix::assert($this, Permission::SeoManage, fn () => $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap'));
});
