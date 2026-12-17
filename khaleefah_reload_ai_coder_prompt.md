# Khaleefah Reload — AI Coding Brief
## PHP + SQLite VTU & Digital Subscription Platform
**Primary infrastructure provider:** GladTidings Infrastructure  
**Product brand:** Khaleefah Reload  
**Suggested tagline:** Stay Connected. Stay Reloaded.  
**Currency / market:** Nigerian Naira (NGN), Nigeria  
**Implementation:** PHP 8.2+, SQLite 3, HTML, CSS, vanilla JavaScript

---

## 1. Role and delivery objective

You are a senior PHP architect, security engineer, database designer and product-minded UI developer. Build a complete, production-minded web application named **Khaleefah Reload** for selling digital services, with **GladTidings Infrastructure as the initial and primary service-provider integration**.

The application must be maintainable, secure, mobile-first, easy to configure, and straightforward for another developer to extend. Do not build a throwaway demo. Deliver working source code, database migrations/schema, setup instructions, tests, and an administrator guide.

The platform is primarily for:
- Mobile data subscriptions.
- Airtime top-up.
- Cable TV subscriptions and renewals, if supported by the provider account/API.
- Electricity token/bill purchases, if supported.
- Other digital subscriptions or bill services only when confirmed by the provider documentation/account.

**Important:** Do not assume that every service above is available from GladTidings. Treat provider capabilities as configurable and enable a service only after its endpoint, request schema, response schema and account permissions have been verified.

## 2. Mandatory API documentation review

Read and use the GladTidings Postman documentation before writing the provider integration:

- Documentation: https://documenter.getpostman.com/view/12539770/2sBYHYud6q
- The collection is identified as `GladtidingsDataDoc`.

The public documentation page may not expose all request details to automated readers. If an endpoint, field, authentication header, response property, or status rule cannot be verified, do not invent it. Create a clearly marked configuration placeholder and ask for the missing detail or leave that capability disabled.

### API integration rules

1. Extract and document the actual:
   - Base URL.
   - Authentication method and exact header format.
   - Endpoint path and HTTP method for each supported service.
   - Required and optional request fields.
   - Valid network identifiers, plan identifiers and variation codes.
   - Successful, pending and failed response formats.
   - Transaction reference fields.
   - Status/requery endpoint and its lookup parameter.
   - Provider balance endpoint, if documented.
2. Never copy a sample API key or secret into source code.
3. Store credentials in environment variables or a private configuration file outside the public web root.
4. Make the provider base URL, endpoint paths, timeouts and authentication scheme configurable.
5. Implement a provider adapter so a second provider can be added later without rewriting wallet, order or checkout logic.
6. Log sanitized request/response metadata for debugging. Never log authorization headers, API keys, passwords, full payment credentials or other secrets.
7. Use cURL with TLS certificate verification enabled, connection and total timeouts, sensible retry rules, and strict response validation.
8. Do not blindly retry a purchase request. A timeout after submission may mean the provider processed the order. Requery by the original reference before attempting any retry.
9. Generate a unique merchant transaction reference for every order and send it in the provider's documented reference field if supported.
10. Make all purchase operations idempotent at the application level. A repeated browser submission must not create a second debit or provider purchase.
11. Normalize provider responses into internal statuses: `pending`, `successful`, `failed`, `reversed`, `unknown`. Preserve the raw provider status in a sanitized field for support diagnostics.
12. Never tell a customer a purchase succeeded unless the provider response or a subsequent status check confirms success.

### Known integration research — verify against the live Postman collection

Available research on GladTidings indicates it belongs to the MSORG-style API family. The following are **leads, not a substitute for checking the current collection and account-specific API access**:

- Data plan listing has been observed at `GET /api/data/`.
- Data purchase has been observed at `POST /api/data/`.
- Data requery has been observed using `GET /api/data/?reference={reference}`.
- Token-style authentication has been observed in the form `Authorization: Token <API_TOKEN>`.
- Common data purchase field names include `network`, `plan` or `plan_id`, `mobile_number`, and `customer_ref`.
- Common network IDs have been reported as MTN `1`, Airtel `2`, Glo `3`, and 9mobile `4`.

**Do not treat these as final until confirmed in the linked GladTidings documentation and with the credentials supplied for this deployment.** In particular, confirm whether `plan` or `plan_id` is required, the exact plan-list response structure, whether a `customer_ref` is accepted, and how the API represents pending/success/failure.

For non-data services, discover exact endpoints and schemas in the documentation. Do not infer endpoint names from the data API.

## 3. Product and account model

Build a customer-facing service portal and a protected administration area.

### Customer features

- Register with name, email and phone number.
- Sign in and sign out securely.
- Password reset flow using expiring, single-use tokens. If email delivery is not configured, provide a safe administrator-assisted reset process; never expose reset tokens publicly.
- Customer dashboard showing wallet balance, recent transactions, recent orders and quick service actions.
- Buy data by selecting network, plan and recipient phone number.
- Buy airtime by selecting network, amount and recipient phone number, only if the provider supports it.
- Cable TV and electricity purchase flows only when provider capabilities have been verified and enabled.
- Review order details and transaction history.
- View order status and provider reference where appropriate.
- Download or print a transaction receipt.
- Update profile and change password.
- Submit support tickets or contact support using configurable support details.
- Clear validation messages, empty states, loading states and error handling.
- Responsive experience on low-to-mid-range Android phones and desktop browsers.

Allow guest browsing of available services and prices if enabled by an admin, but require authentication before purchase.

### Admin features

- Secure admin login with role-based access control.
- Dashboard metrics: total users, order count, successful volume, failed/pending orders, wallet liabilities and sales for selected date ranges.
- Search/filter users, orders and ledger entries.
- View full order timeline and sanitized provider diagnostics.
- Manually suspend/reactivate customer accounts.
- Credit/debit a customer wallet with mandatory reason, admin identity and immutable audit record.
- Configure markup/pricing rules.
- Enable/disable services and networks.
- Refresh/import provider plans where the API supports it.
- Set customer-facing service availability messages.
- Configure site name, logo, brand colours, contact details, currency, timezone and maintenance mode.
- Manage support requests.
- View audit logs.
- Configure API credentials and provider options without displaying stored secrets again.
- Run a provider connection test and, if supported, a balance check.
- Export filtered orders and ledger entries to CSV.

Never allow an admin to edit or delete historical ledger entries or completed order records. Corrections must be represented by new compensating entries.

## 4. Wallet and transaction accounting

Implement a proper internal wallet ledger. Do not store wallet balance as the only source of truth.

### Required tables/concepts

- `wallets`: one wallet per customer, currency, cached balance and timestamps.
- `wallet_ledger`: immutable credit/debit entries, amount in kobo, balance-after snapshot, entry type, reference, description, related order, actor and timestamp.
- `orders`: service, customer, recipient, plan/variation, amount, status, merchant reference, provider reference, provider status and timestamps.
- `admin_audit_logs`: actor, action, target, before/after metadata and timestamp.

Store all NGN monetary values as **integer kobo**, never floating-point values. Format as Naira for display.

### Purchase transaction sequence

Use SQLite transactions and a safe concurrency strategy:

1. Validate user session, account status, service availability, recipient and selected plan.
2. Fetch the current price from the server-side catalogue. Never trust a price submitted by the browser.
3. Begin a database transaction and obtain a write lock where appropriate (`BEGIN IMMEDIATE`).
4. Check the unique idempotency key / merchant reference.
5. Confirm sufficient wallet balance.
6. Create the order in `pending` state.
7. Create a wallet debit ledger entry and update cached wallet balance.
8. Commit the local transaction.
9. Call the provider outside the database transaction.
10. Save the sanitized provider response and map its status.
11. If confirmed successful, mark order successful.
12. If confirmed failed, issue exactly one compensating wallet credit and mark the order failed/refunded.
13. If the result is uncertain or pending, leave the order pending and schedule/recommend a status requery. Do not refund while the provider may still complete the purchase.
14. Ensure every refund is idempotent and tied to the original order.

Use integer arithmetic and enforce `amount > 0`. Prevent negative wallet balances at both application and database levels where practical.

**Do not add customer wallet funding or card/bank payment collection unless explicitly requested and a separate funding provider is selected.** For the first release, the admin may credit wallets manually with audit trails. Keep the wallet ledger architecture ready for a future verified funding integration.

## 5. Data catalogue and pricing

- Fetch data plans from GladTidings using the verified endpoint.
- Store a local cached catalogue with provider plan ID/code, network, plan name, data allowance, validity, provider price, retail price, active state, last synced time and raw sanitized metadata.
- Keep provider price separate from customer retail price.
- Retail price = provider price + configured markup, or an admin-set fixed retail price.
- Support global markup, per-network markup and per-plan override. Define precedence clearly: plan override, then network rule, then global rule.
- Store prices as integer kobo.
- Never hardcode live provider prices.
- Show when a catalogue was last updated.
- If catalogue refresh fails, retain the last known good catalogue and show an admin warning.
- Do not allow a stale or disabled plan to be purchased unless an explicit admin policy allows it.
- Preserve plan identifiers exactly as returned by the provider; do not derive IDs from display names.
- Make plan matching deterministic. Do not assume that two similarly named plans are equivalent.

For airtime, cable TV, electricity and other services, create service-specific catalogue/configuration structures only after their provider schemas are confirmed.

## 6. Order lifecycle and reconciliation

Create a robust order state machine.

Suggested internal transitions:

- `created` → `pending`
- `pending` → `successful`
- `pending` → `failed`
- `pending` → `unknown`
- `failed` → `reversed` only when a verified reversal is recorded
- `successful` must not be changed to failed by a casual status refresh.

Keep the original provider response status and response payload (sanitized) for diagnostics.

Build:
- An admin action to requery an individual order.
- A CLI command or protected cron endpoint to requery pending/unknown orders.
- A configurable maximum age and retry interval.
- A reconciliation report for orders pending beyond the threshold.
- A duplicate-refund guard.
- An order timeline showing creation, debit, provider submission, provider response, status checks and refund.

If the provider offers callbacks/webhooks, implement them only from verified documentation. Verify signatures or shared secrets if supported, reject invalid callbacks, and make callback processing idempotent. If no callback is documented, rely on controlled status requery.

## 7. Suggested technology and architecture

Use:
- PHP 8.2 or newer.
- SQLite 3 with PDO.
- PDO prepared statements for every database query.
- Composer autoloading (PSR-4).
- Server-rendered PHP templates.
- HTML5, modern CSS and vanilla JavaScript.
- Optional lightweight CSS framework only if it does not make deployment unnecessarily complex.
- cURL for provider HTTP requests.
- PHP sessions with secure cookie settings.
- PHPUnit or a similarly maintainable test runner.

Use a simple MVC/service-layer architecture. Keep business logic out of view templates.

Suggested structure:

```text
khaleefah-reload/
├── app/
│   ├── Controllers/
│   │   ├── AuthController.php
│   │   ├── DashboardController.php
│   │   ├── DataController.php
│   │   ├── OrderController.php
│   │   └── Admin/
│   ├── Middleware/
│   │   ├── AuthMiddleware.php
│   │   ├── AdminMiddleware.php
│   │   └── CsrfMiddleware.php
│   ├── Models/
│   ├── Services/
│   │   ├── WalletService.php
│   │   ├── OrderService.php
│   │   ├── PricingService.php
│   │   ├── CatalogueService.php
│   │   └── Provider/
│   │       ├── ProviderInterface.php
│   │       └── GladTidingsProvider.php
│   ├── Repositories/
│   ├── Validators/
│   └── Support/
├── config/
│   ├── app.php
│   └── services.php
├── database/
│   ├── migrations/
│   └── seeders/
├── public/
│   ├── index.php
│   └── assets/
├── resources/
│   └── views/
│       ├── layouts/
│       ├── auth/
│       ├── customer/
│       └── admin/
├── routes/
│   └── web.php
├── storage/
│   ├── database/
│   ├── logs/
│   └── cache/
├── tests/
├── bin/
│   ├── migrate.php
│   ├── sync-catalogue.php
│   └── reconcile-orders.php
├── .env.example
├── .gitignore
├── composer.json
└── README.md
```

The web server document root must point to `public/`. Keep `storage/`, `.env`, database files, logs and source configuration outside public access. If the target hosting environment cannot set a document root, add explicit deny rules and document the safer deployment alternative.

## 8. SQLite requirements

- Enable foreign keys on every connection: `PRAGMA foreign_keys = ON`.
- Use WAL mode where supported and appropriate.
- Set a reasonable `busy_timeout`.
- Use database transactions for wallet and order operations.
- Add indexes for email, phone, order reference, provider reference, status, user ID and created timestamps.
- Use unique constraints for email, merchant reference, idempotency key and refund reference.
- Store timestamps in UTC (ISO 8601 or a consistent UTC SQL format); convert to the configured display timezone.
- Store monetary amounts as integer kobo.
- Create versioned migrations that can run repeatedly without corrupting data.
- Provide a database backup command and document restore steps.
- Do not use SQLite for concurrent multi-server deployment. Document that a future move to MySQL/PostgreSQL may be needed at higher scale, and isolate data access behind repositories to ease migration.

## 9. Security requirements

Treat these as release blockers:

- `password_hash()` and `password_verify()` for passwords.
- Regenerate session ID after login and privilege changes.
- Secure, HttpOnly and SameSite session cookies; enable Secure on HTTPS.
- CSRF token on every state-changing form/request.
- Escape output to prevent XSS.
- Validate and normalize all input server-side.
- PDO prepared statements; never concatenate user input into SQL.
- Rate-limit login, password reset and sensitive actions.
- Generic login error messages to reduce account enumeration.
- Role and ownership checks on every customer resource.
- Admin routes must not be accessible to ordinary customers.
- Do not rely on hidden buttons or frontend checks for authorization.
- Protect against IDOR by checking that the current user owns each order/receipt.
- Restrict uploads by MIME type, extension, size and storage location if uploads are added.
- Keep API secrets outside version control and outside the public directory.
- Redact secrets and personal data from logs.
- Add security headers where practical: CSP, X-Content-Type-Options, Referrer-Policy and frame restrictions.
- Disable verbose errors in production; log exceptions privately.
- Do not expose stack traces, SQL errors or provider credentials to users.
- Add an installation lock or remove/disable installer after setup.
- Never create a default production admin with a publicly known password. Require secure admin creation during installation/CLI setup.

## 10. UI and brand direction

Create an original, polished interface for **Khaleefah Reload**.

Brand personality:
- Fast, confident, dependable, youthful and clear.
- A digital connectivity brand, not a bank or payment processor.
- Prioritize quick completion of a data purchase.

Suggested brand tokens (make all editable in one theme/config file):

```css
:root {
  --color-ink: #191917;
  --color-lime: #C4F241;
  --color-paper: #FBFAF6;
  --color-cream: #F3FDD9;
  --color-muted: #77786F;
  --color-border: #E7E8DF;
  --radius-card: 16px;
}
```

Typography: Plus Jakarta Sans or a similar clean geometric sans-serif. Use strong but restrained headings, readable body text and clear numeric price treatment.

Design requirements:
- Mobile-first responsive layout.
- Simple navigation with dashboard, buy data, other enabled services, transactions, profile and support.
- A prominent data purchase entry point.
- Network and plan selection cards with clear price and validity.
- Use network logos only from licensed/approved assets; otherwise use text labels and simple original icons.
- Clear success, pending and failed states with accessible colour contrast and text labels.
- Avoid clutter, excessive gradients, generic template styling and unnecessary animations.
- Accessible labels, keyboard focus states and touch-friendly controls.
- Include a consistent favicon/app icon using the approved brand mark if supplied. Do not fabricate or alter an existing official logo asset.

## 11. Core screens

### Public
- Home/landing page with service overview and call to action.
- Login.
- Registration.
- Forgot/reset password.
- Contact/support.

### Customer
- Dashboard.
- Buy data.
- Data plan selection.
- Purchase confirmation screen.
- Order result/receipt.
- Transaction history with filters.
- Order details/timeline.
- Profile/security settings.
- Support tickets.

### Admin
- Admin dashboard.
- Users and customer details.
- Wallet ledger and manual adjustment form.
- Orders and order detail/requery.
- Provider settings and connection test.
- Data catalogue and sync history.
- Pricing/markup settings.
- Service/network toggles.
- Support management.
- Audit log.
- Site settings and maintenance mode.

## 12. Configuration and customization

Centralize all operational settings. At minimum provide:

```dotenv
APP_NAME="Khaleefah Reload"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://example.com
APP_TIMEZONE=Africa/Lagos
APP_CURRENCY=NGN

DB_CONNECTION=sqlite
DB_DATABASE=/absolute/private/path/khaleefah.sqlite

GLADTIDINGS_ENABLED=true
GLADTIDINGS_BASE_URL=
GLADTIDINGS_API_TOKEN=
GLADTIDINGS_AUTH_SCHEME=token
GLADTIDINGS_CONNECT_TIMEOUT=10
GLADTIDINGS_TIMEOUT=30

# Set these only after confirming the exact GladTidings documentation.
GLADTIDINGS_DATA_PLANS_PATH=
GLADTIDINGS_DATA_PURCHASE_PATH=
GLADTIDINGS_DATA_STATUS_PATH=

SESSION_SECURE=true
MAIL_ENABLED=false
```

Do not assume the base URL or endpoint paths from this template. Populate them from the verified Postman collection and account credentials. Keep endpoint paths configurable even after verification.

Also provide an admin-editable configuration for:
- Global and per-service markup.
- Minimum/maximum purchase amount where relevant.
- Enabled networks and services.
- Support phone, WhatsApp and email.
- Site logo and favicon.
- Brand colours.
- Maintenance mode.
- Customer registration toggle.
- Catalogue cache duration.
- Pending-order reconciliation interval.

Never expose the API token in the admin HTML, JavaScript, API responses or logs. When editing settings, show only whether a token is configured, not its value.

## 13. Provider adapter contract

Create a provider abstraction with methods equivalent to:

```php
interface ServiceProviderInterface
{
    public function testConnection(): ProviderResult;

    public function getDataPlans(?string $network = null): ProviderResult;

    public function purchaseData(array $payload): ProviderResult;

    public function getTransactionStatus(string $reference): ProviderResult;

    // Add methods for airtime, cable TV and electricity only
    // after their exact GladTidings API contracts are verified.
}
```

The normalized `ProviderResult` should include:
- `success` (boolean indicating whether the HTTP/API operation was understood, not necessarily that the purchase succeeded).
- `status` (`pending`, `successful`, `failed`, `unknown`).
- `provider_reference` (nullable).
- `message` (safe customer/admin message).
- `raw_status` (nullable).
- `data` (validated, sanitized structured data).
- `http_status` (nullable).

Keep transport errors distinct from business failures. An HTTP 200 response may still contain a failed purchase; inspect the documented response body.

## 14. Logging, monitoring and support diagnostics

Record:
- Merchant order reference.
- Provider reference.
- Provider name.
- Service and plan identifier.
- Request timestamp and duration.
- HTTP status.
- Normalized and raw provider status.
- Sanitized error code/message.

Do not record:
- API token or authorization header.
- Passwords or session IDs.
- Full payment card/bank credentials.
- Unnecessary customer personal information.

Add an admin health panel showing:
- Database writable status.
- Provider connection status (without revealing secrets).
- Last catalogue sync.
- Number and age of pending orders.
- Last reconciliation run.
- Recent provider errors.

## 15. Testing and acceptance criteria

Write automated tests for at least:

### Authentication and authorization
- Registration and login.
- Password hashing.
- Session regeneration.
- CSRF rejection.
- Customer cannot access another customer's order.
- Customer cannot access admin routes.

### Wallet and orders
- Correct debit on purchase.
- Insufficient balance prevents provider call.
- Duplicate submission does not double debit.
- Confirmed provider failure refunds exactly once.
- Pending provider response does not refund.
- Requery success updates order without another debit.
- Repeated callback/requery does not duplicate ledger entries.
- Admin adjustment creates an immutable audit/ledger record.

### Provider adapter
- Correct authentication header.
- Correct request method, URL and payload based on verified docs.
- Handles malformed JSON.
- Handles non-2xx responses.
- Handles timeout as uncertain, not automatically failed.
- Maps all documented provider statuses.
- Does not leak API token in logs or user-facing messages.

Use mocked HTTP responses for automated tests. **Do not make real purchases during tests.** Provide a clearly separated sandbox/mock mode that cannot accidentally submit live orders.

### Definition of done

The project is complete only when:
1. A fresh installation can be completed using the README.
2. Database migrations and initial admin setup work.
3. A customer can register, log in and browse enabled services.
4. Data plans can be synced from GladTidings using verified API details.
5. A funded test customer can place a test purchase in mock mode.
6. Wallet debit, order status and refund logic pass automated tests.
7. Live mode can be enabled only after credentials and endpoint settings are configured.
8. Pending orders can be rechecked safely.
9. Admin can manage customers, prices, services and orders.
10. The application works on mobile and desktop.
11. No secrets or private database files are publicly accessible.
12. Setup, backup, restore, cron and troubleshooting steps are documented.

## 16. Implementation sequence

Work in milestones. Do not generate the entire application in one unreviewable code dump.

**Milestone 1 — Discovery and technical plan**
- Inspect the GladTidings Postman collection.
- Produce `docs/GLADTIDINGS_API_MAP.md` with verified endpoints, auth, request/response examples and unresolved questions.
- List confirmed and unconfirmed services.
- Propose the database schema and application structure.
- Do not write live purchase code until the API map is reviewed.

**Milestone 2 — Foundation**
- Composer setup, routing, configuration loader, SQLite connection, migrations, error handling and logging.
- Authentication, sessions, CSRF and role-based access.

**Milestone 3 — Wallet and ledger**
- Wallet service, immutable ledger, admin adjustments, audit logs and tests.

**Milestone 4 — Provider integration**
- GladTidings HTTP client and data adapter.
- Catalogue sync and cache.
- Mock provider tests.
- Status requery and uncertain-outcome handling.

**Milestone 5 — Customer purchase experience**
- Data purchase flow, pricing, idempotency, receipts and transaction history.
- Add other service flows only after their API contracts are confirmed.

**Milestone 6 — Admin**
- Users, orders, pricing, provider settings, service toggles, support and monitoring.

**Milestone 7 — Hardening and handover**
- Security review, automated tests, mobile QA, backup/restore, deployment guide and final README.

At the end of each milestone:
- Summarize files created/changed.
- List tests run and results.
- List unresolved decisions.
- Do not claim a feature is complete if it is only a placeholder.

## 17. Required deliverables

Produce:
- Complete PHP application source.
- `README.md` with installation, configuration, deployment and troubleshooting.
- `docs/GLADTIDINGS_API_MAP.md` containing only verified API facts plus clearly labelled unknowns.
- `docs/ARCHITECTURE.md`.
- `docs/DATABASE.md` with tables, indexes and relationships.
- `docs/SECURITY.md`.
- `.env.example` containing placeholders only.
- SQLite migrations and safe initial setup command.
- Automated tests and mock provider fixtures.
- CLI commands for catalogue sync and pending-order reconciliation.
- Backup and restore instructions.
- Admin user guide.

## 18. Instructions to the AI coder — non-negotiable

- First inspect the existing project directory. If code already exists, understand it and preserve working functionality before changing anything.
- Ask only for essential missing information. Make reasonable defaults configurable rather than blocking on cosmetic choices.
- Do not fabricate GladTidings endpoints, plan IDs, service availability, prices, response fields or success rules.
- Do not hardcode API secrets, admin passwords, retail prices or production URLs.
- Do not use floating-point arithmetic for money.
- Do not debit a wallet twice.
- Do not refund an order whose provider outcome is still uncertain.
- Do not automatically retry an ambiguous purchase request.
- Do not expose private files or secrets from the web root.
- Do not use client-side price or balance values as authoritative.
- Do not delete financial history.
- Do not enable unverified service categories.
- Prefer small, testable classes and clear naming over unnecessary abstractions.
- Keep the project deployable on ordinary PHP hosting that supports PHP 8.2+, PDO SQLite and cURL.
- Explain any hosting limitation that affects SQLite, cron or background processing.
- If a requested feature cannot be safely implemented with the verified provider API, explain the blocker and leave it disabled rather than faking success.

**Start with Milestone 1. Inspect the GladTidings documentation and produce the API map and implementation plan before building the application.**
