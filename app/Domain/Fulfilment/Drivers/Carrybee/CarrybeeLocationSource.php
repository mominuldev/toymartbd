<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Carrybee;

use App\Domain\Fulfilment\Locations\CourierLocationNode;
use Illuminate\Http\Client\Response;

/**
 * Fetches Carrybee's location tree (docs/_research/carrybee-api.md, "Location"):
 *
 *   cities: GET /cities                                  data.cities[] {id, name}
 *   zones:  GET /cities/{city_id}/zones                  data.zones[]  {id, name, city_id}
 *   areas:  GET /cities/{city_id}/zones/{zone_id}/areas  data.areas[]  {id, name, zone_id}
 *
 * No flat list is documented, so the sync walks the tree, pausing
 * `couriers.carrybee.sync_delay_ms` between calls. The documented example shows a zone whose
 * `city_id` differs from the city it was listed under ("Gulshan", city_id 1, from Dhaka 14) —
 * a placeholder, probably, but the parent we asked for is what we record, never the echo.
 *
 * `/area-suggestion` and `/address-details` (Carrybee resolving free text to a zone) are
 * deliberately not used: that is the provider guessing a zone (rule 32).
 */
final readonly class CarrybeeLocationSource
{
    public function __construct(private CarrybeeClient $client) {}

    /** @return list<CourierLocationNode> */
    public function fetch(): array
    {
        $cities = [];
        foreach (self::rows($this->client->get('/cities', 'city list'), 'data.cities') as $row) {
            $id = self::id($row['id'] ?? null);
            $name = self::name($row['name'] ?? null);
            if ($id !== null && $name !== null) {
                $cities[$id] = $name;
            }
        }
        if ($cities === []) {
            throw CarrybeeException::malformed('city list');
        }

        $nodes = [];
        foreach ($cities as $cityId => $cityName) {
            $this->pause();
            $cityId = (string) $cityId;
            foreach (self::rows($this->client->get("/cities/{$cityId}/zones", 'zone list'), 'data.zones') as $zone) {
                $zoneId = self::id($zone['id'] ?? null);
                $zoneName = self::name($zone['name'] ?? null);
                if ($zoneId === null || $zoneName === null) {
                    continue;
                }
                $nodes[] = new CourierLocationNode($cityId, $cityName, $zoneId, $zoneName);

                $this->pause();
                foreach (self::rows($this->client->get("/cities/{$cityId}/zones/{$zoneId}/areas", 'area list'), 'data.areas') as $area) {
                    $areaId = self::id($area['id'] ?? null);
                    $areaName = self::name($area['name'] ?? null);
                    if ($areaId !== null && $areaName !== null) {
                        $nodes[] = new CourierLocationNode($cityId, $cityName, $zoneId, $zoneName, $areaId, $areaName);
                    }
                }
            }
        }

        if ($nodes === []) {
            throw CarrybeeException::malformed('zone list');
        }

        return $nodes;
    }

    /** @return list<array<string, mixed>> */
    private static function rows(Response $response, string $path): array
    {
        if (! $response->successful()) {
            throw CarrybeeException::malformed('location list (HTTP '.$response->status().')');
        }

        $rows = $response->json($path);
        if (! is_array($rows)) {
            throw CarrybeeException::malformed('location list');
        }

        return array_values(array_filter($rows, is_array(...)));
    }

    private function pause(): void
    {
        $ms = (int) config('couriers.carrybee.sync_delay_ms', 250);
        if ($ms > 0) {
            usleep($ms * 1000);
        }
    }

    private static function id(mixed $value): ?string
    {
        return (is_int($value) && $value > 0) || (is_string($value) && ctype_digit($value)) ? (string) $value : null;
    }

    private static function name(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $name === '' ? null : mb_substr($name, 0, 160);
    }
}
