<?php

declare(strict_types=1);

use App\Domain\Fulfilment\Drivers\Carrybee\CarrybeeException;
use App\Domain\Fulfilment\Drivers\Carrybee\CarrybeeGateway;
use App\Domain\Fulfilment\DTOs\CourierLocationRef;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Jobs\SyncCourierLocations;
use App\Domain\Fulfilment\Models\CourierLocation;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Services\CourierRegistry;
use Database\Seeders\DeliverySeeder;
use Database\Seeders\GeographySeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\CarrybeeFixtures as CB;

/*
 * Carrybee driver against fixtures hand-authored from the provider's own reference
 * (docs/_research/carrybee-api.md). No test reaches the network.
 */

beforeEach(function (): void {
    Http::preventStrayRequests();
    $this->seed([GeographySeeder::class, DeliverySeeder::class]);
    CB::configure();
    config(['couriers.carrybee.sync_delay_ms' => 0]);
});

function carrybee(): CarrybeeGateway
{
    return app(CourierRegistry::class)->for('carrybee');
}

/** @return list<Request> */
function carrybeeRequests(string $pathSuffix): array
{
    return Http::recorded(static fn (Request $r): bool => str_ends_with(parse_url($r->url(), PHP_URL_PATH) ?: '', $pathSuffix))
        ->map(static fn (array $pair): Request => $pair[0])->values()->all();
}

it('is registered for the carrybee code, seeded inactive and unverified, and needs location mapping', function (): void {
    $row = CourierProvider::query()->where('code', 'carrybee')->firstOrFail();

    expect(carrybee())->toBeInstanceOf(CarrybeeGateway::class)
        ->and(carrybee()->requiresLocationMapping())->toBeTrue()
        ->and(carrybee()->supportsBulk())->toBeTrue()
        ->and($row->verified)->toBeFalse()
        ->and($row->is_active)->toBeFalse()
        ->and($row->requires_location_mapping)->toBeTrue();
});

describe('status map', function (): void {
    it('normalises every documented Carrybee webhook event', function (string $raw): void {
        expect(CarrybeeGateway::normalise($raw))->toBeInstanceOf(ShipmentStatus::class);
    })->with(CarrybeeGateway::documentedStatuses());

    it('maps the lifecycle to the shipment states', function (): void {
        expect(CarrybeeGateway::normalise('order.created'))->toBe(ShipmentStatus::Booked)
            ->and(CarrybeeGateway::normalise('order.picked'))->toBe(ShipmentStatus::PickedUp)
            ->and(CarrybeeGateway::normalise('order.at-central-warehouse'))->toBe(ShipmentStatus::InTransit)
            ->and(CarrybeeGateway::normalise('order.assigned-for-delivery'))->toBe(ShipmentStatus::OutForDelivery)
            ->and(CarrybeeGateway::normalise('order.delivery-on-hold'))->toBe(ShipmentStatus::OnHold)
            ->and(CarrybeeGateway::normalise('order.delivered'))->toBe(ShipmentStatus::Delivered)
            ->and(CarrybeeGateway::normalise('order.partial-delivery'))->toBe(ShipmentStatus::PartiallyDelivered)
            ->and(CarrybeeGateway::normalise('order.returned-to-merchant'))->toBe(ShipmentStatus::Returned)
            ->and(CarrybeeGateway::normalise('order.pickup-cancelled'))->toBe(ShipmentStatus::Cancelled);
    });

    it('reads the same status however it is spelled', function (): void {
        expect(CarrybeeGateway::normalise('Delivery On Hold'))->toBe(ShipmentStatus::OnHold)
            ->and(CarrybeeGateway::normalise('at_the_sorting_hub'))->toBe(ShipmentStatus::InTransit);
    });

    it('has no map key that no documented status reaches', function (): void {
        $reached = array_unique(array_map(CarrybeeGateway::key(...), CarrybeeGateway::documentedStatuses()));
        expect(array_diff(array_keys(CarrybeeGateway::statusMap()), $reached))->toBe([]);
    });

    it('refuses an unknown status loudly instead of guessing', function (): void {
        CarrybeeGateway::normalise('Teleported');
    })->throws(CarrybeeException::class, 'Teleported');
});

describe('book', function (): void {
    it('creates an order with the three auth headers and the mapped city, zone and area', function (): void {
        Http::fake([CB::HOST.'/orders' => CB::response('documented.order.create', 201)]);

        $result = carrybee()->book(CB::request());

        expect($result->accepted)->toBeTrue()
            ->and($result->consignmentId)->toBe('FX1212124433')
            ->and($result->charge?->toDecimal())->toBe('83.46');

        $request = carrybeeRequests('/api/v2/orders')[0];
        expect($request->header('Client-ID'))->toBe(['cb-client-id'])
            ->and($request->header('Client-Secret'))->toBe(['cb-client-secret'])
            ->and($request->header('Client-Context'))->toBe(['cb-client-context'])
            ->and($request->data())->toMatchArray([
                'store_id' => CB::STORE_ID,
                'merchant_order_id' => 'TMB-26-00042',
                'delivery_type' => 1,
                'product_type' => 1,
                'recipient_phone' => '01712046318',
                'recipient_name' => 'নুসরাত জাহান',
                'city_id' => 14,
                'zone_id' => 10,
                'area_id' => 100,
                'item_weight' => 1500,
                'item_quantity' => 2,
                'collectable_amount' => 500,
                'special_instruction' => 'Call before delivery',
            ])
            ->and($request->data()['recipient_address'])->toContain('Landmark: মিরপুর 10 গোলচত্বরের কাছে');
    });

    it('omits area_id for a zone-level mapping', function (): void {
        Http::fake([CB::HOST.'/orders' => CB::response('documented.order.create', 201)]);

        carrybee()->book(CB::request(new CourierLocationRef('14', '10', null)));

        expect(carrybeeRequests('/api/v2/orders')[0]->data())->not->toHaveKey('area_id');
    });

    it('moves the landmark into the note when the address would pass 200 characters', function (): void {
        Http::fake([CB::HOST.'/orders' => CB::response('documented.order.create', 201)]);
        $long = str_repeat('Road 12, Block C, ', 10);

        carrybee()->book(new App\Domain\Fulfilment\DTOs\ShipmentRequest(
            7, 'TMB-26-00042', 'Nusrat', '+8801712046318', $long, 'Near the mosque', 47, null,
            new CourierLocationRef('14', '10', null), App\Support\Money::of('500.00'), App\Support\Money::of('500.00'), 500, 1, 'Toy', 'Call first',
        ));

        $data = carrybeeRequests('/api/v2/orders')[0]->data();
        expect(mb_strlen($data['recipient_address']))->toBeLessThanOrEqual(200)
            ->and($data['recipient_address'])->not->toContain('Landmark')
            ->and($data['special_instruction'])->toStartWith('Landmark: Near the mosque.');
    });

    it('refuses without calling Carrybee', function (callable $make, string $reason): void {
        Http::fake();

        $result = carrybee()->book($make());

        expect($result->accepted)->toBeFalse()->and($result->error)->toContain($reason);
        Http::assertNothingSent();
    })->with([
        'unmapped address — never guess a zone (rule 32)' => [fn () => CB::request(null), 'no mapped Carrybee city and zone'],
        'cash with poisha' => [fn () => CB::request(cod: '500.50'), 'whole taka'],
        'over 25 kg' => [fn () => CB::request(grams: 25001), '25 kg'],
        'over ৳100,000 cash' => [fn () => CB::request(cod: '100001.00'), '100,000'],
    ]);

    it('refuses when no pickup store is saved', function (): void {
        Http::fake();
        CB::configure(storeId: null);

        expect(carrybee()->book(CB::request())->error)->toContain('pickup store');
        Http::assertNothingSent();
    });

    it('returns a 422 as a definite refusal naming the fields', function (): void {
        Http::fake([CB::HOST.'/orders' => CB::response('documented.order.validation', 422)]);

        $result = carrybee()->book(CB::request());

        expect($result->accepted)->toBeFalse()
            ->and($result->error)->toBe('Validation error: recipient_phone (phone); zone_id (required)');
    });

    it('throws a transport failure so the job retries', function (int $status): void {
        Http::fake([CB::HOST.'/orders' => Http::response('', $status)]);

        try {
            carrybee()->book(CB::request());
            $this->fail('expected a transport exception');
        } catch (CarrybeeException $e) {
            expect($e->reason)->toBe(CarrybeeException::TRANSPORT)->and($e->bookingMayHaveSucceeded())->toBeFalse();
        }
    })->with([500, 503, 429]);

    it('throws a connection error as transport', function (): void {
        Http::fake(fn () => throw new ConnectionException('timeout'));

        carrybee()->book(CB::request());
    })->throws(CarrybeeException::class, 'transport');

    it('throws rejected credentials as auth, never as a refusal of the parcel', function (): void {
        Http::fake([CB::HOST.'/orders' => Http::response(['error' => true, 'message' => 'Unauthorized'], 401)]);

        carrybee()->book(CB::request());
    })->throws(CarrybeeException::class, 'refused our credentials');

    it('treats a 201 without a consignment as an uncertain booking', function (): void {
        Http::fake([CB::HOST.'/orders' => Http::response(['error' => false, 'data' => null], 201)]);

        try {
            carrybee()->book(CB::request());
            $this->fail('expected a malformed exception');
        } catch (CarrybeeException $e) {
            expect($e->bookingMayHaveSucceeded())->toBeTrue();
        }
    });

    it('talks to the live host only when the row and env both say production', function (bool $rowLive, bool $envSandbox, string $host): void {
        Http::fake(['*' => CB::response('documented.order.create', 201)]);
        config(['couriers.carrybee.sandbox' => $envSandbox]);
        if ($rowLive) {
            CourierProvider::query()->where('code', 'carrybee')->firstOrFail()->forceFill(['settings' => ['environment' => 'production']])->save();
        }

        carrybee()->book(CB::request());

        Http::assertSent(fn (Request $r): bool => str_starts_with($r->url(), $host));
    })->with([
        'default' => [false, true, CB::HOST],
        'row live, env sandbox' => [true, true, CB::HOST],
        'row sandbox, env live' => [false, false, CB::HOST],
        'both live' => [true, false, CB::LIVE_HOST],
    ]);
});

describe('bulk', function (): void {
    it('submits every order in one array and reports them as submitted only (rule 24d)', function (): void {
        Http::fake([CB::HOST.'/orders-bulk' => CB::response('documented.order.bulk.accepted', 202)]);

        $result = carrybee()->bookMany([CB::request(), CB::request()]);

        expect($result->submitted)->toBeTrue()->and($result->refs)->toBe(['TMB-26-00042', 'TMB-26-00042']);
        $body = carrybeeRequests('/api/v2/orders-bulk')[0]->data();
        expect(array_is_list($body))->toBeTrue()->and($body)->toHaveCount(2);
    });

    it('submits nothing when any order would be refused', function (): void {
        Http::fake();

        $result = carrybee()->bookMany([CB::request(), CB::request(null)]);

        expect($result->submitted)->toBeFalse()->and($result->error)->toContain('Not submitted');
        Http::assertNothingSent();
    });
});

describe('status', function (): void {
    it('reads transfer_status, the collected cash and the fee from order details', function (): void {
        Http::fake([CB::HOST.'/orders/FX1212124433/details' => CB::response('documented.order.details')]);

        $status = carrybee()->status('FX1212124433');

        expect($status->status)->toBe(ShipmentStatus::Delivered)
            ->and($status->rawStatus)->toBe('delivered')
            ->and($status->codCollected?->toDecimal())->toBe('500.00')
            ->and($status->charge?->toDecimal())->toBe('83.46')
            ->and($status->occurredAt?->toIso8601String())->toBe('2025-07-30T10:11:12+00:00');
    });

    it('throws not-found for an unknown consignment', function (): void {
        Http::fake([CB::HOST.'/orders/NOPE/details' => CB::response('documented.not-found', 404)]);

        carrybee()->status('NOPE');
    })->throws(CarrybeeException::class, 'no consignment NOPE');

    it('refuses an undocumented transfer_status instead of guessing', function (): void {
        $details = CB::json('documented.order.details');
        $details['data']['transfer_status'] = 'Teleported';
        Http::fake([CB::HOST.'/orders/FX1/details' => Http::response($details)]);

        carrybee()->status('FX1');
    })->throws(CarrybeeException::class, 'Teleported');

    it('resolves a submitted shipment by our merchant ref, or null when Carrybee does not know it', function (): void {
        Http::fake([
            CB::HOST.'/orders/TMB-26-00042/details' => CB::response('documented.order.details'),
            CB::HOST.'/orders/TMB-26-99999/details' => CB::response('documented.not-found', 404),
        ]);

        expect(carrybee()->statusByMerchantRef('TMB-26-00042')?->consignmentId)->toBe('FX1212124433')
            ->and(carrybee()->statusByMerchantRef('TMB-26-99999'))->toBeNull();
    });
});

describe('connection check', function (): void {
    it('passes when the saved pickup store is one of the account stores', function (): void {
        Http::fake([CB::HOST.'/stores' => CB::response('documented.stores')]);

        $check = carrybee()->checkConnection();

        expect($check->ok)->toBeTrue()->and($check->storeName)->toBe('Toy Mart Mirpur')->and($check->sandbox)->toBeTrue();
    });

    it('explains each failure', function (callable $arrange, string $reason): void {
        $arrange();

        expect(carrybee()->checkConnection()->reason)->toBe($reason);
    })->with([
        'rejected keys' => [fn () => Http::fake([CB::HOST.'/stores' => Http::response(['error' => true, 'message' => 'Unauthorized'], 401)]), 'credentials_rejected'],
        'down' => [fn () => Http::fake([CB::HOST.'/stores' => Http::response('', 502)]), 'unreachable'],
        'no store saved' => [function (): void {
            CB::configure(storeId: null);
            Http::fake([CB::HOST.'/stores' => CB::response('documented.stores')]);
        }, 'store_missing'],
        'store not on the account' => [function (): void {
            CB::configure(storeId: 'zzzz');
            Http::fake([CB::HOST.'/stores' => CB::response('documented.stores')]);
        }, 'store_not_found'],
        'no keys' => [function (): void {
            Http::fake();
            CourierProvider::query()->where('code', 'carrybee')->update(['credentials' => null]);
        }, 'no_credentials'],
    ]);
});

describe('quote', function (): void {
    it('prices from the stored rate card without calling Carrybee', function (): void {
        Http::fake();

        $quote = carrybee()->quote(CB::request(grams: 2500));

        // Placeholder card: ৳70 Dhaka covers 1 kg, +৳20 per started kg → 2.5 kg = ৳110; COD fee 1% of ৳500.
        expect($quote->charge->toDecimal())->toBe('110.00')
            ->and($quote->codFee->toDecimal())->toBe('5.00');
        Http::assertNothingSent();
    });
});

describe('location sync', function (): void {
    it('walks city → zone → area into courier_locations, mapping nothing (rule 32)', function (): void {
        Http::fake([
            CB::HOST.'/cities' => CB::response('documented.cities'),
            CB::HOST.'/cities/14/zones' => CB::response('documented.zones.city-14'),
            CB::HOST.'/cities/1/zones' => CB::response('documented.zones.city-1'),
            CB::HOST.'/cities/14/zones/10/areas' => CB::response('documented.areas.zone-10'),
            CB::HOST.'/cities/*/zones/*/areas' => CB::response('documented.areas.empty'),
        ]);

        app()->call([new SyncCourierLocations('carrybee'), 'handle']);

        $provider = CourierProvider::query()->where('code', 'carrybee')->firstOrFail();
        $rows = CourierLocation::query()->where('provider_id', $provider->id)->get();

        // 3 zones + 2 areas.
        expect($rows)->toHaveCount(5)
            ->and($rows->firstWhere('external_area_id', '101')?->external_zone_id)->toBe('10')
            ->and($rows->firstWhere('external_area_id', '101')?->external_city_id)->toBe('14')
            ->and($rows->whereNotNull('district_id')->count())->toBe(0);
        Http::assertNotSent(fn (Request $r): bool => str_contains($r->url(), 'address-details') || str_contains($r->url(), 'area-suggestion'));
    });
});

describe('webhook', function (): void {
    it('verifies the shared secret header in constant time, case-insensitively', function (): void {
        $body = CB::raw('documented.webhook.order-delivered');

        expect(carrybee()->verifyWebhook(['x-cb-webhook-integration-header' => [CB::WEBHOOK_SECRET]], $body))->toBeTrue()
            ->and(carrybee()->verifyWebhook(['x-cb-webhook-integration-header' => ['wrong']], $body))->toBeFalse()
            ->and(carrybee()->verifyWebhook([], $body))->toBeFalse();
    });

    it('rejects every webhook while no secret is configured', function (): void {
        CourierProvider::query()->where('code', 'carrybee')->update(['webhook_secret' => null]);

        expect(carrybee()->verifyWebhook(['x-cb-webhook-integration-header' => ['']], '{}'))->toBeFalse();
    });

    it('echoes the secret only after it was presented', function (): void {
        $gateway = carrybee();
        expect($gateway->webhookAckHeaders())->toBe([]);

        $gateway->verifyWebhook(['x-cb-webhook-integration-header' => ['forged']], '{}');
        expect($gateway->webhookAckHeaders())->toBe([]);

        $gateway->verifyWebhook(['x-cb-webhook-integration-header' => [CB::WEBHOOK_SECRET]], '{}');
        expect($gateway->webhookAckHeaders())->toBe([CarrybeeGateway::WEBHOOK_HEADER => CB::WEBHOOK_SECRET])
            ->and($gateway->webhookAckStatus())->toBe(202);
    });

    it('turns an order event into a stable re-query trigger', function (): void {
        $event = carrybee()->parseWebhook(CB::raw('documented.webhook.order-delivered'));

        expect($event?->consignmentId)->toBe('FX1212124433')
            ->and($event?->merchantOrderRef)->toBe('TMB-26-00042')
            ->and($event?->rawStatus)->toBe('order.delivered')
            ->and($event?->eventId)->toBe(carrybee()->parseWebhook(CB::raw('documented.webhook.order-delivered'))?->eventId);
    });

    it('drops events that name no consignment', function (): void {
        expect(carrybee()->parseWebhook(CB::raw('documented.webhook.order-create-failed')))->toBeNull()
            ->and(carrybee()->parseWebhook('{"event":"webhook_integration"}'))->toBeNull()
            ->and(carrybee()->parseWebhook('not json'))->toBeNull();
    });
});
