<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Fulfilment\DTOs\CourierLocationRef;
use App\Domain\Fulfilment\DTOs\ShipmentRequest;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Support\Money;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Support\Facades\Http;

/**
 * RedX fixtures (tests/Fixtures/Redx/). Every file is prefixed `documented.`: none was
 * observed. They are hand-authored from the samples on RedX's developer page
 * (docs/_research/redx-api.md, captured 2026-12-05). Re-capture them from the RedX sandbox
 * before the provider is verified (rule 33a). Tests never reach the network.
 */
final class RedxFixtures
{
    public const string HOST = 'https://sandbox.redx.com.bd/v1.0.0-beta';

    public const string LIVE_HOST = 'https://openapi.redx.com.bd/v1.0.0-beta';

    public const string TOKEN = 'redx-test-jwt';

    public const string WEBHOOK_SECRET = 'redx-webhook-test-secret';

    public const string STORE_ID = '1';

    public static function raw(string $name): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/Redx/{$name}.json"));
    }

    public static function response(string $name, int $status = 200): PromiseInterface
    {
        return Http::response(self::raw($name), $status, ['Content-Type' => 'application/json']);
    }

    public static function configure(?string $storeId = self::STORE_ID, string $token = self::TOKEN): CourierProvider
    {
        $provider = CourierProvider::query()->where('code', 'redx')->firstOrFail();
        $credentials = ['api_token' => $token];
        if ($storeId !== null) {
            $credentials['store_id'] = $storeId;
        }
        $provider->forceFill(['credentials' => $credentials, 'webhook_secret' => self::WEBHOOK_SECRET])->save();

        return $provider;
    }

    public static function request(?CourierLocationRef $location = new CourierLocationRef('div-dhaka', '12', null), string $cod = '500.00', ?string $landmark = 'মিরপুর 10 গোলচত্বরের কাছে'): ShipmentRequest
    {
        return new ShipmentRequest(
            shipmentId: 7,
            merchantOrderRef: 'TMB-26-00042',
            recipientName: 'নুসরাত জাহান',
            recipientPhone: '+8801712046318',
            addressLine: 'বাড়ি 7, রোড 3, সেকশন 10, মিরপুর',
            landmark: $landmark,
            districtId: 47,
            upazilaId: null,
            courierLocation: $location,
            codAmount: Money::of($cod),
            declaredValue: Money::of($cod),
            weightGrams: 1500,
            itemCount: 2,
            itemDescription: 'Toys: LEGO Classic, Rubik cube',
            note: 'Call before delivery',
        );
    }
}
