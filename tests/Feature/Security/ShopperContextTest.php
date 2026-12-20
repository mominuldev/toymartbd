<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureIdempotency;
use App\Http\Support\ShopperContext;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Tests\Support\ShopperIp;

/*
 * The signed shopper IP (audit S-4, owner decision 2026-12-21) and the storefront idempotency
 * principal (audit S-8). The header contract is in docs/api/shopper-ip.md.
 */

beforeEach(function (): void {
    Route::middleware(['api', 'auth:sanctum'])->get('/api/v1/storefront/_shopper-probe', fn (Request $request) => [
        'ip' => ShopperContext::ip($request),
        'verified' => ShopperContext::verifiedIp($request),
    ]);
});

function probeShopper(string $token, array $headers): Illuminate\Testing\TestResponse
{
    auth()->forgetGuards();

    return test()->withToken($token)->withHeaders($headers)->getJson('/api/v1/storefront/_shopper-probe');
}

it('uses the signed shopper IP from the storefront server token', function (): void {
    probeShopper(ShopperIp::serverToken(), ShopperIp::headers('203.0.113.7'))
        ->assertOk()->assertJson(['ip' => '203.0.113.7', 'verified' => '203.0.113.7']);

    probeShopper(ShopperIp::serverToken(), ShopperIp::headers('2001:db8::1'))
        ->assertJson(['verified' => '2001:db8::1']);
});

it('falls back to the request IP for a bad signature, a stale timestamp or a malformed IP', function (array $headers): void {
    probeShopper(ShopperIp::serverToken(), $headers)->assertOk()->assertJson(['ip' => '127.0.0.1', 'verified' => null]);
})->with([
    'wrong secret' => fn () => ShopperIp::headers('203.0.113.7', secret: 'another-secret-that-is-long-enough-000'),
    'tampered ip' => fn () => [...ShopperIp::headers('203.0.113.7'), ShopperContext::IP_HEADER => '203.0.113.8'],
    'stale timestamp' => fn () => ShopperIp::headers('203.0.113.7', time() - 120),
    'future timestamp' => fn () => ShopperIp::headers('203.0.113.7', time() + 120),
    'not an ip' => fn () => ShopperIp::headers('not-an-ip'),
    'no signature' => fn () => [ShopperContext::IP_HEADER => '203.0.113.7', ShopperContext::TIMESTAMP_HEADER => (string) time()],
]);

it('ignores a valid signature on any token but the storefront server token', function (): void {
    $server = ShopperIp::serverToken(); // sets the secret
    $other = User::factory()->create(['is_active' => false])->createToken('storefront', ['storefront:read'])->plainTextToken;

    probeShopper($other, ShopperIp::headers('203.0.113.7'))->assertJson(['ip' => '127.0.0.1', 'verified' => null]);
    probeShopper($server, ShopperIp::headers('203.0.113.7'))->assertJson(['verified' => '203.0.113.7']);
});

it('ignores the headers when no secret is configured, or a short one', function (?string $secret): void {
    $server = ShopperIp::serverToken();
    config(['services.storefront.shopper_ip_secret' => $secret]);

    probeShopper($server, ShopperIp::headers('203.0.113.7', secret: (string) $secret))->assertJson(['verified' => null]);
})->with([null, 'short-secret']);

it('keys a storefront idempotency principal by the shopper cart token (audit S-8)', function (): void {
    $user = User::factory()->create();
    $a = Request::create('/api/v1/storefront/checkout', 'POST', server: ['HTTP_X_CART_TOKEN' => 'cart-a']);
    $b = Request::create('/api/v1/storefront/checkout', 'POST', server: ['HTTP_X_CART_TOKEN' => 'cart-b']);
    $a->setUserResolver(fn () => $user);
    $b->setUserResolver(fn () => $user);

    expect(EnsureIdempotency::storageKey($a, 'same-key'))->not->toBe(EnsureIdempotency::storageKey($b, 'same-key'))
        ->and(EnsureIdempotency::storageKey($a, 'same-key'))->toBe(EnsureIdempotency::storageKey($a, 'same-key'));
});
