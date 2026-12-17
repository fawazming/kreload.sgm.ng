# Rivo Payment Gateway — API Reference & Integration Guide

> **Audience:** any developer or AI coding agent integrating the Rivo payment
> gateway. Framework-agnostic: examples use HTTP/curl plus language-neutral
> pseudocode and a minimal PHP client.
>
> **Provider:** Rivo — a Nigerian Naira (NGN) payment gateway.
> **Base URL (this deployment):** `https://rivo.rayyantech.com.ng/`
> **Primary source:** the vendor's `rivo.txt` API playground export.
>
> Items marked **[inferred]** are reasoned from observed behaviour and are **not**
> explicitly stated in the vendor documentation.

---

## 0. Quick reference

| Method | Path | Purpose |
|---|---|---|
| `POST` | `/api/v1/payment/create` | Create a payment session; returns a checkout URL |
| `GET`  | `/api/v1/payment/status/{reference}` | Poll lifecycle status (lightweight) |
| `GET`  | `/api/v1/payment/{reference}` | Fetch the full session record |
| `POST` | `/api/v1/payment/verify` | **Authoritative** server-side verification |
| `GET`  | `/api/v1/balance` | Settlement balances per receiving account |

**Auth:** every request sends `X-API-KEY: <full key>`.
**Amounts:** in Naira (not kobo).
**Lifecycle statuses:** `PENDING`, `PROCESSING`, `SUCCESS`, `EXPIRED`.

---

## 1. Overview

Rivo exposes a small REST API for collecting payments in Nigerian Naira. It is a
**bank-transfer** flow, not a card-charge API.

```
Client                 Your Backend                     Rivo
  |  create order          |                               |
  |----------------------->|  POST /payment/create         |
  |                        |------------------------------>|
  |                        |<-- reference, authorization_url|
  |<-- checkout URL -------|                               |
  |  open authorization_url in browser (bank transfer)     |
  |------------------------------------------------------->|
  |                        |  POST /payment/verify         |
  |                        |------------------------------>|
  |                        |<-- status: SUCCESS             |
  |<-- grant access -------|                               |
```

The create response includes an `authorization_url` that "guides the customer
through the bank transfer". Treat the redirect as **UX only**: entitlement must be
granted from **server-side verification**, never from a client-side success flag.

---

## 2. Base URL & environment

| Environment | Base URL |
|---|---|
| Rivo (this deployment) | `https://rivo.rayyantech.com.ng/` |
| Vendor illustrative examples | `https://gateway.com` (placeholder only) |

All endpoints are relative to the base URL:

```
{BASE_URL}/api/v1/payment/create
{BASE_URL}/api/v1/payment/status/{reference}
{BASE_URL}/api/v1/payment/{reference}
{BASE_URL}/api/v1/payment/verify
{BASE_URL}/api/v1/balance
```

**Trailing slash:** normalise the base before appending (trim a trailing `/`),
otherwise you get a double slash (`//api/v1/...`).

> **Sandbox:** the vendor export describes a production key
> (`pgsk_live_...`). If a separate `pgsk_test_...` environment is issued, host the
> base URL in configuration and swap it per environment rather than hard-coding.

---

## 3. Authentication

- Header: **`X-API-KEY: <full key>`**
- The key is shown **once** at creation and has the form
  `pgsk_live_xxxxxxxx.secret` (playground sample: `pgsk_live_adf41cbd`).
- Send the **full value**, including the `.secret` suffix. Do not base64-encode it,
  do not use `Bearer`, do not truncate after the prefix.
- There is no token/refresh flow. The header alone authenticates every request.
- **Never ship the key in client/mobile code.** Keep it server-side only.

Observed: `GET /api/v1/balance` with no key returns `HTTP 401`, so auth is enforced
at the gateway edge. **[inferred]** A wrong/expired key returns `401` (sometimes `403`).

---

## 4. Conventions & critical gotchas

1. **Content type:** send `Content-Type: application/json` on all `POST` bodies.
   All responses are JSON.
2. **Amounts are in Naira, not kobo.** `amount: 5000` = ₦5,000.
   - `amount` — order amount.
   - `payable_amount` / `paid_amount` — what the customer actually pays
     (observed `5000 -> 5000.37`, i.e. amount + provider fee).
3. **`status` is overloaded — the #1 implementation trap:**
   - `POST /payment/create` returns **`"status": true`** — a JSON **boolean** (success flag).
   - `GET /payment/status/{reference}` and `POST /payment/verify` return
     **`"status": "SUCCESS"`** — a JSON **string** (lifecycle state).
   - `GET /payment/{reference}` and `GET /balance` return **`"status": true`** (boolean).
   - Do not write one parser that assumes `status` is always a string.
4. **Amount types differ by endpoint:**
   - `create` / `status` / `verify`: numeric (`5000`, `5000.37`).
   - `GET /payment/{reference}`: the nested `session` uses **strings**
     (`"amount": "5000.00"`, `"payable_amount": "5000.37"`).
   Parse defensively (coerce to decimal).
5. **References are gateway-generated** strings, e.g. `PGW202608010001`. You do not
   choose them. Persist them with a **UNIQUE** constraint and handle repeats
   (see §8 Idempotency).
6. **No documented webhook / signature.** Confirmation is pull-based
   (`verify` / `status`) or via a `redirect_url` UX hop. See §10.

---

## 5. Payment lifecycle (state machine)

```
                 create
                   |
                   v
   +----------> PENDING ---------> PROCESSING ---------> SUCCESS
   |              |                     |
   |              +--------------------> EXPIRED
   |                                    (never paid / timed out)
   +------------------------- (new session)
```

| Status | Meaning | Recommended action |
|---|---|---|
| `PENDING` | session created, awaiting transfer | keep polling / retry verify |
| `PROCESSING` | transfer detected, being confirmed | poll briefly |
| `SUCCESS` | confirmed | grant access (idempotently) |
| `EXPIRED` | abandoned/timed out | do **not** grant; create a new session |
| `FAILED` **[inferred]** | failure | do **not** grant; log it |

Polling suggestion: ~5s for the first minute, then back off (10s, 20s, 30s…).
Prefer `verify` for the decisive check.

---

## 6. Endpoints

### 6.1 Create a payment session

`POST /api/v1/payment/create`

Creates a session and returns a checkout URL for the customer.

**Auth:** `X-API-KEY`

**Request body**

```json
{
  "amount": 5000,
  "email": "customer@email.com",
  "redirect_url": "https://your-app.example/payments/callback",
  "idempotency_key": "optional-uuid"
}
```

| Field | Type | Required | Notes |
|---|---|---|---|
| `amount` | number | yes | Naira, `> 0` |
| `email` | string | no | customer email |
| `redirect_url` | string | no | per-transaction redirect after success |
| `idempotency_key` | string | no | prevents duplicate sessions on retry |

**Response `200`**

```json
{
  "status": true,
  "reference": "PGW202608010001",
  "amount": 5000,
  "payable_amount": 5000.37,
  "authorization_url": "https://gateway.com/pay/PGW202608010001",
  "redirect_url": "https://your-app.example/payments/callback"
}
```

| Field | Type | Meaning |
|---|---|---|
| `status` | boolean | `true` = session created |
| `reference` | string | gateway reference — **persist this** |
| `amount` | number | order amount (Naira) |
| `payable_amount` | number | total the customer pays (amount + fee) |
| `authorization_url` | string | send the customer here |
| `redirect_url` | string | echoed back |

**curl**

```bash
curl -sS -X POST "https://rivo.rayyantech.com.ng/api/v1/payment/create" \
  -H "X-API-KEY: pgsk_live_xxx.secret" \
  -H "Content-Type: application/json" \
  -d '{
        "amount": 5000,
        "email": "customer@email.com",
        "redirect_url": "https://your-app.example/payments/callback",
        "idempotency_key": "order-42-v1"
      }'
```

**Notes**
- `idempotency_key`: pass a deterministic value so retries return the same session
  (see §8).
- Persist the session **before** showing the customer the URL.
- Open `authorization_url` in the system browser (or an in-app browser). The
  customer completes a bank transfer there.

---

### 6.2 Poll a payment status

`GET /api/v1/payment/status/{reference}`

**Auth:** `X-API-KEY`

**Response `200`**

```json
{
  "status": "SUCCESS",
  "reference": "PGW202608010001",
  "amount": 5000,
  "paid_amount": 5000.37
}
```

| Field | Type | Notes |
|---|---|---|
| `status` | string | `SUCCESS \| PENDING \| PROCESSING \| EXPIRED` |
| `reference` | string | gateway reference |
| `amount` | number | order amount |
| `paid_amount` | number | amount actually paid |

Use for lightweight polling/UX. For the go/no-go decision, prefer `verify`.

---

### 6.3 Fetch the full session record

`GET /api/v1/payment/{reference}`

**Auth:** `X-API-KEY`

**Response `200`**

```json
{
  "status": true,
  "session": {
    "reference": "PGW202608010001",
    "amount": "5000.00",
    "payable_amount": "5000.37"
  }
}
```

> The vendor example is abbreviated. Per the vendor: "Returns every field of the
> session including the receiving account and timestamps."
> **[inferred]** Additional fields may include `status`, `paid_at`, `created_at`,
> `email`, and a receiving `bank_name` / `account_number` / `account_name`.
> Amounts here are **strings**.

Use for reconciliation and admin views, not as the primary access gate.

---

### 6.4 Verify a payment (authoritative)

`POST /api/v1/payment/verify`

Server-side verification by reference. **This endpoint should gate entitlement.**

**Auth:** `X-API-KEY`

**Request**

```json
{ "reference": "PGW202608010001" }
```

**Response `200`**

```json
{
  "status": "SUCCESS",
  "reference": "PGW202608010001",
  "amount": 5000,
  "paid_amount": 5000.37,
  "email": "customer@email.com"
}
```

| Field | Type | Notes |
|---|---|---|
| `status` | string | `SUCCESS \| PENDING \| PROCESSING \| EXPIRED` |
| `reference` | string | gateway reference |
| `amount` | number | order amount |
| `paid_amount` | number | amount paid |
| `email` | string | customer email used at creation |

**Success check:** `strtoupper(status) === "SUCCESS"`. Treat `PENDING`/`PROCESSING`
as "not yet" and `EXPIRED`/`FAILED` as terminal failure.

**curl**

```bash
curl -sS -X POST "https://rivo.rayyantech.com.ng/api/v1/payment/verify" \
  -H "X-API-KEY: pgsk_live_xxx.secret" \
  -H "Content-Type: application/json" \
  -d '{"reference":"PGW202608010001"}'
```

---

### 6.5 Settlement balances

`GET /api/v1/balance`

**Auth:** `X-API-KEY`

**Response `200`**

```json
{
  "status": true,
  "currency": "NGN",
  "total_received": 5000.37,
  "accounts": [
    {
      "bank_name": "Zenith Bank",
      "account_number": "0123456789",
      "total_received": 5000.37,
      "settled_count": 1
    }
  ]
}
```

Per receiving account. "Balances reflect completed and merchant-notified
sessions." Also useful as a **connectivity/credentials probe**: an unauthenticated
call returns `401`.

---

## 7. Status reference

| Value | Where | Type | Meaning | Action |
|---|---|---|---|---|
| `true` | create, get-session, balance | boolean | request/session succeeded | parse as boolean flag |
| `PENDING` | status, verify | string | awaiting transfer | keep polling / retry verify |
| `PROCESSING` | status, verify | string | transfer detected, confirming | poll briefly |
| `SUCCESS` | status, verify | string | confirmed | grant access (idempotently) |
| `EXPIRED` | status, verify | string | timed out/abandoned | do not grant; new session |
| `FAILED` **[inferred]** | verify | string | failure | do not grant; log |

---

## 8. Idempotency (critical)

`idempotency_key` prevents duplicate sessions when a create call is retried.
Observed behaviour: a repeated `create` with the same key returns the **same
`reference`**.

Recommended key: deterministic per (user, order, time bucket), e.g.

```
idempotency_key = sha256(user_id + "|" + order_id + "|" + YYYYMMDDHH)
```

Database implications:
- The `reference` column must be **UNIQUE**.
- On insert, if the reference already exists, **reuse/update the existing row**
  instead of inserting a duplicate — otherwise you get
  `SQLSTATE[23000] Duplicate entry` (a 500).
- Cache a "reusable pending session" per (user, order) for ~30 minutes and return
  it directly, so a second tap does not create or return a conflicting row.

---

## 9. Verification & security rules

1. **Grant entitlement only after `verify` (or `status`) returns `SUCCESS`.**
2. Verify **server-side**. Never accept a client-side "paid" flag.
3. Confirm the reference **belongs to the current user** and the **amount matches**
   the order before crediting (`amount`/`paid_amount` vs your stored order amount).
4. Make the verify + fulfilment operation **idempotent**: verifying twice must not
   double-fulfil.
5. The `redirect_url` hop and the browser closing are **not** proof of payment.
6. Keep the API key server-side; redact it in logs.

---

## 10. Webhooks, redirects & callbacks

The vendor API documents **only**:

- `redirect_url` — where the customer is sent **after a successful payment** (UX), and
- pull-based `verify` / `status` for confirmation.

There is **no documented webhook, signing secret, or event payload**. Consequences:

- Confirm via `verify` polling (server) and/or a client-triggered "I have paid"
  action that calls your backend verify endpoint.
- If you expose a public callback route, treat it as **untrusted input** after a
  redirect: extract the `reference`, then call `POST /payment/verify` yourself and
  act only on that result.
- If Rivo later adds webhooks, verify their signature and reuse the same idempotent
  "mark successful" routine.

---

## 11. Reference implementation (framework-agnostic)

### 11.1 Gateway interface

```
interface PaymentGateway {
  name(): string
  create(payload): { reference, authorization_url, payable_amount, amount, raw }
  status(reference): object
  verify(reference): object
  isSuccessful(result): bool   // status in {SUCCESS, SUCCESSFUL, PAID}
}
```

### 11.2 Minimal PHP client (curl)

```php
final class RivoClient
{
    public function __construct(
        private string $baseUrl,   // e.g. https://rivo.rayyantech.com.ng/
        private string $apiKey,    // pgsk_live_xxx.secret
        private int $timeout = 30,
    ) {
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    public function create(array $payload): array
    {
        $r = $this->request('POST', '/api/v1/payment/create', [
            'amount'          => (float) $payload['amount'],
            'email'           => $payload['email'] ?? null,
            'redirect_url'    => $payload['redirect_url'] ?? null,
            'idempotency_key' => $payload['idempotency_key'] ?? null,
        ]);

        return [
            'reference'         => $r['reference'] ?? null,
            'authorization_url' => $r['authorization_url'] ?? null,
            'payable_amount'    => $r['payable_amount'] ?? $payload['amount'],
            'amount'            => $r['amount'] ?? $payload['amount'],
            'redirect_url'      => $r['redirect_url'] ?? ($payload['redirect_url'] ?? null),
            'raw'               => $r,
        ];
    }

    public function status(string $reference): array
    {
        return $this->request('GET', '/api/v1/payment/status/' . rawurlencode($reference));
    }

    public function verify(string $reference): array
    {
        return $this->request('POST', '/api/v1/payment/verify', ['reference' => $reference]);
    }

    public function balance(): array
    {
        return $this->request('GET', '/api/v1/balance');
    }

    public function isSuccessful(array $result): bool
    {
        return in_array(
            strtoupper((string) ($result['status'] ?? '')),
            ['SUCCESS', 'SUCCESSFUL', 'PAID'],
            true
        );
    }

    private function request(string $method, string $path, array $body = []): array
    {
        $url = $this->baseUrl . $path;
        $headers = [
            'X-API-KEY: ' . $this->apiKey,
            'Accept: application/json',
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_HTTPHEADER     => $headers,
            CURLOPT_TIMEOUT        => $this->timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
        ]);
        if ($method !== 'GET') {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body, JSON_UNESCAPED_SLASHES));
        }

        $raw      = curl_exec($ch);
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error    = curl_error($ch);
        curl_close($ch);

        if ($raw === false || $error !== '') {
            throw new RuntimeException('Payment provider is unavailable. Please try again.');
        }
        $decoded = json_decode((string) $raw, true);
        if (!is_array($decoded)) {
            throw new RuntimeException('Unexpected response from the payment provider.');
        }
        if ($httpCode >= 400) {
            $message = $decoded['message'] ?? $decoded['error'] ?? 'Payment request failed.';
            throw new RuntimeException(is_string($message) ? $message : 'Payment request failed.');
        }
        return $decoded;
    }
}
```

> Equivalents in other stacks: use any HTTP client that lets you set a custom
> header (`X-API-KEY`) and read the HTTP status. Node: `fetch`/`axios`; Python:
> `requests`; Go: `net/http`; Java: `HttpClient`.

### 11.3 Backend flow (pseudocode)

```
function startPayment(user, order):
    if order already fulfilled: return error 409
    if order.amount <= 0:
        fulfil(order); return { free: true }

    pending = findReusablePendingSession(user, order, maxAgeMinutes=30)
    if pending: return { reference: pending.reference, authorization_url: pending.auth_url, reused: true }

    key = sha256(user.id | order.id | currentHour)
    resp = rivo.create({ amount: order.amount, email: user.email,
                         redirect_url: app.callbackUrl, idempotency_key: key })
    if not resp.reference: return error 502

    session = findSessionByReference(resp.reference)
    if session:                       # provider reused the reference
        updateSession(session, resp)
        return { reference: session.reference, authorization_url: resp.authorization_url, reused: true }

    session = insertPendingSession(user, order, resp)   # UNIQUE(reference)
    return { reference: session.reference, authorization_url: resp.authorization_url }

function confirmPayment(reference):
    session = findSessionByReference(reference)
    if not session: return error 404
    resp = rivo.verify(reference)
    if not isSuccessful(resp):
        if resp.status in {EXPIRED, FAILED}: markFailed(session)
        return { verified: false, status: resp.status }

    if session.status == 'successful':
        return { verified: true, alreadyVerified: true }
    markSuccessful(session, resp)
    fulfil(session.order)             # idempotent: enrol / issue goods
    notifyUser(session)
    return { verified: true }
```

Statuses to store locally: `pending | successful | failed | cancelled | refunded`.

---

## 12. Client/mobile integration notes

- Call **your** backend, never Rivo directly, and never embed the key.
- `openUrl(authorization_url)` opens checkout; the app cannot know the outcome
  from this alone.
- Provide a **"I have paid — confirm"** action that calls your `/payments/verify`.
- Re-check status on app foreground / when returning from the browser
  (`verify` returns `PENDING`/`PROCESSING` until confirmed).
- Handle a missing `authorization_url` with a clear message.
- Be defensive: treat missing response fields as absent; do not assume optional
  keys exist.

---

## 13. Configuration (suggested)

Store these in environment variables / a secrets manager (never in code):

| Variable | Example | Notes |
|---|---|---|
| `RIVO_BASE_URL` | `https://rivo.rayyantech.com.ng/` | trimmed of trailing `/` |
| `RIVO_API_KEY` | `pgsk_live_xxxxxxxx.secret` | full key incl. `.secret` |
| `RIVO_WEBHOOK_SECRET` | *(reserved)* | no vendor webhook documented yet |
| `APP_URL` / callback base | `https://your-app.example` | for building `redirect_url` |

Rules:
- Keep the provider name configurable (e.g. `PAYMENT_PROVIDER=rivo`) so the gateway
  can be swapped without code changes.
- Normalise the provider name (trim + lowercase) and fail with a **clear** error
  for unknown providers, rather than a generic 500.
- Set debug/verbose error output **off** in production so PHP warnings (or the
  equivalent) never corrupt JSON responses.

---

## 14. Testing

### 14.1 Connectivity & credentials probe (read-only)

```bash
# No key -> 401 means the endpoint is up and auth is enforced
curl -s -o /dev/null -w "%{http_code}\n" https://rivo.rayyantech.com.ng/api/v1/balance
```

### 14.2 Local mock (no real money)

A small HTTP server that mimics Rivo is enough to exercise the full flow:

```php
<?php // mock: POST /api/v1/payment/create
header('Content-Type: application/json');
echo json_encode([
  'status' => true,
  'reference' => 'PGW202601010001',
  'amount' => 5000,
  'payable_amount' => 5000.37,
  'authorization_url' => 'https://gateway.example/pay/PGW202601010001',
  'redirect_url' => 'https://your-app.example/payments/callback',
]);
```

Point `RIVO_BASE_URL` at the mock and drive your own create/verify endpoints. Make
the mock also answer `/payment/status/{ref}`, `/payment/verify`, and `/balance`.

### 14.3 End-to-end checklist

- [ ] `create` returns a `reference` and `authorization_url`.
- [ ] Repeated `create` with the same `idempotency_key` returns the **same**
      reference and does **not** raise a duplicate-key error.
- [ ] `verify` on a `PENDING` session does **not** grant access.
- [ ] `verify` on `SUCCESS` grants access exactly once, even if called twice.
- [ ] Unknown provider yields a clear error (not a generic 500).
- [ ] Invalid key → surfaced message; provider outage → 502, no access granted.
- [ ] Amount is compared with the stored order amount before crediting.

---

## 15. Error handling

The vendor API does not publish an error schema. Handle generically:

| HTTP | Likely cause | Handling |
|---|---|---|
| `400` | bad/missing body (e.g. `amount <= 0`) | fix request; surface message |
| `401` / `403` | missing/invalid API key | do not retry blindly; check the key |
| `404` | unknown reference / wrong base URL | verify reference; check base URL/path |
| `422` | validation error | surface to caller |
| `429` | rate limited | exponential backoff + retry |
| `5xx` | provider outage | retry with backoff; do not grant access |

Assume error bodies look like `{"message": "..."}` or `{"error": "..."}` (possibly
arrays). Read `message`, then `error`, then fall back to a generic string.
**Never** treat a non-2xx response as success.

---

## 16. Pitfalls & edge cases

1. **`status` type overload** (boolean vs string) — §4.3.
2. **Amount types differ per endpoint** (numbers vs strings in `GET /payment/{reference}`).
3. **Idempotent create returns the same reference** — must not violate a UNIQUE index.
4. **Trailing slash / double `/api/v1`** if the base is misconfigured with the path.
5. **Key format** must include the full value (`.secret`).
6. **No webhook** — do not assume asynchronous confirmation exists.
7. **Timeouts / IPv6** — pin a sane connect timeout and surface a retryable error.
8. **Fees** — store both `amount` (order) and `payable_amount`/`paid_amount`.
9. **Currency** — assume `NGN`; no currency field is documented for `create`.
10. **Never log the API key.**

---

## 17. Field reference (appendix)

### Create request
| Field | Type | Required | Description |
|---|---|---|---|
| `amount` | number | yes | Naira, `> 0` |
| `email` | string | no | customer email |
| `redirect_url` | string | no | post-success redirect |
| `idempotency_key` | string | no | dedupe key |

### Create response
| Field | Type | Description |
|---|---|---|
| `status` | boolean | `true` on success |
| `reference` | string | persist (UNIQUE) |
| `amount` | number | order amount |
| `payable_amount` | number | amount + fee |
| `authorization_url` | string | checkout URL |
| `redirect_url` | string | echoed redirect |

### Status / Verify response
| Field | Type | Description |
|---|---|---|
| `status` | string | `SUCCESS \| PENDING \| PROCESSING \| EXPIRED` |
| `reference` | string | gateway reference |
| `amount` | number | order amount |
| `paid_amount` | number | amount paid |
| `email` | string | (verify only) customer email |

### Get session response
| Field | Type | Description |
|---|---|---|
| `status` | boolean | `true` on success |
| `session` | object | full record (strings for amounts) |

### Balance response
| Field | Type | Description |
|---|---|---|
| `status` | boolean | `true` on success |
| `currency` | string | `NGN` |
| `total_received` | number | total |
| `accounts[]` | array | `bank_name`, `account_number`, `total_received`, `settled_count` |

---

## 18. FAQ

**Can I charge cards?** Not via this API. Sessions produce a bank-transfer
`authorization_url`.

**How do I know payment succeeded?** `POST /api/v1/payment/verify` returning
`status: "SUCCESS"` (or `GET /payment/status/{reference}`). Do it server-side.

**Is there a webhook?** Not documented. Use verify/polling; if one is added, verify
its signature and reuse the idempotent success routine.

**Why a duplicate-entry error?** You inserted a second row for a reference the
provider reused (idempotency). Reuse the existing row instead.

**What amounts do I store?** `amount` (order) and `payable_amount`/`paid_amount`
(customer total incl. fee).

**What if the customer never pays?** Status stays `PENDING` then `EXPIRED`; never
grant access; require a new session.

**`status` came back `true` — why isn't it a string?** `create` and the
session/balance endpoints return a boolean success flag; only `status` and
`verify` return the lifecycle string. See §4.3.

---

## 19. Implementation checklist (for AI agents)

1. Create a `PaymentGateway` abstraction; implement a Rivo adapter using the
   endpoints above; keep it behind config so providers can be swapped.
2. Add config: `RIVO_BASE_URL` (trimmed), `RIVO_API_KEY`, provider switch.
3. Model a `payments` record with nullable metadata and a **UNIQUE** `reference`.
4. Implement `initialize(user, order)` with: already-fulfilled check, free path,
   reusable-pending reuse, deterministic `idempotency_key`, reference reuse, and
   duplicate-safe insert.
5. Implement `verify(reference)` that always re-grades server-side and is idempotent.
6. Never grant access on redirect alone; compare amounts and ownership.
7. Handle all listed error codes; return clear, non-generic errors.
8. Test against a mock before pointing at the live base URL; run the §14.3 checklist.
