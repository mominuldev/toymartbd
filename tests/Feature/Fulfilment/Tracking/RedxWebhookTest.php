<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Models\CourierWebhookReceipt;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Support\Facades\Http;
use Tests\Support\RedxFixtures as RX;

/*
 * RedX's webhook through the real route: the secret rides in the callback URL's query
 * (`?token=`), as RedX documents. Wrong or missing → 401 and nothing written (rule 19); the
 * token is never stored.
 */

beforeEach(function (): void {
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    Http::preventStrayRequests();
    RX::configure();
});

function redxHook(?string $token, ?string $body = null): Illuminate\Testing\TestResponse
{
    $url = '/api/v1/webhooks/couriers/redx'.($token === null ? '' : '?token='.rawurlencode($token));

    return test()->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body ?? RX::raw('documented.webhook.delivered'));
}

it('refuses a wrong, missing or header-borne secret with 401 and writes nothing', function (?string $token, array $server): void {
    $url = '/api/v1/webhooks/couriers/redx'.($token === null ? '' : '?token='.$token);
    test()->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', ...$server], RX::raw('documented.webhook.delivered'))
        ->assertUnauthorized();

    expect(CourierWebhookReceipt::query()->count())->toBe(0);
})->with([
    'wrong' => ['nope', []],
    'missing' => [null, []],
    'in a header' => [null, ['HTTP_AUTHORIZATION' => 'Bearer '.RX::WEBHOOK_SECRET]],
]);

it('records a verified event once and never stores the token', function (): void {
    redxHook(RX::WEBHOOK_SECRET)->assertOk()->assertJson(['replayed' => false]);
    redxHook(RX::WEBHOOK_SECRET)->assertOk()->assertJson(['replayed' => true]);

    $receipt = CourierWebhookReceipt::query()->sole();
    expect(json_encode($receipt->toArray(), JSON_THROW_ON_ERROR))->not->toContain(RX::WEBHOOK_SECRET)
        // No shipment carries that tracking id: recorded, nothing re-queried, no HTTP call.
        ->and($receipt->result)->toBe('unknown_shipment');
});
