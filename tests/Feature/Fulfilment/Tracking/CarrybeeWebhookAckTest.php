<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Drivers\Carrybee\CarrybeeGateway;
use App\Domain\Fulfilment\Models\CourierWebhookReceipt;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Support\Facades\Http;
use Tests\Support\CarrybeeFixtures as CB;

/*
 * Carrybee's webhook contract through the real route and driver: answer 202 and echo
 * X-CB-Webhook-Integration-Header with the exact secret — but only to a request that
 * presented that secret. A forged request gets a 401 that carries nothing (rule 19).
 */

beforeEach(function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    Http::preventStrayRequests();
    CB::configure();
});

function carrybeeHook(string $body, ?string $secret): Illuminate\Testing\TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'];
    if ($secret !== null) {
        $server['HTTP_X_CB_WEBHOOK_INTEGRATION_HEADER'] = $secret;
    }

    return test()->call('POST', '/api/v1/webhooks/couriers/carrybee', [], [], [], $server, $body);
}

it('answers the integration check 202, echoing the secret, writing nothing', function (): void {
    carrybeeHook('{"event":"webhook_integration"}', CB::WEBHOOK_SECRET)
        ->assertStatus(202)
        ->assertHeader(CarrybeeGateway::WEBHOOK_HEADER, CB::WEBHOOK_SECRET)
        ->assertJson(['ignored' => true]);

    expect(CourierWebhookReceipt::query()->count())->toBe(0);
});

it('refuses a wrong or missing secret with 401 and never echoes the real one', function (?string $secret): void {
    carrybeeHook(CB::raw('documented.webhook.order-delivered'), $secret)
        ->assertUnauthorized()
        ->assertHeaderMissing(CarrybeeGateway::WEBHOOK_HEADER);

    expect(CourierWebhookReceipt::query()->count())->toBe(0);
})->with(['wrong' => ['not-the-secret'], 'missing' => [null]]);

it('records an order event once and keeps no rider phone or name', function (): void {
    $body = CB::raw('documented.webhook.assigned-for-delivery');

    carrybeeHook($body, CB::WEBHOOK_SECRET)->assertStatus(202)
        ->assertHeader(CarrybeeGateway::WEBHOOK_HEADER, CB::WEBHOOK_SECRET)
        ->assertJson(['replayed' => false]);
    carrybeeHook($body, CB::WEBHOOK_SECRET)->assertStatus(202)->assertJson(['replayed' => true]);

    $receipt = CourierWebhookReceipt::query()->sole();
    $stored = json_encode($receipt->payload, JSON_THROW_ON_ERROR);
    expect($stored)->not->toContain('01700000000')->not->toContain('Rahim Uddin')
        // No shipment carries that consignment: recorded, nothing re-queried, no HTTP call.
        ->and($receipt->result)->toBe('unknown_shipment');
});

it('acknowledges a failed bulk entry without recording a shipment event', function (): void {
    carrybeeHook(CB::raw('documented.webhook.order-create-failed'), CB::WEBHOOK_SECRET)
        ->assertStatus(202)
        ->assertJson(['ignored' => true]);

    expect(CourierWebhookReceipt::query()->count())->toBe(0);
});
