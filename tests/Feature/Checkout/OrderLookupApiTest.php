<?php

declare(strict_types=1);

use App\Domain\Monitoring\Alerts\OrderTrackingAbuseCheck;
use App\Domain\Monitoring\Services\MonitoringSettings;
use App\Domain\Notification\Services\OrderMessageData;
use App\Domain\Ordering\Enums\OrderStatus;
use App\Domain\Ordering\Models\Order;
use App\Domain\Ordering\Services\TrackingLookupGuard;
use App\Support\DhakaDate;
use Carbon\CarbonImmutable;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Tests\Feature\Cart\CartTestKit;
use Tests\Feature\Checkout\Support\CheckoutKit;
use Tests\Support\ShopperIp;

/*
 * GET /storefront/orders/{number} (confirmation) and POST /storefront/orders/track
 * (rule 22: number plus phone digits) — docs/api/checkout.md.
 */

beforeEach(function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    $this->token = CartTestKit::storefrontToken();
    config(['risk.first_order_hold_threshold' => '100000.00']);

    $variant = CartTestKit::variant('1000.00', 5);
    $this->cart = CheckoutKit::cart([$variant->id => 1]);
    $this->number = $this->withToken($this->token)
        ->postJson('/api/v1/storefront/checkout', CheckoutKit::payload($this->cart), [
            CartTestKit::HEADER => $this->cart, 'Idempotency-Key' => (string) Str::uuid(),
        ])->assertCreated()->json('number');
    $this->code = (string) Order::query()->where('number', $this->number)->value('tracking_code');
});

function lookup(string $number, ?string $cartToken): Illuminate\Testing\TestResponse
{
    return test()->withToken(test()->token)->getJson('/api/v1/storefront/orders/'.$number, $cartToken === null ? [] : [CartTestKit::HEADER => $cartToken]);
}

/** @param  array<string, mixed>  $body */
function track(array $body): Illuminate\Testing\TestResponse
{
    return test()->withToken(test()->token)->postJson('/api/v1/storefront/orders/track', $body);
}

it('shows the confirmation with the full address to the cart that placed it', function (): void {
    lookup($this->number, $this->cart)
        ->assertOk()
        ->assertJsonPath('number', $this->number)
        ->assertJsonPath('stage', 'placed')
        ->assertJsonPath('shipping.address_line', 'বাড়ি ১২, রোড ৫, ব্লক সি')
        ->assertJsonPath('shipping.name', 'রাহেলা খাতুন');
});

it('returns the same 404 for a wrong token, no token, an unknown number or an old order', function (): void {
    $notFound = fn ($r) => $r->assertNotFound()->assertJsonPath('type', 'https://smartjunior.com.bd/problems/not-found');

    $notFound(lookup($this->number, (string) Str::uuid()));
    $notFound(lookup($this->number, null));
    $notFound(lookup('TMB-26-99999', $this->cart));

    $other = CheckoutKit::cart([CartTestKit::variant()->id => 1]);
    $notFound(lookup($this->number, $other));

    Order::query()->where('number', $this->number)->update(['placed_at' => now()->subDays(31)]);
    $notFound(lookup($this->number, $this->cart));
});

it('tracks by number and the last 4 phone digits without the street address', function (): void {
    $response = track(['number' => $this->number, 'phone' => '5678', 'code' => $this->code])->assertOk();

    expect($response->json('number'))->toBe($this->number)
        ->and($response->json('shipping.address_line'))->toBeNull()
        ->and($response->json('shipping.landmark'))->toBeNull()
        ->and($response->json('shipping.postcode'))->toBeNull()
        ->and($response->json('shipping.name'))->toBe('রাহেলা')
        ->and($response->json('contact.email'))->toBeNull()
        ->and($response->json('shipping.district.id'))->toBe(CheckoutKit::DISTRICT)
        ->and($response->json('items'))->toHaveCount(1);
});

it('tracks with the full number, Bengali digits and a forgiving order number', function (string $form, string $phone): void {
    $number = match ($form) {
        'as issued' => $this->number,
        'no prefix, lower case' => strtolower(substr($this->number, 4)),
        'spaces' => str_replace('-', ' ', $this->number),
        'bengali digits' => strtr($this->number, ['0' => '০', '1' => '১', '2' => '২', '6' => '৬']),
    };

    $body = ['number' => $number, 'phone' => $phone];
    if ($phone !== '01712-345678') {
        $body['code'] = $this->code; // the last 4 digits need the tracking code (audit S-2)
    }
    track($body)->assertOk()->assertJsonPath('number', $this->number);
})->with([
    'full phone' => ['as issued', '01712-345678'],
    'bengali phone digits' => ['as issued', '৫৬৭৮'],
    'no prefix, lower case' => ['no prefix, lower case', '5678'],
    'spaces' => ['spaces', '5678'],
    'bengali order number' => ['bengali digits', '5678'],
]);

it('returns the same 404 for a wrong phone as for an unknown number (rule 22)', function (): void {
    $wrongPhone = track(['number' => $this->number, 'phone' => '1111', 'code' => $this->code])->assertNotFound();
    $unknown = track(['number' => 'TMB-26-99999', 'phone' => '5678', 'code' => $this->code])->assertNotFound();

    expect(Arr::except($wrongPhone->json(), 'request_id'))->toBe(Arr::except($unknown->json(), 'request_id'))
        ->and($wrongPhone->json('type'))->toBe('https://smartjunior.com.bd/problems/not-found');
});

it('needs both fields', function (array $body, string $field): void {
    track($body)->assertStatus(422)->assertJsonFragment(['field' => $field]);
})->with([
    'no phone' => [['number' => 'TMB-26-00001'], 'phone'],
    'no number' => [['phone' => '5678'], 'number'],
    'three digits' => [['number' => 'TMB-26-00001', 'phone' => '567'], 'phone'],
]);

it('shows the customer stage, not the internal status', function (OrderStatus $status, string $stage): void {
    Order::query()->where('number', $this->number)->update(['status' => $status->value]);

    track(['number' => $this->number, 'phone' => '5678', 'code' => $this->code])->assertOk()->assertJsonPath('stage', $stage);
})->with([
    'on hold reads placed' => [OrderStatus::OnHold, 'placed'],
    'ready to ship reads processing' => [OrderStatus::ReadyToShip, 'processing'],
    'completed reads delivered' => [OrderStatus::Completed, 'delivered'],
    'partially returned reads returned' => [OrderStatus::PartiallyReturned, 'returned'],
]);

it('rate-limits tracking attempts per shopper and order number', function (): void {
    RateLimiter::clear('order-track');
    for ($i = 0; $i < 5; $i++) {
        track(['number' => $this->number, 'phone' => sprintf('%04d', $i), 'code' => $this->code])->assertNotFound();
    }

    track(['number' => $this->number, 'phone' => '5678', 'code' => $this->code])
        ->assertStatus(429)
        ->assertHeader('Retry-After');
});

// ── Audit S-2 (owner decision 2026-12-21): last 4 digits + tracking code ──────────────────────

it('gives every order a six-character code without 0, O, 1 or I', function (): void {
    expect($this->code)->toMatch('/^[2-9A-HJ-NP-Z]{6}$/');
});

it('needs the tracking code with the last 4 phone digits', function (): void {
    track(['number' => $this->number, 'phone' => '5678'])
        ->assertStatus(422)
        ->assertJsonFragment(['field' => 'code']);
});

it('refuses a wrong tracking code with the same 404 as an unknown order', function (): void {
    $other = $this->code === 'ZZZZZZ' ? 'YYYYYY' : 'ZZZZZZ';
    $wrongCode = track(['number' => $this->number, 'phone' => '5678', 'code' => $other])->assertNotFound();
    $unknown = track(['number' => 'TMB-26-99999', 'phone' => '5678', 'code' => $this->code])->assertNotFound();

    expect(Arr::except($wrongCode->json(), 'request_id'))->toBe(Arr::except($unknown->json(), 'request_id'));
});

it('accepts the code in lower case and with spaces, and refuses a malformed one', function (): void {
    track(['number' => $this->number, 'phone' => '5678', 'code' => strtolower(substr($this->code, 0, 3).' '.substr($this->code, 3))])->assertOk();
    track(['number' => $this->number, 'phone' => '5678', 'code' => 'O0I1L'])->assertStatus(422)->assertJsonFragment(['field' => 'code']);
});

it('still tracks with the full phone number alone', function (): void {
    track(['number' => $this->number, 'phone' => '01712345678'])->assertOk()->assertJsonPath('number', $this->number);
});

it('keeps the per-request limit per shopper IP, so another shopper is not locked out', function (): void {
    RateLimiter::clear('order-track');
    $server = ShopperIp::serverToken();
    $as = fn (string $ip, array $body) => test()->withToken($server)->withHeaders(ShopperIp::headers($ip))
        ->postJson('/api/v1/storefront/orders/track', $body);

    for ($i = 0; $i < 5; $i++) {
        $as('203.0.113.7', ['number' => $this->number, 'phone' => sprintf('%04d', $i), 'code' => $this->code])->assertNotFound();
    }
    $as('203.0.113.7', ['number' => $this->number, 'phone' => '5678', 'code' => $this->code])->assertStatus(429);

    // The real customer, on another IP, still gets in (previously a number-wide 20/10 min bucket).
    $as('198.51.100.20', ['number' => $this->number, 'phone' => '5678', 'code' => $this->code])->assertOk();
});

it('caps failed look-ups of one order per day across IPs and raises the alert', function (): void {
    $server = ShopperIp::serverToken();
    $cap = TrackingLookupGuard::FAILURES_PER_DAY;
    for ($i = 0; $i < $cap; $i++) {
        $ip = '203.0.113.'.($i % 250 + 1);
        test()->withToken($server)->withHeaders(ShopperIp::headers($ip))->postJson('/api/v1/storefront/orders/track', ['number' => $this->number, 'phone' => sprintf('%04d', $i), 'code' => $this->code])->assertNotFound();
    }

    track(['number' => $this->number, 'phone' => '5678', 'code' => $this->code])
        ->assertStatus(429)
        ->assertJsonPath('type', 'https://smartjunior.com.bd/problems/too-many-requests')
        ->assertHeader('Retry-After');

    expect(TrackingLookupGuard::cappedOn(DhakaDate::today()))->toBe(1)
        ->and(app(OrderTrackingAbuseCheck::class)->evaluate(app(MonitoringSettings::class), CarbonImmutable::now())->firing)->toBeTrue();
});

it('puts the tracking code in the link the order messages carry', function (): void {
    $order = Order::query()->where('number', $this->number)->firstOrFail();

    expect(app(OrderMessageData::class)->variables($order, 'en'))
        ->toMatchArray(['tracking_code' => $this->code])
        ->and(app(OrderMessageData::class)->variables($order, 'en')['track_url'])->toContain('code='.$this->code);
});
