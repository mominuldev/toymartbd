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
 * Carrybee fixtures (tests/Fixtures/Carrybee/). Every file is prefixed `documented.`: none
 * was observed. They are hand-authored from the response shapes in the provider's own
 * reference (docs/_research/carrybee-api.md, captured 2026-12-05), with the placeholder
 * "string" values replaced by plausible ones. Re-capture them from the Carrybee sandbox
 * before the provider is verified (rule 33a).
 *
 * Tests never reach the network: every test calls Http::preventStrayRequests().
 */
final class CarrybeeFixtures
{
    public const string HOST = 'https://sandbox.carrybee.com/api/v2';

    public const string LIVE_HOST = 'https://developers.carrybee.com/api/v2';

    public const string WEBHOOK_SECRET = 'carrybee-webhook-test-secret';

    public const string STORE_ID = 'a1b2c3d4';

    public static function raw(string $name): string
    {
        return (string) file_get_contents(base_path("tests/Fixtures/Carrybee/{$name}.json"));
    }

    /** @return array<string, mixed> */
    public static function json(string $name): array
    {
        /** @var array<string, mixed> */
        return json_decode(self::raw($name), true, 512, JSON_THROW_ON_ERROR);
    }

    public static function response(string $name, int $status = 200): PromiseInterface
    {
        return Http::response(self::raw($name), $status, ['Content-Type' => 'application/json']);
    }

    /** Give the seeded Carrybee row test credentials (stored encrypted, like the admin does). */
    public static function configure(?string $storeId = self::STORE_ID): CourierProvider
    {
        $provider = CourierProvider::query()->where('code', 'carrybee')->firstOrFail();
        $credentials = ['client_id' => 'cb-client-id', 'client_secret' => 'cb-client-secret', 'client_context' => 'cb-client-context'];
        if ($storeId !== null) {
            $credentials['store_id'] = $storeId;
        }
        $provider->forceFill(['credentials' => $credentials, 'webhook_secret' => self::WEBHOOK_SECRET])->save();

        return $provider;
    }

    public static function request(?CourierLocationRef $location = new CourierLocationRef('14', '10', '100'), string $cod = '500.00', int $grams = 1500, ?string $landmark = 'মিরপুর 10 গোলচত্বরের কাছে'): ShipmentRequest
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
            weightGrams: $grams,
            itemCount: 2,
            itemDescription: 'Toys: LEGO Classic, Rubik cube',
            note: 'Call before delivery',
        );
    }
}
