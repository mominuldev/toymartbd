<?php

declare(strict_types=1);

use App\Http\Middleware\SecurityHeaders;

/*
 * Response security headers (P9 security review, docs/audits/SECURITY-REVIEW.md §Headers).
 */

it('sends the baseline headers on the JSON API with a CSP that loads nothing', function (): void {
    $this->getJson('/api/v1/storefront/ping')
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'")
        ->assertHeaderMissing('Strict-Transport-Security');
});

it('sends the locked-down CSP on API problems too (a 401 is still a page a browser can open)', function (): void {
    $this->getJson('/api/v1/admin/orders')
        ->assertUnauthorized()
        ->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Content-Security-Policy', "default-src 'none'; frame-ancestors 'none'; base-uri 'none'; form-action 'none'");
});

it('sends HSTS only over HTTPS', function (): void {
    $this->get('https://localhost/api/v1/storefront/ping')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
});

it('serves the admin shell with a nonce CSP, and nonces its one inline script', function (): void {
    config(['services.storefront.url' => 'https://shop.toymartbd.test/en']);
    // CI's PHP job has no admin bundle (public/build); the CSP does not depend on it.
    $this->withoutVite();

    $response = $this->get('/admin/orders')->assertOk();

    $csp = (string) $response->headers->get('Content-Security-Policy');
    preg_match("/'nonce-([^']+)'/", $csp, $m);
    $nonce = $m[1] ?? '';

    expect($nonce)->not->toBe('')
        ->and($csp)->toContain("script-src 'self' 'nonce-{$nonce}'")
        ->and($csp)->not->toContain("'unsafe-eval'")
        ->and($csp)->toContain("frame-ancestors 'none'")
        ->and($csp)->toContain("object-src 'none'")
        ->and($csp)->toContain('frame-src \'self\' blob: https://shop.toymartbd.test;')
        ->and($response->getContent())->toContain('<script nonce="'.$nonce.'">');

    // The nonce is per request.
    expect((string) $this->get('/admin')->headers->get('Content-Security-Policy'))->not->toContain($nonce);
});

it('never lets the script directive fall back to unsafe-inline', function (): void {
    expect(SecurityHeaders::adminPolicy('abc'))
        ->toMatch("/script-src 'self' 'nonce-abc'(;| )/")
        ->not->toMatch("/script-src[^;]*'unsafe-inline'/");
});

it('allows the microphone on the admin shell only, for its own origin', function (): void {
    $this->withoutVite();

    foreach (['/admin', '/admin/inbox'] as $path) {
        expect($this->get($path)->assertOk()->headers->get('Permissions-Policy'))->toBe('camera=(), microphone=(self), geolocation=(), payment=(), usb=()');
    }
    // The admin's API is not the admin shell, and a look-alike path is not either.
    foreach (['/api/v1/storefront/ping', '/api/v1/admin/orders', '/api/v1/health', '/administrator', '/'] as $path) {
        expect($this->get($path)->headers->get('Permissions-Policy'))->toContain('microphone=()');
    }
});

it('plays sound and video from this origin, a recording and the media host only', function (): void {
    config(['media.cdn_url' => 'https://media.smartjunior.com.bd/files']);
    expect(SecurityHeaders::adminPolicy('abc'))->toContain("media-src 'self' blob: https://media.smartjunior.com.bd;");

    config(['media.cdn_url' => null, 'media.disk' => 'public', 'filesystems.disks.public.url' => 'https://portal.smartjunior.com.bd/storage']);
    expect(SecurityHeaders::adminPolicy('abc'))->toContain("media-src 'self' blob: https://portal.smartjunior.com.bd;");

    config(['filesystems.disks.public.url' => null]);
    expect(SecurityHeaders::adminPolicy('abc'))->toContain("media-src 'self' blob:;");
});

it('keeps a header a response already set', function (): void {
    Illuminate\Support\Facades\Route::get('/_test/own-frame-policy', fn () => response('ok')->header('X-Frame-Options', 'SAMEORIGIN'));

    $this->get('/_test/own-frame-policy')->assertHeader('X-Frame-Options', 'SAMEORIGIN')->assertHeader('X-Content-Type-Options', 'nosniff');
});

it('allows no cross-origin reads unless CORS_ALLOWED_ORIGINS lists the origin', function (): void {
    $this->withHeaders(['Origin' => 'https://evil.example'])->getJson('/api/v1/storefront/ping')
        ->assertHeaderMissing('Access-Control-Allow-Origin');

    $this->call('OPTIONS', '/api/v1/storefront/ping', server: [
        'HTTP_ORIGIN' => 'https://evil.example',
        'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'GET',
    ])->assertHeaderMissing('Access-Control-Allow-Origin');

    expect(config('cors.supports_credentials'))->toBeFalse();
});

it('marks the session cookie secure by default in production', function (): void {
    $previous = [$_ENV['APP_ENV'] ?? null, $_SERVER['APP_ENV'] ?? null, getenv('APP_ENV')];
    $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
    putenv('APP_ENV=production');

    try {
        $production = (require config_path('session.php'))['secure'];
    } finally {
        [$_ENV['APP_ENV'], $_SERVER['APP_ENV']] = [$previous[0], $previous[1]];
        putenv('APP_ENV='.($previous[2] === false ? '' : $previous[2]));
    }

    expect($production)->toBeTrue()
        ->and((require config_path('session.php'))['secure'])->toBeFalse();
});

it('does not expose the private disk over /storage (no signed serve or upload route)', function (): void {
    expect(Illuminate\Support\Facades\Route::has('storage.local'))->toBeFalse()
        ->and(Illuminate\Support\Facades\Route::has('storage.local.upload'))->toBeFalse();
});

it('lets the admin open the Reverb socket only while broadcasting is Reverb', function (): void {
    config(['broadcasting.connections.reverb.options' => ['host' => 'ws.smartjunior.com.bd', 'port' => 443, 'scheme' => 'https']]);
    expect(SecurityHeaders::adminPolicy('abc'))->not->toContain('ws.smartjunior.com.bd'); // broadcasting is `null` here

    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.options' => ['host' => 'ws.smartjunior.com.bd', 'port' => 443, 'scheme' => 'https'],
    ]);
    expect(SecurityHeaders::adminPolicy('abc'))->toMatch('/connect-src [^;]*wss:\/\/ws\.smartjunior\.com\.bd[ ;]/');

    config(['broadcasting.connections.reverb.options' => ['host' => 'localhost', 'port' => 8080, 'scheme' => 'http']]);
    expect(SecurityHeaders::adminPolicy('abc'))->toContain('ws://localhost:8080');

    // A host that is not a plain hostname never reaches the policy.
    config(['broadcasting.connections.reverb.options' => ['host' => 'evil.test; script-src *', 'port' => 443, 'scheme' => 'https']]);
    expect(SecurityHeaders::adminPolicy('abc'))->not->toContain('evil.test');
});
