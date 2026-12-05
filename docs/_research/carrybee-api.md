# Carrybee Developers API v2.0 — captured reference

> Captured 2026-12-05 from the signed-in merchant portal, `https://merchant.carrybee.com/webhook/documentation` (the page needs a merchant login; it 403s otherwise). This is the provider's **official, published** API — API keys, not portal credentials (rule 24a). Verbatim page text below; account and business identifiers removed.

## Gaps the page does not document

- **Webhook authenticity** is a plain shared secret in `X-CB-Webhook-Integration-Header`, not an HMAC over the body (same class as Pathao, rule 24c): treat a webhook as a trigger to re-query `GET /orders/{id}/details`, never as authoritative about money.
- **`transfer_status` values** returned by order details are not enumerated (shown as `"string"`). The webhook event names are the only documented status vocabulary.
- **Delivery-charge / price calculation**: no endpoint. The fee arrives only on the create-order response and `order.created`/`order.updated` webhooks.
- **Sandbox fixtures**: the page shows schemas with placeholder values; responses in our fixtures are hand-authored from it.
- Retry policy, timeout and IP allowlist for webhooks: not stated.

---

```text
Carrybee Developers' API v2.0 — the complete guide to integrating shipments, tracking and webhooks.

Introduction
Getting started
Authentication
Environments
Request headers
Responses & errors
Conventions
Location
Stores
Orders
Reverse Pickup
Exchange
Webhooks
Webhook events
Introduction

The Carrybee Delivery API lets merchants create and track shipments, manage stores, handle reverse pickups and exchanges, and receive near real-time status updates via webhooks. All requests are JSON over HTTPS.

This page is a complete reference. For runnable, language-specific code samples use the API Reference, and to get started fast follow the Quick Setup.

Getting started
Grab your API credentials (Production + Sandbox).
Send the authentication headers with every request.
Create a pickup store, then place an order against it.
Track the order, or register a webhook to receive updates automatically.
Test in Sandbox, then switch to Production credentials to go live.
Authentication

Every endpoint is authenticated with three values issued per business and per environment: Client-ID, Client-Secret and Client-Context. Find them on the API Credentials page. Keep the secret server-side.

Environments

Two isolated environments, each with its own credentials and base URL:

Environment	Base URL
Production	https://developers.carrybee.com
Sandbox	https://sandbox.carrybee.com
Request headers

Attach these to every request (the Content-Type is required for POST/PUT):

Copy
Client-ID: <your-client-id>
Client-Secret: <your-client-secret>
Client-Context: <your-client-context>
Content-Type: application/json
Responses & errors

Successful responses return JSON for the resource. Errors share a consistent shape:

Standard error

Copy
1	{
2	  "error": true,
3	  "message": "descriptive error message"
4	}

Validation error (422)

Copy
1	{
2	  "error": true,
3	  "message": "Validation error",
4	  "causes": {
5	    "field_name": [
6	      {
7	        "type": "validation_type",
8	        "attribute": {}
9	      }
10	    ]
11	  }
12	}
200	Success
201	Created
202	Accepted (queued / async)
404	Not found
422	Validation error (see causes)
4xx / 5xx	Client / server error
Conventions

Common field values and units used across the API:

delivery_type	1 = Normal, 2 = Express
product_type	1 = Parcel, 2 = Book, 3 = Document
item_weight	grams, 1 – 25,000
item_quantity	1 – 200
collectable_amount	Taka, 0 – 100,000
timestamps	ISO 8601 with timezone
Location

Look up cities, zones and areas for delivery operations.

GET
/api/v2/cities

Retrieves available cities for delivery operations.

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "City list fetched successfully",
4	  "data": {
5	    "cities": [
6	      {
7	        "id": 1,
8	        "name": "Bagerhat"
9	      },
10	      {
11	        "id": 14,
12	        "name": "Dhaka"
13	      }
14	    ]
15	  }
16	}
GET
/api/v2/cities/{city_id}/zones

Fetches zones within a specified city.

PARAMETERS

city_id	integer	required

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "Zone list fetched successfully",
4	  "data": {
5	    "zones": [
6	      {
7	        "id": 10,
8	        "name": "Gulshan",
9	        "city_id": 1
10	      }
11	    ]
12	  }
13	}
GET
/api/v2/cities/{city_id}/zones/{zone_id}/areas

Retrieves areas within a zone.

PARAMETERS

city_id	integer	required
zone_id	integer	required

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "Area list fetched successfully",
4	  "data": {
5	    "areas": [
6	      {
7	        "id": 100,
8	        "name": "Gulshan 1",
9	        "zone_id": 10
10	      }
11	    ]
12	  }
13	}
GET
/api/v2/area-suggestion

Searches for areas, zones, or cities by partial text match.

PARAMETERS

search	string	required · minimum 3 characters

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "Suggested area",
4	  "data": {
5	    "items": [
6	      {
7	        "city_id": 14,
8	        "city_name": "Dhaka",
9	        "zone_id": 151,
10	        "zone_name": "Uttara sector 6",
11	        "area_id": 5100,
12	        "area_name": "Alal Avenue"
13	      }
14	    ]
15	  }
16	}
POST
/api/v2/address-details

Resolves an address string to city and zone identifiers.

PARAMETERS

query	string	required · minimum 10 characters

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "Address details",
4	  "data": {
5	    "city_id": 14,
6	    "zone_id": 286
7	  }
8	}
Stores

Create and list merchant pickup stores.

POST
/api/v2/stores

Creates a new merchant store.

PARAMETERS

name	string	required · 3–30 chars
contact_person_name	string	required · 3–30 chars
contact_person_number	string	required · valid phone
contact_person_secondary_number	string	optional · phone
address	string	required · 3–100 chars
city_id	integer	required
zone_id	integer	required
area_id	integer	required
lat	number	optional
lng	number	optional

RESPONSE
201 CREATED

Copy
1	{
2	  "error": false,
3	  "message": "Store created successfully",
4	  "data": null
5	}
GET
/api/v2/stores

Lists all stores for the authenticated merchant.

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "Store list",
4	  "data": {
5	    "stores": [
6	      {
7	        "id": "string",
8	        "name": "string",
9	        "contact_person_name": "string",
10	        "contact_person_number": "string",
11	        "address": "string",
12	        "city_id": 0,
13	        "zone_id": 0,
14	        "area_id": 0,
15	        "is_active": true,
16	        "is_approved": true,
17	        "is_default_pickup_store": true,
18	        "is_default_return_store": false,
19	        "pending_count": 0
20	      }
21	    ]
22	  }
23	}
Orders

Create single or bulk shipment orders, track and cancel them.

POST
/api/v2/orders

Creates a single shipment order. Delivery types: 1=Normal, 2=Express. Product types: 1=Parcel, 2=Book, 3=Document.

PARAMETERS

store_id	string	required
merchant_order_id	string	optional · < 50 chars
delivery_type	integer	required · 1=Normal, 2=Express
product_type	integer	required · 1=Parcel, 2=Book, 3=Document
recipient_phone	string	required · valid phone
recipient_secendary_phone	string	optional · phone
recipient_name	string	required · 2–99 chars
recipient_address	string	required · 10–200 chars
city_id	integer	optional
zone_id	integer	optional
area_id	integer	optional
special_instruction	string	optional · < 255 chars
product_description	string	optional · < 255 chars
item_weight	integer	required · grams, 1–25000
item_quantity	integer	optional · 1–200
collectable_amount	integer	optional · Taka, 0–100000
is_closed_box	boolean	optional · default false
is_exchange	boolean	optional · default false

RESPONSE
201 CREATED

Copy
1	{
2	  "error": false,
3	  "message": "Order created successfully",
4	  "data": {
5	    "order": {
6	      "consignment_id": "string",
7	      "store_id": "string",
8	      "merchant_order_id": "string",
9	      "collectable_amount": "string",
10	      "cod_fee": 15,
11	      "delivery_fee": "string"
12	    }
13	  }
14	}
POST
/api/v2/orders-bulk

Creates multiple orders in a batch. Webhooks are sent for each result. Validation errors are keyed by position (e.g. "0.city_id").

REQUEST BODY (ARRAY)

Copy
1	[
2	  {
3	    "store_id": "string",
4	    "merchant_order_id": "order-1",
5	    "delivery_type": 1,
6	    "product_type": 1,
7	    "recipient_phone": "01800000000",
8	    "recipient_name": "Karim",
9	    "recipient_address": "House 5, Road 3, Banani",
10	    "city_id": 1,
11	    "zone_id": 10,
12	    "item_weight": 500,
13	    "collectable_amount": 1500
14	  }
15	]

RESPONSE
202 ACCEPTED

Copy
1	{
2	  "error": false,
3	  "message": "Accepted for processing",
4	  "data": null
5	}
GET
/api/v2/orders/{consignment_id}/details

Retrieves detailed order status and information. Accepts the Carrybee consignment ID or the merchant tracking ID.

PARAMETERS

consignment_id	string	required · minimum 3 chars

RESPONSE

Copy
1	{
2	  "error": false,
3	  "message": "Order details",
4	  "data": {
5	    "transfer_status": "string",
6	    "store_id": "string",
7	    "consignment_id": "string",
8	    "merchant_order_id": "string",
9	    "recipient_name": "string",
10	    "recipient_phone": "string",
11	    "recipient_secondary_phone": "string",
12	    "recipient_address": "string",
13	    "collectable_amount": "string",
14	    "collected_amount": "string",
15	    "cod_fee": 15,
16	    "delivery_fee": "string",
17	    "attempt": 1,
18	    "reason": "string",
19	    "invoice_id": "string",
20	    "payment_status": "string",
21	    "updated_at": "2025-07-30T10:11:12+00:00"
22	  }
23	}
POST
/api/v2/orders/{consignment_id}/cancel

Cancels an existing order.

PARAMETERS

consignment_id	string	required
cancellation_reason	string	required · < 200 chars

RESPONSE
202 ACCEPTED

Copy
1	{
2	  "error": false,
3	  "message": "Cancellation confirmed",
4	  "data": null
5	}
Reverse Pickup

Create return shipments — standalone or from an existing delivered order.

POST
/api/v2/orders/reverse-pickup

Creates a reverse pickup request (return shipment).

PARAMETERS

store_id	string	required
merchant_order_id	string	optional
product_type	integer	required · 1=Parcel, 2=Book, 3=Document
customer_phone	string	required · valid phone
customer_secondary_phone	string	optional · phone
customer_name	string	required · 2–99 chars
customer_address	string	required · 10–200 chars
city_id	integer	required
zone_id	integer	required
area_id	integer	optional
item_weight	integer	required · grams, 1–25000
item_quantity	integer	optional · 1–200
product_value	integer	optional · 1–100000
product_description	string	optional · < 255 chars
special_instruction	string	optional · < 255 chars

RESPONSE
201 CREATED

Copy
1	{
2	  "error": false,
3	  "message": "Reverse pickup created",
4	  "data": {
5	    "consignment_id": "string",
6	    "store_id": "string",
7	    "merchant_order_id": "string",
8	    "delivery_fee": "string"
9	  }
10	}
POST
/api/v2/orders/{consignment_id}/reverse-pickup

Creates a reverse pickup from an existing order. The referenced order must be "delivered" or "partially delivered". Omitted fields fall back to the reference order values.

PARAMETERS

consignment_id	string	required
store_id	string	optional · optional — defaults to reference order
merchant_order_id	string	optional · < 50 chars
customer_phone	string	optional · optional — defaults to reference order
customer_secondary_phone	string	optional · phone
customer_name	string	optional · 2–99 chars
customer_address	string	optional · 10–200 chars
city_id	integer	optional · optional — defaults to reference order
zone_id	integer	optional · optional — defaults to reference order
area_id	integer	optional
item_weight	integer	optional · grams, 1–25000
item_quantity	integer	optional · 1–200
product_value	integer	optional · 1–100000
product_description	string	optional · < 255 chars
special_instruction	string	optional · < 255 chars

RESPONSE
201 CREATED

Copy
1	{
2	  "error": false,
3	  "message": "Reverse pickup created",
4	  "data": {
5	    "consignment_id": "string",
6	    "store_id": "string",
7	    "merchant_order_id": "string",
8	    "delivery_fee": "string"
9	  }
10	}
Exchange

Create an exchange order from a delivered shipment.

POST
/api/v2/orders/{consignment_id}/exchange

Creates an exchange order from a delivered shipment. The new consignment ID is prefixed with "EX".

PARAMETERS

consignment_id	string	required
merchant_order_id	string	optional · < 50 chars
collectable_amount	integer	optional · Taka, 0–100000
item_quantity	integer	optional · default 1
item_weight	integer	optional · grams, 1–25000
product_description	string	optional · < 255 chars
special_instruction	string	optional · < 255 chars

RESPONSE
201 CREATED

Copy
1	{
2	  "error": false,
3	  "message": "Exchange order created",
4	  "data": {
5	    "order": {
6	      "consignment_id": "EX1212124433",
7	      "store_id": "string",
8	      "merchant_order_id": "string",
9	      "collectable_amount": "string",
10	      "cod_fee": 15,
11	      "delivery_fee": "string"
12	    }
13	  }
14	}
Webhooks

Register a webhook URL to receive a POST for every status change instead of polling. Carrybee includes a secret in the X-CB-Webhook-Integration-Header header so you can verify requests. Configure it on the Webhook Integration page.

Your endpoint must:

Be reachable and resolve within 3 redirections.
Use a valid SSL certificate (for HTTPS) and respond within the timeout.
Return status code 202 for the integration event.
Echo back the X-CB-Webhook-Integration-Header with the exact secret value.
Webhook events

Events you can subscribe to, with the payload your endpoint receives:

Order Created
order.created
Copy
1	{
2	    "event": "order.created",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "collectable_amount": 1500,
8	    "cod_fee": 15,
9	    "delivery_fee": 83.46
10	}
Order Create Failed
order.create-failed
Copy
1	{
2	    "event": "order.create-failed",
3	    "store_id": "a1b2c3d4",
4	    "merchant_order_id": "order-1234",
5	    "timestamptz": "2025-07-30T10:11:12+00:00",
6	    "position": 1,
7	    "reason": "This field contains failing reason(s)",
8	    "causes": {
9	        "recipient_phone": [
10	            {
11	                "type": "required"
12	            }
13	        ],
14	        "recipient_secondary_phone": [
15	            {
16	                "type": "phone"
17	            }
18	        ]
19	    }
20	}
Order Updated
order.updated
Copy
1	{
2	    "event": "order.updated",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "collectable_amount": 1500,
8	    "cod_fee": 15,
9	    "delivery_fee": 83.46
10	}
Pickup Requested
order.pickup-requested
Copy
1	{
2	    "event": "order.pickup-requested",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Assigned For Pickup
order.assigned-for-pickup
Copy
1	{
2	    "event": "order.assigned-for-pickup",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Picked
order.picked
Copy
1	{
2	    "event": "order.picked",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Pickup Failed
order.pickup-failed
Copy
1	{
2	    "event": "order.pickup-failed",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Pickup Cancelled
order.pickup-cancelled
Copy
1	{
2	    "event": "order.pickup-cancelled",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
At The Sorting Hub
order.at-the-sorting-hub
Copy
1	{
2	    "event": "order.at-the-sorting-hub",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
On The Way To Central Warehouse
order.on-the-way-to-central-warehouse
Copy
1	{
2	    "event": "order.on-the-way-to-central-warehouse",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
At Central Warehouse
order.at-central-warehouse
Copy
1	{
2	    "event": "order.at-central-warehouse",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
In Transit
order.in-transit
Copy
1	{
2	    "event": "order.in-transit",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Received At Last Mile Hub
order.received-at-last-mile-hub
Copy
1	{
2	    "event": "order.received-at-last-mile-hub",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Assigned For Delivery
order.assigned-for-delivery
Copy
1	{
2	    "event": "order.assigned-for-delivery",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "attempt": 1,
8	    "agent_name": "Rahim Uddin",
9	    "agent_phone": "01700000000"
10	}
Delivery On Hold
order.delivery-on-hold
Copy
1	{
2	    "event": "order.delivery-on-hold",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "attempt": 1,
8	    "reason": "This field may or may not contain data",
9	    "remarks": "This field may or may not contain data"
10	}
Delivered
order.delivered
Copy
1	{
2	    "event": "order.delivered",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "collected_amount": 60,
8	    "attempt": 1,
9	    "remarks": "This field may or may not contain data"
10	}
Partial Delivery
order.partial-delivery
Copy
1	{
2	    "event": "order.partial-delivery",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "collected_amount": 60,
8	    "attempt": 1,
9	    "reason": "This field may or may not contain data",
10	    "remarks": "This field may or may not contain data"
11	}
Delivery Failed
order.delivery-failed
Copy
1	{
2	    "event": "order.delivery-failed",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "attempt": 1,
8	    "reason": "This field may or may not contain data",
9	    "remarks": "This field may or may not contain data"
10	}
Returned
order.returned
Copy
1	{
2	    "event": "order.returned",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "reason": "This field may or may not contain data",
8	    "remarks": "This field may or may not contain data"
9	}
Paid Return
order.paid-return
Copy
1	{
2	    "event": "order.paid-return",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "collected_amount": 60,
8	    "attempt": 1,
9	    "reason": "This field may or may not contain data",
10	    "remarks": "This field may or may not contain data"
11	}
Exchange
order.exchange
Copy
1	{
2	    "event": "order.exchange",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00",
7	    "collected_amount": 60,
8	    "reason": "This field may or may not contain data",
9	    "remarks": "This field may or may not contain data"
10	}
Paid
order.paid
Copy
1	{
2	    "event": "order.paid",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "invoice_id": "IX212124433",
6	    "merchant_order_id": "order-1234",
7	    "timestamptz": "2025-07-30T10:11:12+00:00"
8	}
Returned At Sorting
order.returned-at-sorting
Copy
1	{
2	    "event": "order.returned-at-sorting",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Returned In Transit
order.returned-in-transit
Copy
1	{
2	    "event": "order.returned-in-transit",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}
Returned To Merchant
order.returned-to-merchant
Copy
1	{
2	    "event": "order.returned-to-merchant",
3	    "store_id": "a1b2c3d4",
4	    "consignment_id": "FX1212124433",
5	    "merchant_order_id": "order-1234",
6	    "timestamptz": "2025-07-30T10:11:12+00:00"
7	}```
