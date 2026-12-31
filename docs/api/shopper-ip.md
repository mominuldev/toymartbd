# Signed shopper IP — `X-Shopper-IP` (audit S-4, owner decision 2026-12-21)

Every storefront request reaches the API from the Next.js **server**, so the request IP is the
shopper only while that server sits in `TRUSTED_PROXIES` — which Vercel's changing egress IPs do
not allow. Without it every shopper behind one egress IP shares one rate-limit bucket (one
abuser locks out the shop's OTP, sign-in, tracking, coupon and cart limits). So the storefront
server signs the shopper's IP and the API believes it only when the signature verifies.

## Header contract

Sent by the storefront **server** (Server Components / Route Handlers, rule 28) on every API call
made on behalf of a shopper. Never from the browser; the secret never reaches it.

| Header | Value |
|---|---|
| `Authorization` | `Bearer <storefront server token>` (`php artisan toymart:storefront-token`) — the headers are ignored on any other token |
| `X-Shopper-IP` | the shopper's IP as text, IPv4 (`203.0.113.7`) or IPv6 (`2001:db8::1`), exactly as signed. On Vercel: the first entry of the incoming `x-forwarded-for` (or `x-real-ip`) |
| `X-Shopper-IP-Timestamp` | Unix time in **seconds** when the server signed it (decimal digits) |
| `X-Shopper-IP-Signature` | lowercase hex `HMAC-SHA256(key = STOREFRONT_SHOPPER_IP_SECRET, message = "<ip>\n<timestamp>")` — the IP, one line feed (`\n`, 0x0A), the timestamp; no trailing newline |

```ts
// lib/api.ts (storefront, server-only)
import { createHmac } from 'node:crypto';
const ts = Math.floor(Date.now() / 1000).toString();
const sig = createHmac('sha256', process.env.STOREFRONT_SHOPPER_IP_SECRET!).update(`${ip}\n${ts}`).digest('hex');
headers['X-Shopper-IP'] = ip; headers['X-Shopper-IP-Timestamp'] = ts; headers['X-Shopper-IP-Signature'] = sig;
```

## What the API does (`App\Http\Support\ShopperContext`)

- Uses `X-Shopper-IP` only when **all** hold: the secret is configured (≥ 32 characters), the IP
  parses, the timestamp is within `STOREFRONT_SHOPPER_IP_WINDOW` seconds of now (default 60,
  either side), the signature matches (constant-time compare), and the bearer token is the
  storefront server's own (`storefront-server` token of the service account, not expired).
- Otherwise — any of those fails, or the headers are absent — it silently falls back to the
  request IP, exactly the behaviour before. No error is returned, so a mis-signed request still
  works; it just shares the server's bucket.
- The secret, the signature and the headers are never logged.
- `/storefront/account/*` calls made with a **customer's** bearer token are not the server token,
  so the headers are ignored there; those limits that matter (`account-password`, the
  idempotency principal) already key by the signed-in customer.
- Cached ISR reads (no shopper) send no headers and get the server's own budget
  (`STOREFRONT_SERVER_PER_MINUTE`, 2,400/min): a GET with the storefront server's token and no
  verified shopper IP. Recognised by the token since 2027-01-01, because behind Cloudflare the older
  test (a trusted proxy that sends no `X-Forwarded-For`) can never pass.
- So a shopper's own GET that arrives **unsigned** also counts against the server's budget. Keep the
  secret set on both sides; writes never use that budget.

Routed through it: the `storefront` group limiter and every shopper limiter (`coupon`,
`cart-contact`, `otp`, `otp-ip`, `otp-verify`, `password-login`, `account-password`, `checkout`,
`search-suggest`, `order-track`, `order-lookup`, `contact-message`, `live-chat-*`,
`recommendation-events`, `reviews`), the IP passed to OTP issue (customer sign-in, sign-up and
password reset), the IP stored on a placed order (`CheckoutRequest`), the IP on server-side
purchase tracking (it wins over the unsigned `client.ip` body field), and the idempotency
principal. Not routed: admin, `login`, `two-factor`, `health`, `webhooks` (no shopper there).

## Idempotency principal (audit S-8)

All shoppers share the storefront server's one token, so a storefront `Idempotency-Key` is
scoped by the token's user **plus** a hash of the shopper's `X-Cart-Token` / `X-Wishlist-Token`
when sent: two shoppers whose keys collide never replay each other's response. Unauthenticated
requests are scoped by the shopper IP above.

## Configuration

| Env | |
|---|---|
| `STOREFRONT_SHOPPER_IP_SECRET` | ≥ 32 characters (`openssl rand -hex 32`); the same value in the storefront's server-only env. Missing in production → `ProductionSafety` logs critical at boot and `toymart:launch:check` fails `security.shopper_ip_secret` (A8b) |
| `STOREFRONT_SHOPPER_IP_WINDOW` | seconds, default 60 |

Rotation: set the new secret on both sides in the same deploy window; during the gap requests
fall back to the request IP (no outage, only coarser limits).
