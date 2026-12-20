<?php

declare(strict_types=1);

use App\Domain\Monitoring\Queries\IntegrationHub;
use App\Domain\Seo\SearchConsole\SearchConsoleSettings;
use App\Models\Enums\Permission;
use App\Models\Enums\Role;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\Client\Request;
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
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => true]);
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
    // Demo mode, so an allowed role gets figures (200) rather than `search-console-not-connected`.
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => true]);
    RoleMatrix::assert($this, Permission::SeoView, fn () => $this->getJson('/api/v1/admin/seo/search-console/settings'));
    RoleMatrix::assert($this, Permission::SeoView, fn () => $this->getJson('/api/v1/admin/seo/search-console/performance'));
    RoleMatrix::assert($this, Permission::SeoManage, fn () => $this->putJson('/api/v1/admin/seo/search-console/settings', ['enabled' => false]));
    RoleMatrix::assert($this, Permission::SeoManage, fn () => $this->postJson('/api/v1/admin/seo/search-console/test'));
    RoleMatrix::assert($this, Permission::SeoManage, fn () => $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap'));
});

// ── Audit S-3: honest states, no made-up figures, no Google text ──────────────────────────────

/** Saves a live (non-demo) connection with a real RSA key, so the JWT signs and Http::fake answers. */
function gscConnect(): void
{
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $pem);

    app(SearchConsoleSettings::class)->save([
        'enabled' => true,
        'demo_mode' => false,
        'property_url' => 'sc-domain:smartjuniorbd.com',
        'service_account_json' => json_encode([
            'type' => 'service_account',
            'client_email' => 'gsc@toymart-prod.iam.gserviceaccount.com',
            'private_key' => $pem,
        ], JSON_THROW_ON_ERROR),
    ]);
}

const GSC_UPSTREAM_SECRET = 'upstream-body-with-internal-detail-7731';

test('performance is a 409 not-connected problem, never demo figures, when not connected and demo mode is off', function (): void {
    gscStaff(Role::ContentEditor);
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => false]);

    $this->getJson('/api/v1/admin/seo/search-console/performance')
        ->assertStatus(409)
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/search-console-not-connected')
        ->assertJsonMissingPath('summary')
        ->assertJsonMissingPath('is_demo');
});

test('switching demo mode off does not keep serving cached demo figures', function (): void {
    gscStaff(Role::ContentEditor);
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => true]);
    $this->getJson('/api/v1/admin/seo/search-console/performance')->assertOk()->assertJsonPath('is_demo', true);

    app(SearchConsoleSettings::class)->save(['demo_mode' => false]);

    $this->getJson('/api/v1/admin/seo/search-console/performance')->assertStatus(409);
});

test('a Google failure is a 503 unavailable problem with a reason, not demo figures or Google text', function (): void {
    gscStaff(Role::ContentEditor);
    gscConnect();
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'searchconsole.googleapis.com/*' => Http::response(GSC_UPSTREAM_SECRET, 500),
    ]);

    $response = $this->getJson('/api/v1/admin/seo/search-console/performance')
        ->assertStatus(503)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/search-console-unavailable')
        ->assertJsonPath('errors.0.message', 'provider_error')
        ->assertJsonMissingPath('is_demo');

    expect($response->getContent())->not->toContain(GSC_UPSTREAM_SECRET);
});

test('a refused service-account key is reported as auth_failed without the OAuth body', function (): void {
    gscStaff(Role::ContentEditor);
    gscConnect();
    Http::fake(['oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant', 'error_description' => GSC_UPSTREAM_SECRET], 400)]);

    $response = $this->getJson('/api/v1/admin/seo/search-console/performance')
        ->assertStatus(503)
        ->assertJsonPath('errors.0.message', 'auth_failed');

    expect($response->getContent())->not->toContain(GSC_UPSTREAM_SECRET);
});

test('live performance compares with the previous period instead of fixed change figures', function (): void {
    gscStaff(Role::ContentEditor);
    gscConnect();
    $this->travelTo(CarbonImmutable::parse('2026-12-21 12:00', 'Asia/Dhaka'));
    // days=7: this period 2026-12-12 … 2026-12-19 (8 dates), the previous one 2026-12-04 … 2026-12-11.
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'searchconsole.googleapis.com/*' => function (Request $request) {
            $dimension = $request->data()['dimensions'][0] ?? null;
            if ($dimension === 'date') {
                expect($request->data()['startDate'])->toBe('2026-12-04')
                    ->and($request->data()['endDate'])->toBe('2026-12-19');

                return Http::response(['rows' => [
                    ['keys' => ['2026-12-05'], 'clicks' => 40, 'impressions' => 1000, 'ctr' => 0.04, 'position' => 9.0],
                    ['keys' => ['2026-12-11'], 'clicks' => 10, 'impressions' => 1000, 'ctr' => 0.01, 'position' => 9.0],
                    ['keys' => ['2026-12-12'], 'clicks' => 30, 'impressions' => 1500, 'ctr' => 0.02, 'position' => 8.0],
                    ['keys' => ['2026-12-19'], 'clicks' => 45, 'impressions' => 1500, 'ctr' => 0.03, 'position' => 6.0],
                ]]);
            }

            return Http::response(['rows' => [['keys' => [$dimension === 'query' ? 'wooden puzzle' : 'https://smartjuniorbd.com/'], 'clicks' => 5, 'impressions' => 50, 'ctr' => 0.1, 'position' => 3.0]]]);
        },
    ]);

    $this->getJson('/api/v1/admin/seo/search-console/performance?days=7')
        ->assertOk()
        ->assertJsonPath('is_demo', false)
        ->assertJsonPath('summary.clicks', 75)
        ->assertJsonPath('summary.impressions', 3000)
        ->assertJsonPath('summary.clicks_change', 50)       // 75 against 50
        ->assertJsonPath('summary.impressions_change', 50)  // 3,000 against 2,000
        ->assertJsonCount(2, 'timeline')
        ->assertJsonPath('timeline.0.date', '2026-12-12')
        ->assertJsonPath('top_queries.0.query', 'wooden puzzle');
});

test('a forced refresh reaches Google at most once a minute', function (): void {
    gscStaff(Role::ContentEditor);
    gscConnect();
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'searchconsole.googleapis.com/*' => Http::response(['rows' => []]),
    ]);

    $this->getJson('/api/v1/admin/seo/search-console/performance')->assertOk();         // 3 queries, then cached
    $this->getJson('/api/v1/admin/seo/search-console/performance?refresh=1')->assertOk(); // 3 more
    $this->getJson('/api/v1/admin/seo/search-console/performance?refresh=1')->assertOk(); // throttled: cache

    Http::assertSentCount(1 + 3 + 3); // one token exchange (cached), two rounds of three queries
});

test('performance refuses a non-integer days value and clamps an integer one', function (): void {
    gscStaff(Role::ContentEditor);
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => true]);

    $this->getJson('/api/v1/admin/seo/search-console/performance?days=abc')->assertUnprocessable();
    $this->getJson('/api/v1/admin/seo/search-console/performance?days=500')->assertOk()->assertJsonPath('period.days', 90);
});

test('the connection test answers a fixed message and a reason, never Google text', function (): void {
    gscStaff(Role::SuperAdmin);
    gscConnect();
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'searchconsole.googleapis.com/*' => Http::response(GSC_UPSTREAM_SECRET, 403),
    ]);

    $response = $this->postJson('/api/v1/admin/seo/search-console/test')
        ->assertOk()
        ->assertJson(['success' => false, 'reason' => 'no_access']);

    expect($response->getContent())->not->toContain(GSC_UPSTREAM_SECRET)
        ->and($response->json('message'))->toBe(__('seo.search_console.test.no_access'));
});

test('the connection test is translated for a Bangla admin', function (): void {
    gscStaff(Role::SuperAdmin);
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => false]);

    $this->withHeader('Accept-Language', 'bn')->postJson('/api/v1/admin/seo/search-console/test')
        ->assertOk()
        ->assertJson(['success' => false, 'reason' => 'no_credentials', 'message' => trans('seo.search_console.test.no_credentials', [], 'bn')]);
});

test('submitting a sitemap while not connected is a 409, not a simulated success', function (): void {
    gscStaff(Role::SuperAdmin);
    app(SearchConsoleSettings::class)->save(['enabled' => true, 'demo_mode' => false]);

    $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap')
        ->assertStatus(409)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/search-console-not-connected');
});

test('a failed sitemap submission keeps its shape with a reason and no Google text', function (): void {
    gscStaff(Role::SuperAdmin);
    gscConnect();
    Http::fake([
        'oauth2.googleapis.com/*' => Http::response(['access_token' => 'ya29.test', 'expires_in' => 3600]),
        'searchconsole.googleapis.com/*' => Http::response(GSC_UPSTREAM_SECRET, 500),
    ]);

    $response = $this->postJson('/api/v1/admin/seo/search-console/submit-sitemap')
        ->assertOk()
        ->assertJson(['status' => 'error', 'reason' => 'provider_error']);

    expect($response->getContent())->not->toContain(GSC_UPSTREAM_SECRET);
});
