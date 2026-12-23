<?php

declare(strict_types=1);

namespace App\Domain\Fulfilment\Drivers\Carrybee;

use App\Domain\Customer\Models\District;
use App\Domain\Customer\Models\Upazila;
use App\Domain\Fulfilment\Contracts\ChecksConnection;
use App\Domain\Fulfilment\Contracts\CourierGateway;
use App\Domain\Fulfilment\Contracts\LooksUpByMerchantRef;
use App\Domain\Fulfilment\Contracts\ReportsPayments;
use App\Domain\Fulfilment\Contracts\ShapesWebhookResponse;
use App\Domain\Fulfilment\DTOs\BookingResult;
use App\Domain\Fulfilment\DTOs\BulkBookingResult;
use App\Domain\Fulfilment\DTOs\ConnectionCheck;
use App\Domain\Fulfilment\DTOs\CourierLocationRef;
use App\Domain\Fulfilment\DTOs\CourierPayment;
use App\Domain\Fulfilment\DTOs\CourierPaymentLine;
use App\Domain\Fulfilment\DTOs\CourierQuote;
use App\Domain\Fulfilment\DTOs\CourierStatusResult;
use App\Domain\Fulfilment\DTOs\CourierWebhookEvent;
use App\Domain\Fulfilment\DTOs\KnownCourierPayments;
use App\Domain\Fulfilment\DTOs\ShipmentRequest;
use App\Domain\Fulfilment\Enums\ShipmentStatus;
use App\Domain\Fulfilment\Locations\ProvidesCourierLocations;
use App\Domain\Fulfilment\Models\CourierProvider;
use App\Domain\Fulfilment\Models\CourierWebhookReceipt;
use App\Domain\Fulfilment\Services\DeliveryChargeResolver;
use App\Domain\Fulfilment\Services\DeliverySettings;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Carrybee Developers API v2.0 driver (rule 5). Every path, field and limit comes from the
 * provider's own reference, captured 2026-12-05 from the signed-in merchant portal into
 * docs/_research/carrybee-api.md — an official, API-key-authenticated API, never a portal
 * login (rule 24a). No merchant booking has gone through it yet: the provider row stays
 * `verified = false` (rule 33a) and the fixtures in tests/Fixtures/Carrybee/ are
 * hand-authored from the documented shapes. Carrybee HAS a sandbox
 * (`https://sandbox.carrybee.com`); confirm the fixtures against it before verifying.
 *
 *   book     → POST /api/v2/orders                     city/zone/area from a human-mapped location
 *   bookMany → POST /api/v2/orders-bulk                202, no consignment ids (rule 24d)
 *   status   → GET  /api/v2/orders/{id}/details        `transfer_status`, `collected_amount`
 *   by ref   → GET  /api/v2/orders/{merchant ref}/details  (the endpoint "accepts the Carrybee
 *              consignment ID or the merchant tracking ID") — resolves a bulk-submitted or
 *              uncertain booking without re-posting
 *   check    → GET  /api/v2/stores                     read-only; the pickup store must be one of them
 *   locations→ GET  /api/v2/cities → /zones → /areas
 *
 * Location: Carrybee will geocode a bare address when city/zone are omitted (and offers
 * `/address-details`), but that is Carrybee guessing the zone, so we refuse instead
 * (rule 32): no mapped location, no booking.
 *
 * Price: Carrybee publishes no price endpoint — the fee arrives only on the create response
 * and `order.created` / `order.updated` webhooks — so `quote()` reads our stored rate card
 * (like Steadfast). The rate card values are PLACEHOLDERS until checked against the contract.
 *
 * Webhook: Carrybee "includes a secret in the X-CB-Webhook-Integration-Header header so you
 * can verify requests". That is a plain shared secret, not an HMAC over the body — the same
 * class as Pathao (rule 24c) — so verification is a constant-time equality and the event is
 * only a trigger to re-query `status()` (rule 19). Every response must be a 202 that echoes
 * the header with the exact secret. We echo it ONLY after the request presented that same
 * secret, so a forged request never learns it ({@see self::webhookAckHeaders()}).
 *
 * Undocumented, and therefore not guessed: the `transfer_status` vocabulary of the details
 * endpoint (an unknown value is refused loudly, never mapped by resemblance), whether
 * `merchant_order_id` is unique-enforced, the bulk size cap, and the integration
 * handshake's event name (anything that is not an `order.*` event with a consignment is
 * acknowledged and dropped).
 */
final class CarrybeeGateway implements ChecksConnection, CourierGateway, LooksUpByMerchantRef, ProvidesCourierLocations, ReportsPayments, ShapesWebhookResponse
{
    public const string CODE = 'carrybee';

    /** The documented webhook event for a parcel whose money was paid out. */
    private const string PAID_EVENT = 'order.paid';

    public const string WEBHOOK_HEADER = 'X-CB-Webhook-Integration-Header';

    /** Documented enums: delivery_type 1 = Normal, product_type 1 = Parcel. */
    private const int DELIVERY_NORMAL = 1;

    private const int PRODUCT_PARCEL = 1;

    /** Documented field limits. */
    private const int MAX_WEIGHT_GRAMS = 25000;

    private const int MAX_QUANTITY = 200;

    private const int MAX_COLLECTABLE = 100000;

    private const int MAX_NAME = 99;

    private const int MIN_ADDRESS = 10;

    private const int MAX_ADDRESS = 200;

    private const int MAX_TEXT = 254;

    private const int MAX_MERCHANT_REF = 49;

    private ?CarrybeeClient $client = null;

    private ?CourierProvider $provider = null;

    /** The secret a webhook presented and we matched — the only value we ever echo. */
    private ?string $verifiedSecret = null;

    public function __construct(
        private readonly HttpFactory $http,
        private readonly DeliveryChargeResolver $zones,
        private readonly DeliverySettings $settings,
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
        return true;
    }

    /**
     * From our stored rate card (Carrybee has no price endpoint). Base charge for the
     * address's zone covers `included_weight_grams`; each started kilogram above it adds
     * `per_kg_charge`. The COD fee is `cod_fee_percent` of the amount collected. Carrybee's
     * own tariff shape is not published — both values are the owner's to set.
     */
    public function quote(ShipmentRequest $r): CourierQuote
    {
        $provider = $this->provider();
        $district = $r->districtId !== null ? District::query()->find($r->districtId) : null;
        if ($district === null) {
            throw new InvalidArgumentException('carrybee quote: the shipment has no district, so no zone can be priced.');
        }
        $upazila = $r->upazilaId !== null ? Upazila::query()->find($r->upazilaId) : null;
        $zone = $this->zones->zoneFor($district, $upazila)
            ?? throw new InvalidArgumentException('carrybee quote: the address is not serviced.');

        $charge = $provider->baseChargeFor($zone)->plus($this->weightSurcharge($provider, $r->weightGrams));
        $codFee = $r->codAmount->isNegative() ? Money::zero() : $r->codAmount->percentage($provider->cod_fee_percent);

        return new CourierQuote($charge, $codFee, $this->settings->etaDays($zone)[1]);
    }

    public function book(ShipmentRequest $r): BookingResult
    {
        $payload = $this->orderPayload($r);
        if (is_string($payload)) {
            return BookingResult::refused($payload);
        }

        $response = $this->client()->post('/orders', $payload, 'order create');

        if (! $response->successful()) {
            return new BookingResult(false, error: self::errorText($response), response: self::body($response));
        }

        $order = $response->json('data.order');
        $consignmentId = is_array($order) ? self::idString($order['consignment_id'] ?? null) : null;
        if ($consignmentId === null) {
            throw CarrybeeException::malformed('order create');
        }

        return new BookingResult(
            accepted: true,
            consignmentId: $consignmentId,
            trackingCode: $consignmentId,
            charge: self::money($order['delivery_fee'] ?? null),
            providerStatusRaw: null,
            response: self::body($response),
        );
    }

    /**
     * One request, all or nothing: Carrybee's 202 names no order, so a partial batch could
     * not be reconciled. Each order's result arrives later as `order.created` /
     * `order.create-failed`; until then the shipments are only "submitted" (rule 24d), and
     * the reconciliation poll can resolve them by merchant ref.
     */
    public function bookMany(array $rs): BulkBookingResult
    {
        $orders = [];
        $refused = [];
        foreach ($rs as $r) {
            $payload = $this->orderPayload($r);
            is_string($payload) ? $refused[] = $r->merchantOrderRef.': '.$payload : $orders[] = $payload;
        }

        if ($refused !== []) {
            return new BulkBookingResult(false, 'Not submitted. '.implode('; ', $refused));
        }
        if ($orders === []) {
            return new BulkBookingResult(false, 'Nothing to submit.');
        }

        $response = $this->client()->post('/orders-bulk', $orders, 'bulk order create');

        if (! $response->successful()) {
            return new BulkBookingResult(false, self::errorText($response));
        }

        return new BulkBookingResult(true, refs: array_map(static fn (ShipmentRequest $r): string => $r->merchantOrderRef, $rs));
    }

    public function status(string $consignmentId): CourierStatusResult
    {
        return $this->details($consignmentId) ?? throw CarrybeeException::notFound($consignmentId);
    }

    public function statusByMerchantRef(string $merchantOrderRef): ?CourierStatusResult
    {
        $result = $this->details($merchantOrderRef);

        return $result?->consignmentId === null ? null : $result;
    }

    /**
     * Read-only: `GET /stores`. Keys accepted but no pickup store id, or an id that is not
     * one of the account's stores, is still a failure the screen explains — a booking would
     * be refused.
     */
    public function checkConnection(): ConnectionCheck
    {
        $credentials = CarrybeeCredentials::resolve();
        if ($credentials === null) {
            return ConnectionCheck::failed('no_credentials');
        }
        $sandbox = $credentials->sandbox;

        try {
            $response = $this->client()->get('/stores', 'store list');
        } catch (CarrybeeException $e) {
            return ConnectionCheck::failed($e->reason === CarrybeeException::AUTH ? 'credentials_rejected' : 'unreachable', $sandbox);
        }

        $stores = $response->successful() ? $response->json('data.stores') : null;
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

    public function fetchLocations(): array
    {
        return (new CarrybeeLocationSource($this->client()))->fetch();
    }

    public function verifyWebhook(array $headers, string $rawBody): bool
    {
        $this->verifiedSecret = null;

        $secret = $this->provider()->webhook_secret;
        if (! is_string($secret) || $secret === '') {
            return false;
        }

        $given = null;
        foreach ($headers as $name => $value) {
            if (strcasecmp((string) $name, self::WEBHOOK_HEADER) === 0) {
                $given = is_array($value) ? ($value[0] ?? null) : $value;
                break;
            }
        }

        if (! is_string($given) || ! hash_equals($secret, $given)) {
            return false;
        }

        $this->verifiedSecret = $secret;

        return true;
    }

    /**
     * An `order.*` event that names a consignment → the consignment to re-query. The body's
     * amounts are never read (rule 19). `order.create-failed` (a bulk entry Carrybee
     * rejected) and the integration handshake carry no consignment and return null.
     */
    public function parseWebhook(string $rawBody): ?CourierWebhookEvent
    {
        $data = json_decode($rawBody, true);
        if (! is_array($data)) {
            return null;
        }

        $event = $data['event'] ?? null;
        $consignmentId = self::idString($data['consignment_id'] ?? null);
        if (! is_string($event) || ! str_starts_with($event, 'order.') || $consignmentId === null) {
            return null;
        }

        $merchantRef = $data['merchant_order_id'] ?? null;
        $instant = $data['timestamptz'] ?? '';

        return new CourierWebhookEvent(
            $consignmentId,
            is_string($merchantRef) && $merchantRef !== '' ? $merchantRef : null,
            $event,
            // Carrybee sends no event id: consignment + event + instant identifies one delivery.
            'carrybee:'.hash('sha256', $consignmentId.'|'.$event.'|'.(is_string($instant) ? $instant : '')),
        );
    }

    /** "Return status code 202 for the integration event" — and for every event. */
    public function webhookAckStatus(): int
    {
        return 202;
    }

    /**
     * "Echo back the X-CB-Webhook-Integration-Header with the exact secret value" — only once
     * {@see self::verifyWebhook()} has matched it on this request; empty otherwise, so a 401
     * to a forged request carries nothing.
     *
     * @return array<string, string>
     */
    public function webhookAckHeaders(): array
    {
        return $this->verifiedSecret === null ? [] : [self::WEBHOOK_HEADER => $this->verifiedSecret];
    }

    /**
     * Every documented status, keyed by its normalised form ({@see self::key()}). The
     * webhook event names are the only status vocabulary Carrybee documents; the details
     * endpoint's `transfer_status` is assumed to share it and is refused loudly when it does
     * not. Judgement calls, flagged for the owner (they mirror Pathao's):
     *
     *   - `pickup_failed`, `delivery_failed`, `delivery_on_hold` → on_hold: a human is needed,
     *     and the courier usually re-attempts.
     *   - `paid` (COD invoiced) → delivered; the transition table keeps a partially delivered
     *     parcel from being "upgraded" by it.
     *   - `exchange` → delivered (the new item reached the customer).
     *   - `paid_return` → returned (the customer paid the charge and refused the parcel).
     *   - the return leg (`returned`, `returned_at_sorting`, `returned_in_transit`,
     *     `returned_to_merchant`) → returned; the first one wins, later ones are no-ops.
     *   - `updated` (order edited) → booked: informational; the guard refuses a regression.
     *
     * @return array<string, ShipmentStatus>
     */
    public static function statusMap(): array
    {
        return [
            'created' => ShipmentStatus::Booked,
            'updated' => ShipmentStatus::Booked,
            'pickup_requested' => ShipmentStatus::Booked,
            'assigned_for_pickup' => ShipmentStatus::Booked,
            'picked' => ShipmentStatus::PickedUp,
            'pickup_failed' => ShipmentStatus::OnHold,
            'pickup_cancelled' => ShipmentStatus::Cancelled,
            'at_the_sorting_hub' => ShipmentStatus::InTransit,
            'on_the_way_to_central_warehouse' => ShipmentStatus::InTransit,
            'at_central_warehouse' => ShipmentStatus::InTransit,
            'in_transit' => ShipmentStatus::InTransit,
            'received_at_last_mile_hub' => ShipmentStatus::InTransit,
            'assigned_for_delivery' => ShipmentStatus::OutForDelivery,
            'delivery_on_hold' => ShipmentStatus::OnHold,
            'delivered' => ShipmentStatus::Delivered,
            'partial_delivery' => ShipmentStatus::PartiallyDelivered,
            'delivery_failed' => ShipmentStatus::OnHold,
            'returned' => ShipmentStatus::Returned,
            'paid_return' => ShipmentStatus::Returned,
            'exchange' => ShipmentStatus::Delivered,
            'paid' => ShipmentStatus::Delivered,
            'returned_at_sorting' => ShipmentStatus::Returned,
            'returned_in_transit' => ShipmentStatus::Returned,
            'returned_to_merchant' => ShipmentStatus::Returned,
        ];
    }

    /**
     * Every documented webhook event that carries a status (`order.create-failed` names no
     * consignment and is never a status). The status-map test asserts each normalises.
     *
     * @return list<string>
     */
    public static function documentedStatuses(): array
    {
        return [
            'order.created', 'order.updated', 'order.pickup-requested', 'order.assigned-for-pickup',
            'order.picked', 'order.pickup-failed', 'order.pickup-cancelled', 'order.at-the-sorting-hub',
            'order.on-the-way-to-central-warehouse', 'order.at-central-warehouse', 'order.in-transit',
            'order.received-at-last-mile-hub', 'order.assigned-for-delivery', 'order.delivery-on-hold',
            'order.delivered', 'order.partial-delivery', 'order.delivery-failed', 'order.returned',
            'order.paid-return', 'order.exchange', 'order.paid', 'order.returned-at-sorting',
            'order.returned-in-transit', 'order.returned-to-merchant',
        ];
    }

    /** `order.pickup-requested`, `Pickup Requested`, `pickup_requested` → `pickup_requested`. */
    public static function key(string $raw): string
    {
        $key = strtolower(trim($raw));
        $key = (string) preg_replace('/[^a-z0-9]+/', '_', $key);
        $key = trim($key, '_');

        return (string) preg_replace('/^order_/', '', $key);
    }

    public static function normalise(string $raw): ShipmentStatus
    {
        return self::statusMap()[self::key($raw)] ?? throw CarrybeeException::unknownStatus($raw);
    }

    public function canReportPayments(): bool
    {
        return CarrybeeCredentials::resolve($this->provider()) !== null;
    }

    /**
     * Carrybee documents no payments or invoice endpoint. It does send `order.paid` per parcel, and
     * order details carry `invoice_id`, `collected_amount`, `delivery_fee` and `cod_fee`. So the
     * verified webhooks we stored say WHICH parcels were paid and when, and every invoice id and
     * amount is re-queried (rule 24c). `payment_status` has no documented values: not relied on.
     *
     * An invoice is reported only after `payment_import.quiet_minutes` without a new parcel, as its
     * webhooks arrive one by one. A parcel announced later comes as `{invoice}-2`, `-3`, …
     */
    public function paymentsSince(CarbonImmutable $since, KnownCourierPayments $known): iterable
    {
        $receipts = CourierWebhookReceipt::query()
            ->where('provider', CourierWebhookReceipt::providerKey(self::CODE))
            ->where('created_at', '>=', $since->utc())
            ->where('payload->raw_status', self::PAID_EVENT)
            ->orderBy('id')->get(['id', 'payload', 'created_at']);

        $paidAt = [];
        $receivedAt = [];
        foreach ($receipts as $receipt) {
            $id = self::idString($receipt->payload['consignment_id'] ?? null);
            if ($id === null || $known->hasConsignment($id)) {
                continue;
            }
            $body = $receipt->payload['body'] ?? null;
            $paidAt[$id] = self::isoTime(is_array($body) ? ($body['timestamptz'] ?? null) : null) ?? CarbonImmutable::instance($receipt->created_at ?? now());
            $receivedAt[$id] = CarbonImmutable::instance($receipt->created_at ?? now());
        }

        $invoices = [];
        foreach (array_keys($paidAt) as $id) {
            [$invoice, $line] = $this->paidParcel((string) $id);
            if ($invoice === null) {
                Log::warning('courier.carrybee.paid_without_invoice', ['consignment_id' => (string) $id]);

                continue;
            }
            $invoices[$invoice][] = $line;
        }

        $quietSince = CarbonImmutable::now()->subMinutes(max(0, (int) config('couriers.payment_import.quiet_minutes', 120)));
        foreach ($invoices as $invoice => $lines) {
            $times = array_map(static fn (CourierPaymentLine $l): CarbonImmutable => $paidAt[$l->consignmentId], $lines);
            $latest = max(array_map(static fn (CourierPaymentLine $l): CarbonImmutable => $receivedAt[$l->consignmentId], $lines));
            if ($latest->greaterThan($quietSince)) {
                continue;
            }
            $reference = (string) $invoice;
            for ($n = 2; $known->hasReference($reference); $n++) {
                $reference = $invoice.'-'.$n;
            }

            yield new CourierPayment($reference, max($times)->setTimezone('Asia/Dhaka'), $lines);
        }
    }

    /** @return array{0: string|null, 1: CourierPaymentLine} the invoice the parcel was paid on, and its amounts */
    private function paidParcel(string $consignmentId): array
    {
        $response = $this->client()->get('/orders/'.rawurlencode($consignmentId).'/details', 'order details');
        $raw = $response->json('data.transfer_status');
        if (! $response->successful() || ! is_string($raw)) {
            throw CarrybeeException::malformed('order details');
        }
        // A returned parcel has nothing collected; for any other a missing amount is not a zero.
        $collected = self::money($response->json('data.collected_amount'))
            ?? ((self::statusMap()[self::key($raw)] ?? null) === ShipmentStatus::Returned ? Money::zero() : throw CarrybeeException::malformed('order details'));

        return [
            self::idString($response->json('data.invoice_id')),
            new CourierPaymentLine($consignmentId, $collected, self::money($response->json('data.delivery_fee')), self::money($response->json('data.cod_fee'))),
        ];
    }

    /** `GET /orders/{id}/details` by consignment id or merchant ref; null on 404. */
    private function details(string $id): ?CourierStatusResult
    {
        $response = $this->client()->get('/orders/'.rawurlencode($id).'/details', 'order details');

        if ($response->status() === 404) {
            return null;
        }
        if (! $response->successful()) {
            throw new CarrybeeException('Carrybee refused the order details: '.self::errorText($response), CarrybeeException::MALFORMED);
        }

        $raw = $response->json('data.transfer_status');
        if (! is_string($raw) || trim($raw) === '') {
            throw CarrybeeException::malformed('order details');
        }

        $collected = self::money($response->json('data.collected_amount'));
        $reason = $response->json('data.reason');

        return new CourierStatusResult(
            status: self::normalise($raw),
            rawStatus: $raw,
            occurredAt: self::isoTime($response->json('data.updated_at')),
            codCollected: $collected,
            charge: self::money($response->json('data.delivery_fee')),
            consignmentId: self::idString($response->json('data.consignment_id')),
            trackingCode: self::idString($response->json('data.consignment_id')),
            message: is_string($reason) && trim($reason) !== '' ? mb_substr(trim($reason), 0, 255) : null,
        );
    }

    /**
     * The `POST /orders` body, or a refusal reason. City and zone come only from a mapped
     * location; `area_id` is omitted when the mapping is zone-level. The landmark rides in the
     * address (rule 31) or, when that would pass 200 characters, at the head of the note.
     *
     * @return array<string, mixed>|string
     */
    private function orderPayload(ShipmentRequest $r): array|string
    {
        $location = $r->courierLocation;
        if (! self::hasCityAndZone($location)) {
            return CarrybeeException::unmapped()->getMessage();
        }

        $storeId = $this->storeId();
        if ($storeId === null) {
            return 'Carrybee needs a pickup store ID. Add it in courier settings.';
        }

        if (mb_strlen($r->merchantOrderRef) > self::MAX_MERCHANT_REF) {
            return 'Carrybee takes an order reference of under 50 characters.';
        }

        if ($r->weightGrams > self::MAX_WEIGHT_GRAMS) {
            return 'Carrybee takes at most 25 kg per parcel; split this shipment.';
        }

        $cod = $r->codAmount->toDecimal();
        if (preg_match('/^\d+(\.00)?$/', $cod) !== 1) {
            return 'Carrybee collects whole taka only; this cash-on-delivery amount has poisha ('.$cod.').';
        }
        if ((int) $cod > self::MAX_COLLECTABLE) {
            return 'Carrybee collects at most ৳100,000 per parcel.';
        }

        $name = mb_substr(trim($r->recipientName), 0, self::MAX_NAME);
        if (mb_strlen($name) < 2) {
            return 'Carrybee needs a recipient name of at least 2 characters.';
        }

        $phone = self::localPhone($r->recipientPhone);
        if ($phone === null) {
            return 'The recipient phone is not a valid Bangladeshi mobile number.';
        }

        $address = trim($r->addressLine);
        $note = $r->note !== null ? trim($r->note) : '';
        $landmark = $r->landmark !== null ? trim($r->landmark) : '';
        if ($landmark !== '') {
            $withLandmark = $address.', Landmark: '.$landmark;
            if (mb_strlen($withLandmark) <= self::MAX_ADDRESS) {
                $address = $withLandmark;
            } else {
                $note = trim('Landmark: '.$landmark.'. '.$note);
            }
        }
        $address = mb_substr($address, 0, self::MAX_ADDRESS);
        if (mb_strlen($address) < self::MIN_ADDRESS) {
            return 'Carrybee needs an address of at least 10 characters.';
        }

        $payload = [
            'store_id' => $storeId,
            'merchant_order_id' => $r->merchantOrderRef,
            'delivery_type' => self::DELIVERY_NORMAL,
            'product_type' => self::PRODUCT_PARCEL,
            'recipient_phone' => $phone,
            'recipient_name' => $name,
            'recipient_address' => $address,
            'city_id' => (int) $location->externalCityId,
            'zone_id' => (int) $location->externalZoneId,
            'item_weight' => max(1, $r->weightGrams),
            'item_quantity' => min(self::MAX_QUANTITY, max(1, $r->itemCount)),
            'collectable_amount' => (int) $cod,
        ];
        if ($location->externalAreaId !== null && $location->externalAreaId !== '') {
            $payload['area_id'] = (int) $location->externalAreaId;
        }
        $description = trim($r->itemDescription);
        if ($description !== '') {
            $payload['product_description'] = mb_substr($description, 0, self::MAX_TEXT);
        }
        if ($note !== '') {
            $payload['special_instruction'] = mb_substr($note, 0, self::MAX_TEXT);
        }

        return $payload;
    }

    private function client(): CarrybeeClient
    {
        if ($this->client === null) {
            $credentials = CarrybeeCredentials::resolve($this->provider()) ?? throw CarrybeeException::notConfigured();
            $this->client = new CarrybeeClient($this->http, $credentials);
        }

        return $this->client;
    }

    private function storeId(): ?string
    {
        return $this->client()->credentials()->storeId;
    }

    private function provider(): CourierProvider
    {
        return $this->provider ??= CourierProvider::query()->where('code', self::CODE)->first()
            ?? throw new InvalidArgumentException('carrybee: no courier_providers row with code [carrybee].');
    }

    private function weightSurcharge(CourierProvider $provider, int $grams): Money
    {
        $over = $grams - $provider->included_weight_grams;
        if ($over <= 0) {
            return Money::zero();
        }

        return $provider->per_kg_charge->times(intdiv($over + DeliveryChargeResolver::GRAMS_PER_KG - 1, DeliveryChargeResolver::GRAMS_PER_KG));
    }

    /** @phpstan-assert-if-true CourierLocationRef $location */
    private static function hasCityAndZone(?CourierLocationRef $location): bool
    {
        return $location !== null
            && ctype_digit((string) $location->externalCityId)
            && ctype_digit((string) $location->externalZoneId)
            && ($location->externalAreaId === null || $location->externalAreaId === '' || ctype_digit($location->externalAreaId));
    }

    /** E.164 `+8801XXXXXXXXX` (how we store phones, rule 30) → the documented `01XXXXXXXXX`. */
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

    /** Amounts arrive as strings ("83.46"), ints or floats depending on the endpoint. */
    private static function money(mixed $value): ?Money
    {
        if (is_int($value)) {
            return Money::of((string) $value);
        }
        if (is_float($value)) {
            return Money::of(sprintf('%.2F', $value));
        }
        if (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', trim($value)) === 1) {
            return Money::of(trim($value));
        }

        return null;
    }

    /** "ISO 8601 with timezone" — the documented convention for every timestamp. */
    private static function isoTime(mixed $value): ?CarbonImmutable
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value);
        } catch (Throwable) {
            return null;
        }
    }

    /** `message` plus the `causes` field names and rule types of a 422. */
    private static function errorText(Response $response): string
    {
        $message = $response->json('message');
        $text = is_string($message) && $message !== '' ? $message : 'HTTP '.$response->status();

        $causes = $response->json('causes');
        if (is_array($causes)) {
            $flat = [];
            foreach ($causes as $field => $rules) {
                $types = [];
                foreach (is_array($rules) ? $rules : [] as $rule) {
                    if (is_array($rule) && is_string($rule['type'] ?? null)) {
                        $types[] = $rule['type'];
                    }
                }
                $flat[] = $field.($types === [] ? '' : ' ('.implode(', ', $types).')');
            }
            if ($flat !== []) {
                $text .= ': '.implode('; ', $flat);
            }
        }

        return $text;
    }

    /** @return array<string, mixed>|null */
    private static function body(Response $response): ?array
    {
        $json = $response->json();

        return is_array($json) ? $json : null;
    }
}
