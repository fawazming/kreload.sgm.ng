# GladTidings Infrastructure API map (verified)

Source: GladTidingsDataDoc Postman collection and live public plans endpoint checked during implementation. Base URL: `https://www.gladtidingsdata.com` (configurable in Admin → Settings → GladTidings). Never commit real tokens.

## Authentication

```
Authorization: Token <api-token>
Content-Type: application/json
Accept: application/json
```

Auth scheme is selectable in Settings (`Token`, `Bearer`, raw) for flexibility. The public plans endpoint does not require auth.

## Endpoints implemented

| Purpose | Method | Path | Auth | Notes |
|---|---|---|---|---|
| Plans catalogue | GET | `/api/services/` | No | Response `{data_plans:[{name,items:[...]}]}`. Item fields include `id` / `dataplan_id`, `network`, `plan_type`, `plan_network`, `month_validate`, `plan`, `plan_amount`, `api_price`, plus price fields such as `Affilliate_price`, `TopUser_price`, `superuser_price`, `gold_price`. |
| Buy data | POST | `/api/data/` | Yes | Body `{network, mobile_number, plan, Ported_number}`. `network` 1=MTN, 2=Airtel, 3=Glo, 4=9mobile. Success returns HTTP 201 with payload including `id`, `ident`, `Status`, `plan_name`, `api_response`. **Never auto-retry after timeout/5xx.** |
| Requery status | GET | `/api/data/requery/{ident}` | Yes | `ident` is the provider reference from the purchase response (stored as `orders.provider_reference`). Maps to `GET {base}{gladtidings_data_status_path}{ident}`. |
| User/connection test | GET | `/api/user/` | Yes | Used for Admin "Test connection". |
| Wallet summary | GET | `/api/v2/Wallet_summary/` | Yes | Also documented as POST. Not required for customer flow. |

Path prefixes, base URL, connect/total timeouts and auth scheme are admin-configurable.

## Launch plan (verified live)

- Provider plan ID: **265**
- Name: **MTN AWOOF** (`plan` = `10GB`, type AWOOF)
- Network: **1 (MTN)**
- Validity: **1DAY** (stored as `month_validate`)
- `plan_amount`: `300.0` ₦ (base/fallback)
- `api_price`: `250` ₦ (default provider cost source; 25000 kobo)
- Other 10GB plans exist live; plan 265 is pinned/featured by settings `launch_plan_id=265`, `featured_plan_ids=265`. If the live catalogue changes, plan 265 is kept active during sync.

The seed fallback uses provider cost ₦250.00 (25000 kobo) if the live catalogue has not been synced yet. After a sync, provider cost is taken from the configured `provider_price_source` field, falling back to `plan_amount`.

## Status mapping

| GladTidings raw status (case-insensitive) | Local status | Wallet effect |
|---|---|---|
| `successful`, `success`, `completed`, `delivered` | `successful` | Debit stays; final (never downgraded) |
| `pending`, `processing`, `initiated` | `pending` | Debit stays; requery later |
| `failed`, `fail`, `cancelled`, `canceled`, `rejected` | `failed` | Exactly one automatic refund (`refund:{merchant_ref}`) |
| `reversed`, `refunded` | `reversed` | Exactly one automatic refund |
| Unknown/missing status | `unknown` | Debit stays; requery later, no auto-refund |
| Transport timeout / HTTP 5xx / malformed body after POST | `unknown` (returns `failed` only for pre-submission 4xx/malformed 200 where request is clearly rejected) | No auto-refund while uncertain |

A successful order is final. Only `pending` and `unknown` orders are requeried (CLI `bin/reconcile-orders.php`, Admin → Health → Reconcile, or admin order detail). Requery uses `provider_reference` and never re-debits. Provider responses are stored sanitized (`client_ip` stripped), and authorization headers/tokens are never stored or displayed.

## Mock mode

Settings → Provider → Mode = `Mock` (`provider_mode=mock`). Mock purchase outcomes are driven by setting `mock_outcome` (`successful`, `pending`, `failed`, `reversed`, `unknown`) and requery outcome by `mock_requery_status`. Mock mode makes no network calls. It exists for demos and tests; switch to Live before accepting real orders.

## Unknowns / not implemented

- **Airtime, cable TV, electricity**: no verified endpoints or permissions; not exposed.
- **Webhooks**: no verified signed webhook contract; no public purchase webhook is enabled. Status is resolved by authenticated requery.
- **Provider-price field naming**: live catalogue exposes multiple price fields; default is `api_price`, selectable in Settings. If your account's applicable cost field differs, change `provider_price_source` in Settings and re-sync.
- **Rate limits**: provider-published rate limits were not available; set timeouts conservatively and monitor `/admin/health`.
