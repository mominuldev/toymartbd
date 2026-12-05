<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Redx;

use App\Domain\Fulfilment\Contracts\ChecksConnection;
use App\Domain\Fulfilment\Contracts\CourierGateway;
use App\Domain\Fulfilment\Contracts\VerifiesWebhookQuery;
use App\Domain\Fulfilment\DTOs\BookingResult;
use App\Domain\Fulfilment\DTOs\BulkBookingResult;
use App\Domain\Fulfilment\DTOs\ConnectionCheck;
use App\Domain\Fulfilment\DTOs\CourierLocationRef;
use App\Domain\Fulfilment\DTOs\CourierQuote;
use App\Domain\Fulfilment\DTOs\CourierStatusResult;
use App\Domain\Fulfilment\DTOs\CourierWebhookEvent;
use App\Domain\Fulfilment\DTOs\ShipmentRequest;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Locations\CourierLocationNode;
use App\Domain\Fulfilment\Locations\ProvidesCourierLocations;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * RedX OpenAPI `v1.0.0-beta` driver (rule 5). Paths, fields and statuses come from RedX's own
 * public developer page (https://redx.com.bd/developer-api/), captured 2026-12-05 into
 * docs/_research/redx-api.md — an official, token-authenticated API, never a portal login
 * (rule 24a). No parcel has gone through it: the row stays `verified = false` (rule 33a) and
 * the fixtures in tests/Fixtures/Redx/ are hand-authored from the documented samples. RedX
 * HAS a sandbox (`sandbox.redx.com.bd`); confirm the fixtures there before verifying.
 *
 *   quote    → GET   /charge/charge_calculator   a real price API (delivery + COD charge)
 *   book     → POST  /parcel                     `delivery_area_id` from a human-mapped area
 *   status   → GET   /parcel/info/{tracking_id}  `parcel.status`, `parcel.charge`
 *   check    → GET   /pickup/stores              the pickup store must be one of them
 *   locations→ GET   /areas                      one flat list
 *
 * No bulk endpoint is documented, so `supportsBulk()` is false and bulk requests book one by
 * one. No lookup by our invoice is documented either.
 *
 * Location: RedX books by a delivery AREA (id + name); there is no city/zone tree. Each area
 * is mirrored as a zone-level `courier_locations` row under its division
 * (`external_zone_id` = the area id). RedX's `/areas?district_name=` and `?post_code=` are not
 * used to pick an area — that would be matching by name (rule 32).
 *
 * Webhook: RedX signs nothing. Its docs put any credential "in the query parameters of the
 * URL" (`?token=<token>`), so the owner registers our URL with `?token=<webhook secret>` and
 * {@see self::verifyWebhookQuery()} compares it in constant time. The body is only a trigger to
 * re-query `status()` (rules 19, 24c).
 */
final class RedxGateway implements ChecksConnection, CourierGateway, ProvidesCourierLocations, VerifiesWebhookQuery
{
    public const string CODE = 'redx';

    public const string WEBHOOK_QUERY_KEY = 'token';

    /** How long the pickup store's area id (needed by the charge calculator) is reused. */
    private const int PICKUP_AREA_TTL = 86400;

    private ?RedxClient $client = null;

    private ?CourierProvider $provider = null;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly Cache $cache,
    ) {}

    public function code(): string
    {
        return self::CODE;
    }

    public function requiresLocationMapping(): bool
    {
        return true;
    }

    public function supportsBulk(): bool
    {
        return false;
    }

    /** RedX's own calculator: `deliveryCharge` and `codCharge` for this area, weight and cash. */
    public function quote(ShipmentRequest $r): CourierQuote
    {
        $areaId = self::areaId($r->courierLocation) ?? throw RedxException::unmapped();

        $response = $this->client()->get('/charge/charge_calculator', 'charge calculator', [
            'delivery_area_id' => (int) $areaId,
            'pickup_area_id' => $this->pickupAreaId(),
            'cash_collection_amount' => $r->codAmount->toDecimal(),
            'weight' => max(1, $r->weightGrams),
        ]);

        if (! $response->successful()) {
            throw new RedxException('RedX refused the charge calculation: '.self::errorText($response), RedxException::MALFORMED);
        }

        $charge = self::money($response->json('deliveryCharge'));
        $codFee = self::money($response->json('codCharge'));
        if ($charge === null || $codFee === null) {
            throw RedxException::malformed('charge calculator');
        }

        return new CourierQuote($charge, $codFee);
    }

    public function book(ShipmentRequest $r): BookingResult
    {
        $payload = $this->parcelPayload($r);
        if (is_string($payload)) {
            return BookingResult::refused($payload);
        }

        $response = $this->client()->post('/parcel', $payload, 'parcel create');

        if (! $response->successful()) {
            return new BookingResult(false, error: self::errorText($response), response: self::body($response));
        }

        $trackingId = self::idString($response->json('tracking_id'));
        if ($trackingId === null) {
            throw RedxException::malformed('parcel create');
        }

        return new BookingResult(
            accepted: true,
            consignmentId: $trackingId,
            trackingCode: $trackingId,
            // The create answer carries only the tracking id; the charge comes from parcel info.
            charge: null,
            response: self::body($response),
        );
    }

    public function bookMany(array $rs): BulkBookingResult
    {
        return new BulkBookingResult(false, 'RedX has no bulk parcel endpoint; parcels are booked one by one.');
    }

    public function status(string $consignmentId): CourierStatusResult
    {
        $response = $this->client()->get('/parcel/info/'.rawurlencode($consignmentId), 'parcel info');

        if ($response->status() === 404) {
            throw RedxException::notFound($consignmentId);
        }
        if (! $response->successful()) {
            throw new RedxException('RedX refused the parcel info: '.self::errorText($response), RedxException::MALFORMED);
        }

        $raw = $response->json('parcel.status');
        if (! is_string($raw) || trim($raw) === '') {
            throw RedxException::malformed('parcel info');
        }
        $deliveryType = $response->json('parcel.delivery_type');

        return new CourierStatusResult(
            status: self::normalise($raw, is_string($deliveryType) ? $deliveryType : null),
            rawStatus: $raw,
            charge: self::money($response->json('parcel.charge')),
            consignmentId: self::idString($response->json('parcel.tracking_id')) ?? $consignmentId,
            trackingCode: self::idString($response->json('parcel.tracking_id')) ?? $consignmentId,
        );
    }

    /** Read-only: `GET /pickup/stores`; the saved pickup store must be one of them. */
    public function checkConnection(): ConnectionCheck
    {
        $credentials = RedxCredentials::resolve($this->provider());
        if ($credentials === null) {
            return ConnectionCheck::failed('no_credentials');
        }
        $sandbox = $credentials->sandbox;

        try {
            $response = $this->client()->get('/pickup/stores', 'pickup store list');
        } catch (RedxException $e) {
            return ConnectionCheck::failed($e->reason === RedxException::AUTH ? 'credentials_rejected' : 'unreachable', $sandbox);
        }

        $stores = $response->successful() ? $response->json('pickup_stores') : null;
        if (! is_array($stores)) {
            return ConnectionCheck::failed('unreachable', $sandbox);
        }
        if ($credentials->storeId === null) {
            return ConnectionCheck::failed('store_missing', $sandbox);
        }
        foreach ($stores as $store) {
            if (is_array($store) && self::idString($store['id'] ?? null) === $credentials->storeId) {
                $name = $store['name'] ?? null;

                return new ConnectionCheck(true, 'connected', CarbonImmutable::now(), storeName: is_string($name) ? $name : null, sandbox: $sandbox);
            }
        }

        return ConnectionCheck::failed('store_not_found', $sandbox);
    }

    /**
     * `GET /areas` — one flat list `{id, name, post_code, division_name, zone_id}`. Each area
     * becomes a zone-level node under its division; RedX's `zone_id` is its own pricing zone,
     * not a place, and is not used.
     */
    public function fetchLocations(): array
    {
        $response = $this->client()->get('/areas', 'area list');
        $areas = $response->successful() ? $response->json('areas') : null;
        if (! is_array($areas)) {
            throw RedxException::malformed('area list (HTTP '.$response->status().')');
        }

        $nodes = [];
        foreach ($areas as $area) {
            if (! is_array($area)) {
                continue;
            }
            $id = self::idString($area['id'] ?? null);
            $name = self::name($area['name'] ?? null);
            $division = self::name($area['division_name'] ?? null) ?? 'Unknown';
            if ($id === null || ! ctype_digit($id) || $name === null) {
                continue;
            }
            $nodes[] = new CourierLocationNode('div-'.Str::slug($division), $division, $id, $name);
        }

        if ($nodes === []) {
            throw RedxException::malformed('area list');
        }

        return $nodes;
    }

    /** Without the query string there is nothing to compare: always false. */
    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        return false;
    }

    public function verifyWebhookQuery(array $query, array $headers, string $rawBody): bool
    {
        $secret = $this->provider()->webhook_secret;
        $given = $query[self::WEBHOOK_QUERY_KEY] ?? null;

        return is_string($secret) && $secret !== '' && is_string($given) && hash_equals($secret, $given);
    }

    /**
     * `{tracking_number, timestamp, status, message_en, message_bn, invoice_number, delivery_type}`
     * → the parcel to re-query. The status in the body is never applied directly.
     */
    public function parseWebhook(string $rawBody): ?CourierWebhookEvent
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            return null;
        }

        $tracking = self::idString($data['tracking_number'] ?? null);
        $status = $data['status'] ?? null;
        if ($tracking === null || ! is_string($status) || trim($status) === '') {
            return null;
        }

        $invoice = $data['invoice_number'] ?? null;
        $timestamp = $data['timestamp'] ?? '';

        return new CourierWebhookEvent(
            $tracking,
            is_string($invoice) && $invoice !== '' ? $invoice : null,
            $status,
            'redx:'.hash('sha256', $tracking.'|'.$status.'|'.(is_scalar($timestamp) ? (string) $timestamp : '')),
        );
    }

    /**
     * RedX's documented statuses (webhook "Status Updates and Meanings", plus `pickup-pending`
     * from the parcel-info sample), keyed by {@see self::key()}. Judgement calls, flagged for the
     * owner (they mirror the approved Pathao/Steadfast ones):
     *
     *   - `ready-for-delivery` ("Parcel received from merchants") → picked_up.
     *   - `agent-hold`, `agent-area-change` → on_hold: a human is needed.
     *   - `agent-returning` ("return-in-progress") and `returned` → returned; the first wins.
     *   - `paid` ("Parcel amount is paid") → delivered; the transition table keeps a partially
     *     delivered parcel from being "upgraded" by it.
     *   - `delivered` with `delivery_type = partial-delivery` → partially_delivered.
     *
     * @return array<string, ShipmentStatus>
     */
    public static function statusMap(): array
    {
        return [
            'pickup_pending' => ShipmentStatus::Booked,
            'ready_for_delivery' => ShipmentStatus::PickedUp,
            'delivery_in_progress' => ShipmentStatus::OutForDelivery,
            'delivered' => ShipmentStatus::Delivered,
            'agent_hold' => ShipmentStatus::OnHold,
            'agent_returning' => ShipmentStatus::Returned,
            'returned' => ShipmentStatus::Returned,
            'agent_area_change' => ShipmentStatus::OnHold,
            'paid' => ShipmentStatus::Delivered,
        ];
    }

    /** @return list<string> */
    public static function documentedStatuses(): array
    {
        return ['pickup-pending', 'ready-for-delivery', 'delivery-in-progress', 'delivered', 'agent-hold', 'agent-returning', 'returned', 'agent-area-change', 'paid'];
    }

    public static function key(string $raw): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/', '_', strtolower(trim($raw))), '_');
    }

    public static function normalise(string $raw, ?string $deliveryType = null): ShipmentStatus
    {
        $status = self::statusMap()[self::key($raw)] ?? throw RedxException::unknownStatus($raw);

        return $status === ShipmentStatus::Delivered && $deliveryType !== null && self::key($deliveryType) === 'partial_delivery'
            ? ShipmentStatus::PartiallyDelivered
            : $status;
    }

    /**
     * The `POST /parcel` body, or a refusal reason. The area comes only from a mapped location;
     * the landmark rides in the address (rule 31). RedX documents no field lengths.
     *
     * @return array<string, mixed>|string
     */
    private function parcelPayload(ShipmentRequest $r): array|string
    {
        $areaId = self::areaId($r->courierLocation);
        if ($areaId === null) {
            return RedxException::unmapped()->getMessage();
        }

        $storeId = $this->client()->credentials()->storeId;
        if ($storeId === null || ! ctype_digit($storeId)) {
            return 'RedX needs a pickup store ID. Add it in courier settings.';
        }

        $cod = $r->codAmount->toDecimal();
        if (preg_match('/^\d+(\.00)?$/', $cod) !== 1) {
            return 'RedX collects whole taka only; this cash-on-delivery amount has poisha ('.$cod.').';
        }

        $name = trim($r->recipientName);
        if ($name === '') {
            return 'RedX needs a recipient name.';
        }

        $phone = self::localPhone($r->recipientPhone);
        if ($phone === null) {
            return 'The recipient phone is not a valid Bangladeshi mobile number.';
        }

        $address = trim($r->addressLine);
        if ($r->landmark !== null && trim($r->landmark) !== '') {
            $address .= ', Landmark: '.trim($r->landmark);
        }
        if ($address === '') {
            return 'RedX needs a delivery address.';
        }

        $payload = [
            'customer_name' => $name,
            'customer_phone' => $phone,
            'delivery_area_id' => (int) $areaId,
            'customer_address' => $address,
            'merchant_invoice_id' => $r->merchantOrderRef,
            'cash_collection_amount' => (string) (int) $cod,
            'parcel_weight' => (string) max(1, $r->weightGrams),
            'value' => (string) (int) floor((float) $r->declaredValue->toDecimal()),
            'pickup_store_id' => (int) $storeId,
        ];
        if ($r->note !== null && trim($r->note) !== '') {
            $payload['instruction'] = trim($r->note);
        }

        return $payload;
    }

    /** The pickup store's area, from `GET /pickup/store/info/{id}`, cached for a day. */
    private function pickupAreaId(): int
    {
        $credentials = $this->client()->credentials();
        $storeId = $credentials->storeId;
        if ($storeId === null || ! ctype_digit($storeId)) {
            throw new InvalidArgumentException('redx quote: no pickup store id is saved, so RedX cannot price the parcel.');
        }

        $key = 'couriers:redx:pickup-area:'.hash('sha256', $credentials->host().'|'.$storeId);
        $cached = $this->cache->get($key);
        if (is_int($cached)) {
            return $cached;
        }

        $response = $this->client()->get('/pickup/store/info/'.$storeId, 'pickup store info');
        $area = $response->successful() ? $response->json('pickup_store.area_id') : null;
        if (! is_int($area) && ! (is_string($area) && ctype_digit($area))) {
            throw RedxException::malformed('pickup store info');
        }
        $this->cache->put($key, (int) $area, self::PICKUP_AREA_TTL);

        return (int) $area;
    }

    private function client(): RedxClient
    {
        if ($this->client === null) {
            $credentials = RedxCredentials::resolve($this->provider()) ?? throw RedxException::notConfigured();
            $this->client = new RedxClient($this->http, $credentials);
        }

        return $this->client;
    }

    private function provider(): CourierProvider
    {
        return $this->provider ??= CourierProvider::query()->where('code', self::CODE)->first()
            ?? throw new InvalidArgumentException('redx: no courier_providers row with code [redx].');
    }

    /** RedX books by area: the mapped row's zone id is the RedX area id. */
    private static function areaId(?CourierLocationRef $location): ?string
    {
        $id = $location?->externalAreaId ?: $location?->externalZoneId;

        return is_string($id) && ctype_digit($id) ? $id : null;
    }

    private static function localPhone(string $phone): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', $phone);
        if (str_starts_with($digits, '880')) {
            $digits = substr($digits, 2);
        }

        return preg_match('/^01[3-9]\d{8}$/', $digits) === 1 ? $digits : null;
    }

    private static function idString(mixed $value): ?string
    {
        if (is_int($value)) {
            return (string) $value;
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function name(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }
        $name = trim((string) preg_replace('/\s+/u', ' ', $value));

        return $name === '' ? null : mb_substr($name, 0, 160);
    }

    private static function money(mixed $value): ?Money
    {
        try {
            return match (true) {
                is_int($value) => Money::of((string) $value),
                is_float($value) => Money::of(sprintf('%.2F', $value)),
                is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value)) === 1 => Money::of(trim($value)),
                default => null,
            };
        } catch (Throwable) {
            return null;
        }
    }

    /** RedX documents no error shape: `message`, then any string found under `errors` / `validation_errors`. */
    private static function errorText(Response $response): string
    {
        $message = $response->json('message');
        $text = is_string($message) && $message !== '' ? $message : 'HTTP '.$response->status();

        $flat = [];
        foreach (['errors', 'validation_errors', 'error'] as $key) {
            $value = $response->json($key);
            if (is_array($value)) {
                array_walk_recursive($value, static function (mixed $e) use (&$flat): void {
                    if (is_string($e)) {
                        $flat[] = $e;
                    }
                });
            } elseif (is_string($value) && $value !== $text) {
                $flat[] = $value;
            }
        }

        return $flat === [] ? $text : $text.': '.implode(' ', array_unique($flat));
    }

    /** @return array<string, mixed>|null */
    private static function body(Response $response): ?array
    {
        $json = $response->json();

        return is_array($json) ? $json : null;
    }
}
