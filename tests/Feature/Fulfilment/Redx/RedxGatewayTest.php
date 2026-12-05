<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Drivers\Redx\RedxException;
use App\Domain\Fulfilment\Drivers\Redx\RedxGateway;
use App\Domain\Fulfilment\DTOs\CourierLocationRef;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Services\CourierRegistry;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\RedxFixtures as RX;

/*
 * RedX driver against fixtures hand-authored from RedX's developer page
 * (docs/_research/redx-api.md). No test reaches the network.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    RX::configure();
});

function redx(): RedxGateway
{
    return app(CourierRegistry::class)->for('redx');
}

it('is registered, seeded inactive and unverified, needs mapping and books one by one', function (): void {
    $row = CourierProvider::query()->where('code', 'redx')->firstOrFail();

    expect(redx())->toBeInstanceOf(RedxGateway::class)
        ->and(redx()->requiresLocationMapping())->toBeTrue()
        ->and(redx()->supportsBulk())->toBeFalse()
        ->and(redx()->bookMany([RX::request()])->submitted)->toBeFalse()
        ->and($row->verified)->toBeFalse()
        ->and($row->is_active)->toBeFalse()
        ->and($row->supports_bulk)->toBeFalse();
});

describe('status map', function (): void {
    it('normalises every documented status', function (string $raw): void {
        expect(RedxGateway::normalise($raw))->toBeInstanceOf(ShipmentStatus::class);
    })->with(RedxGateway::documentedStatuses());

    it('maps the lifecycle', function (): void {
        expect(RedxGateway::normalise('pickup-pending'))->toBe(ShipmentStatus::Booked)
            ->and(RedxGateway::normalise('ready-for-delivery'))->toBe(ShipmentStatus::PickedUp)
            ->and(RedxGateway::normalise('delivery-in-progress'))->toBe(ShipmentStatus::OutForDelivery)
            ->and(RedxGateway::normalise('delivered'))->toBe(ShipmentStatus::Delivered)
            ->and(RedxGateway::normalise('agent-hold'))->toBe(ShipmentStatus::OnHold)
            ->and(RedxGateway::normalise('agent-returning'))->toBe(ShipmentStatus::Returned)
            ->and(RedxGateway::normalise('returned'))->toBe(ShipmentStatus::Returned);
    });

    it('reads a delivered partial-delivery parcel as partially delivered', function (): void {
        expect(RedxGateway::normalise('delivered', 'partial-delivery'))->toBe(ShipmentStatus::PartiallyDelivered)
            ->and(RedxGateway::normalise('delivered', 'regular'))->toBe(ShipmentStatus::Delivered);
    });

    it('throws on a status it does not know rather than guessing', function (): void {
        RedxGateway::normalise('teleported');
    })->throws(RedxException::class, 'teleported');

    it('has no map key that no documented status reaches', function (): void {
        $reached = array_unique(array_map(RedxGateway::key(...), RedxGateway::documentedStatuses()));
        expect(array_diff(array_keys(RedxGateway::statusMap()), $reached))->toBe([]);
    });
});

describe('book', function (): void {
    it('posts the documented parcel body with the bearer token to the sandbox', function (): void {
        Http::fake([RX::HOST.'/parcel' => RX::response('documented.parcel-create')]);

        $result = redx()->book(RX::request());

        expect($result->accepted)->toBeTrue()
            ->and($result->consignmentId)->toBe('20A312THJDJ8')
            ->and($result->trackingCode)->toBe('20A312THJDJ8');

        Http::assertSent(function (Request $r): bool {
            $body = $r->data();

            return $r->method() === 'POST'
                && $r->url() === RX::HOST.'/parcel'
                && $r->header('API-ACCESS-TOKEN') === ['Bearer '.RX::TOKEN]
                && $body['customer_phone'] === '01712046318'
                && $body['delivery_area_id'] === 12
                && $body['cash_collection_amount'] === '500'
                && $body['parcel_weight'] === '1500'
                && $body['value'] === '500'
                && $body['pickup_store_id'] === 1
                && $body['merchant_invoice_id'] === 'TMB-26-00042'
                && $body['instruction'] === 'Call before delivery'
                && str_contains($body['customer_address'], 'Landmark: মিরপুর 10 গোলচত্বরের কাছে');
        });
    });

    it('accepts a token pasted with its Bearer prefix without doubling it', function (): void {
        RX::configure(token: 'Bearer '.RX::TOKEN);
        Http::fake([RX::HOST.'/parcel' => RX::response('documented.parcel-create')]);

        redx()->book(RX::request());

        Http::assertSent(fn (Request $r): bool => $r->header('API-ACCESS-TOKEN') === ['Bearer '.RX::TOKEN]);
    });

    it('refuses without a call when the address has no mapped area', function (?CourierLocationRef $location): void {
        Http::fake();

        $result = redx()->book(RX::request($location));

        expect($result->accepted)->toBeFalse()->and($result->error)->toContain('never guess');
        Http::assertNothingSent();
    })->with(['no location' => [null], 'non-numeric area' => [new CourierLocationRef('div-dhaka', 'Mirpur', null)]]);

    it('refuses poisha in the cash amount and a missing pickup store', function (): void {
        Http::fake();
        expect(redx()->book(RX::request(cod: '500.50'))->error)->toContain('whole taka');

        RX::configure(storeId: null);
        expect(app(CourierRegistry::class)->for('redx')->book(RX::request())->error)->toContain('pickup store');
        Http::assertNothingSent();
    });

    it('returns a refusal for a 422 and treats an unreadable success as an uncertain booking', function (): void {
        Http::fakeSequence(RX::HOST.'/parcel')
            ->push(['message' => 'Validation failed', 'validation_errors' => ['customer_phone' => ['Invalid phone']]], 422)
            ->push(['ok' => true], 200);

        $refused = redx()->book(RX::request());
        expect($refused->accepted)->toBeFalse()->and($refused->error)->toContain('Invalid phone');

        try {
            redx()->book(RX::request());
            $this->fail('expected an exception');
        } catch (RedxException $e) {
            expect($e->bookingMayHaveSucceeded())->toBeTrue();
        }
    });

    it('throws transport on a 5xx or a dropped connection, and auth on a 401', function (): void {
        Http::fakeSequence(RX::HOST.'/parcel')
            ->push('', 503)
            ->pushFailedConnection()
            ->push(['message' => 'Unauthorized'], 401);

        foreach ([RedxException::TRANSPORT, RedxException::TRANSPORT, RedxException::AUTH] as $reason) {
            try {
                redx()->book(RX::request());
                $this->fail('expected an exception');
            } catch (RedxException $e) {
                expect($e->reason)->toBe($reason)->and($e->bookingMayHaveSucceeded())->toBeFalse()
                    ->and($e->getMessage())->not->toContain(RX::TOKEN);
            }
        }
    });
});

it('reads status and charge from parcel info, and 404 as not found', function (): void {
    Http::fake([
        RX::HOST.'/parcel/info/20A312THJDJ8' => RX::response('documented.parcel-info'),
        RX::HOST.'/parcel/info/NOPE' => Http::response(['message' => 'Not found'], 404),
    ]);

    $status = redx()->status('20A312THJDJ8');
    expect($status->status)->toBe(ShipmentStatus::OutForDelivery)
        ->and($status->rawStatus)->toBe('delivery-in-progress')
        ->and($status->charge?->toDecimal())->toBe('60.00');

    expect(fn () => redx()->status('NOPE'))->toThrow(RedxException::class);
});

it('quotes through RedX’s own calculator using the pickup store’s area, cached', function (): void {
    Http::fake([
        RX::HOST.'/pickup/store/info/1' => RX::response('documented.pickup-store-info'),
        RX::HOST.'/charge/charge_calculator*' => RX::response('documented.charge'),
    ]);

    $quote = redx()->quote(RX::request());
    redx()->quote(RX::request());

    expect($quote->charge->toDecimal())->toBe('60.00')->and($quote->codFee->toDecimal())->toBe('5.00');
    Http::assertSent(fn (Request $r): bool => str_contains($r->url(), 'charge_calculator')
        && str_contains($r->url(), 'delivery_area_id=12&pickup_area_id=1&cash_collection_amount=500.00&weight=1500'));
    expect(Http::recorded(fn (Request $r): bool => str_contains($r->url(), '/pickup/store/info/'))->count())->toBe(1);
});

describe('connection check', function (): void {
    it('passes when the saved pickup store is one of the merchant’s stores', function (): void {
        Http::fake([RX::HOST.'/pickup/stores' => RX::response('documented.pickup-stores')]);

        $check = redx()->checkConnection();
        expect($check->ok)->toBeTrue()->and($check->storeName)->toBe('Toy Mart Malibag')->and($check->sandbox)->toBeTrue();
    });

    it('names the problem: unknown store, missing store, rejected token, no credentials', function (): void {
        Http::fakeSequence(RX::HOST.'/pickup/stores')
            ->push(RX::raw('documented.pickup-stores'))
            ->push(RX::raw('documented.pickup-stores'))
            ->push(['message' => 'Unauthorized'], 401);

        RX::configure(storeId: '99');
        expect(app(CourierRegistry::class)->for('redx')->checkConnection()->reason)->toBe('store_not_found');
        RX::configure(storeId: null);
        expect(app(CourierRegistry::class)->for('redx')->checkConnection()->reason)->toBe('store_missing');
        RX::configure();
        expect(app(CourierRegistry::class)->for('redx')->checkConnection()->reason)->toBe('credentials_rejected');

        CourierProvider::query()->where('code', 'redx')->update(['credentials' => null]);
        expect(app(CourierRegistry::class)->for('redx')->checkConnection()->reason)->toBe('no_credentials');
    });
});

it('mirrors each area as a zone-level node under its division', function (): void {
    Http::fake([RX::HOST.'/areas' => RX::response('documented.areas')]);

    $nodes = redx()->fetchLocations();

    expect($nodes)->toHaveCount(4)
        ->and($nodes[2]->cityId)->toBe('div-dhaka')
        ->and($nodes[2]->zoneId)->toBe('12')
        ->and($nodes[2]->zoneName)->toBe('Mirpur DOHS')
        ->and($nodes[3]->cityName)->toBe('Chattogram');
});

describe('server choice', function (): void {
    it('stays on the sandbox when the owner picks live but REDX_SANDBOX is still on', function (): void {
        CourierProvider::query()->where('code', 'redx')->firstOrFail()->forceFill(['settings' => ['environment' => 'production']])->save();
        config(['couriers.redx.sandbox' => true]);
        Http::fake([RX::HOST.'/parcel' => RX::response('documented.parcel-create')]);

        redx()->book(RX::request());

        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), RX::HOST));
    });

    it('goes live only when both the row and the server say so', function (): void {
        CourierProvider::query()->where('code', 'redx')->firstOrFail()->forceFill(['settings' => ['environment' => 'production']])->save();
        config(['couriers.redx.sandbox' => false]);
        Http::fake([RX::LIVE_HOST.'/parcel' => RX::response('documented.parcel-create')]);

        redx()->book(RX::request());

        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), RX::LIVE_HOST));
    });
});

describe('webhook', function (): void {
    it('verifies only the ?token= query, in constant time, never a header', function (): void {
        $body = RX::raw('documented.webhook.delivered');

        expect(redx()->verifyWebhookQuery(['token' => RX::WEBHOOK_SECRET], [], $body))->toBeTrue()
            ->and(redx()->verifyWebhookQuery(['token' => 'wrong'], [], $body))->toBeFalse()
            ->and(redx()->verifyWebhookQuery([], ['authorization' => ['Bearer '.RX::WEBHOOK_SECRET]], $body))->toBeFalse()
            ->and(redx()->verifyWebhookQuery(['token' => ['x']], [], $body))->toBeFalse()
            ->and(redx()->verifyWebhook(['token' => [RX::WEBHOOK_SECRET]], $body))->toBeFalse();
    });

    it('refuses everything when no webhook secret is saved', function (): void {
        CourierProvider::query()->where('code', 'redx')->update(['webhook_secret' => null]);

        expect(app(CourierRegistry::class)->for('redx')->verifyWebhookQuery(['token' => ''], [], '{}'))->toBeFalse();
    });

    it('parses the documented body into a stable event, and ignores junk', function (): void {
        $event = redx()->parseWebhook(RX::raw('documented.webhook.delivered'));

        expect($event?->consignmentId)->toBe('20A312THJDJ8')
            ->and($event?->rawStatus)->toBe('delivered')
            ->and($event?->eventId)->toStartWith('redx:')
            ->and(redx()->parseWebhook(RX::raw('documented.webhook.delivered'))?->eventId)->toBe($event?->eventId)
            ->and(redx()->parseWebhook('not json'))->toBeNull()
            ->and(redx()->parseWebhook('{"status":"delivered"}'))->toBeNull();
    });
});
