# Khaleefah Reload

**Stay Connected. Stay Reloaded.**

Khaleefah Reload is a production-minded PHP 8.2+ / SQLite VTU platform for selling **mobile data** (launch focus: **MTN DATA 10GB, GladTidings plan ID 265**) and **instant airtime recharge**, with a wallet funded through **Rivo**, live catalogue sync from **GladTidings Infrastructure**, and **Telegram** admin notifications. Data prices are merchant-configurable as a percentage markup over the provider price, while airtime is priced as the recharge face value minus a configurable discount (default **₦1 off — pay ₦999 for a ₦1,000 recharge**).

No framework or Composer package is required at runtime (a PSR-4 fallback autoloader is included), though `composer dump-autoload` is supported.

---

## Launch in 5 minutes

Requirements: PHP 8.2+ with `pdo_sqlite`, `sqlite3`, `curl`, `openssl`, `mbstring`; writable `storage/`; HTTPS in production.

```bash
# 1. One-command install (creates .env, migrates SQLite, seeds launch plan 265, syncs catalogue, creates admin)
php bin/install.php --name="Admin Name" --email="admin@example.com" --password="Use-A-Strong-Unique-Passphrase!" --url="https://your-domain.example"

# 2. Point your web server document root at ./public (recommended), or use the bundled root .htaccess redirect.
#    For local testing with PHP's built-in server:
php -S 127.0.0.1:8000 -t public
```

Then sign in at `/login` and open `/admin`:

1. **Settings → GladTidings** – paste the API token, choose **Live** (or **Mock** for safe demos), set the provider price field (`api_price` recommended), **Save**, then **Test connection**.
2. **Settings → Rivo** – paste the `X-API-KEY` (`pgsk_...secret`), enable online funding, **Save**, then **Test connection**.
3. **Settings → Telegram** – paste the bot token and chat ID, enable notifications, pick events, **Send test message**.
4. **Catalogue** – click **Sync plans from GladTidings**. The launch plan **MTN DATA 10GB (ID 265)** is pinned and featured automatically.
5. **Pricing & markup** – set global markup % (default **10%**), optional per-network or per-plan markups, or a fixed per-plan price. Saving recalculates active plans immediately.
6. **Airtime recharge** – customize the instant airtime discount (default **flat ₦1 off: pay ₦999 for a ₦1,000 recharge**, or percentage off), minimum/maximum/default amounts, and enabled networks. The admin dashboard also shows the current offer and links directly to this page.

Without an admin created yet, run `php bin/create-admin.php --name="Admin" --email="admin@example.com"` and it prints a generated password once.

---

## What is implemented

### Customer storefront
- Branded responsive storefront using the optimized supplied logo (`public/assets/img/logo.png` 512px PNG ~109 KB, `logo.webp` ~21 KB, `logo-sm.png`, `favicon.png`, `logo-512.png`).
- Guest browsing of live plans (controlled by `guest_browse`), registration, login, forgot-password request (admin-assisted one-time reset link valid for 1 hour, shown once to the admin).
- Wallet dashboard with balance, recent ledger, recent orders, featured plans, a **quick airtime recharge** form, an admin-configurable **notification marquee alert**, and a **Join our WhatsApp channel** button (also shown on the public home page when configured).
- **Buy data**: network tabs (MTN, Airtel, Glo, 9mobile), **category filters** and category labels on plan cards, input validation, recipient confirmation screen, server-side price/balance checks, idempotent submit key, automatic/one-time refund on confirmed failure, pending/unknown handling without double debit.
- **Buy airtime**: instant recharge on enabled networks (MTN, Glo, Airtel, 9mobile) with server-side amount/phone/limit validation, recipient confirmation screen showing the discount and discounted wallet charge, idempotent submit key, automatic exactly-once refund on confirmed failure, and pending/unknown requery without double debit. Default offer is **pay ₦999 for a ₦1,000 recharge**; the discount, limits and networks are customizable from Admin → Airtime recharge.
- Orders list/detail with timeline, printable receipt, and Rivo payment sessions.
- **Wallet funding via Rivo**: amount validation, hosted bank-transfer checkout, "I have paid — confirm payment" server-side verification with amount match before crediting, automatic status polling.
- Immutable transaction history (credit/debit filter), support tickets, profile and password change.

### Admin panel (`/admin`)
- Dashboard metrics (including airtime orders/sales), a **Server outbound IP** card showing the current confirmed public IPv4 for GladTidings whitelisting (agreement of independent IP checkers, cached, refresh button), current airtime offer card with direct customization link, stale-pending alert, recent orders/users.
- Customers: search/filter, suspend/reactivate, manual wallet credit/debit with mandatory reason and immutable ledger/audit entries, one-time password reset link generator.
- Orders: search/filter, detail with sanitized provider diagnostics, timeline, ledger entries, manual requery for pending/unknown data or airtime orders.
- Catalogue: sync from GladTidings (keeps last good copies, logs attempts), **upload selected plans by comma-separated provider code/ID**, **bulk delete** selected plans, **categorise** plans (auto-detected Awoof/Daily/Weekly/Monthly/General or custom categories) with category filtering/search, enable/disable plans, per-plan markup % or fixed retail price, refresh cached airtime network rates. Bulk operations are audited and never alter historical orders.
- Pricing & markup: global %, per-network overrides (blank clears override), live margin preview. Precedence: **plan fixed price > plan markup % > network markup % > global markup %**.
- Airtime recharge: enable/disable airtime; choose flat Naira or percentage discount and value; set min/max/default recharge amounts; enable networks individually; view live sample quotes (provider cost estimate, discount, customer price, margin) and recent airtime orders.
- Services & policies: toggles for data purchases, guest browsing, registration, maintenance mode, enabled networks, funding/purchase limits, reconciliation thresholds, launch/featured plan IDs.
- Settings: GladTidings credentials/paths/timeouts/price field, Rivo credentials, Telegram bot and event subscriptions, site name/tagline/contact info/brand colour tokens/logo/favicon, **customer dashboard marquee alert** (enable toggle + text) and **WhatsApp channel button** (validated HTTPS WhatsApp URL + label). Secrets are write-only and never echoed back into HTML.
- Support tickets management, audit log viewer, system health page (DB writable, provider/payment/Telegram status, pending orders, last sync/reconcile, sanitized logs, reconcile button) and CSV exports for orders, ledger and users.

### Providers
- **GladTidings Infrastructure** adapter (`app/Services/Provider/GladTidingsProvider.php`) with verified contract:
  - `GET /api/services/` (public) for plans and `airtime_percentages`
  - `POST /api/data/` with `Authorization: Token <token>` and `{network, mobile_number, plan, Ported_number}`
  - `GET /api/data/requery/{ident}` for data status
  - `POST /api/topup/` with `{network, amount, mobile_number, Ported_number, airtime_type}` for airtime (Naira face value)
  - `GET /api/topup/{id}` for airtime status
  - `GET /api/user/` (connection test) and `GET /api/v2/Wallet_summary/`
  - Configurable base URL, paths, auth scheme, timeouts, price field; SSL verification on; no auto-retry after ambiguous submission; timeouts/5xx map to `unknown` (not refunded); sanitized logs remove tokens and `client_ip`.
  - Built-in **Mock mode** for safe demos/tests (both data and airtime).
- **Rivo** adapter (`app/Services/PaymentService.php`): `X-API-KEY` auth, Naira amounts, `POST /api/v1/payment/create` with `idempotency_key`, `POST /api/v1/payment/verify`, `GET /api/v1/balance`; pending session reuse; server-side verify + exact amount check; atomic exactly-once wallet credit keyed by ledger reference `rivo:{reference}`.
- **Telegram** notifications via Bot API (`NotificationService.php`), event subscriptions, logged deliveries in `notification_logs`, failures never block purchases.
- Mobile data and airtime recharge are enabled via verified GladTidings endpoints. Cable TV and electricity remain intentionally absent until their provider endpoints and permissions are verified.

### Money and ledger safety
- All money is stored and computed in **integer kobo** (`app/Core/Money.php`); no floating-point arithmetic on stored balances.
- `wallet_ledger` and `admin_audit_logs` are protected by SQLite triggers that abort UPDATE and DELETE.
- Wallet writes use `BEGIN IMMEDIATE` transactions, optimistic balance checks, and unique ledger references (idempotency).
- Orders (data and airtime) have unique `merchant_ref` and `idempotency_key`. Airtime stores the recharge `face_value_kobo` separately from the discounted `amount_kobo` charged to the wallet. A provider failure/debit reversal produces exactly one refund entry `refund:{merchant_ref}`. Successful orders are final. Pending/unknown orders are never auto-refunded; they are requeryable (CLI cron or admin button). Requery never debits again.

---

## Configuration

Copy `.env.example` to `.env` or let `bin/install.php` generate it. Runtime settings saved in Admin override env defaults and live in the `settings` table. Key env values: `APP_URL`, `DB_DATABASE`, `SESSION_SECURE`, `APP_KEY`, `GLADTIDINGS_*`, `RIVO_*`, `TELEGRAM_*`.

Never commit `.env`, `storage/database/*.sqlite*`, logs or backups (already ignored).

Production docroot should be `public/`; if you use shared hosting pointing at the project root, the root `.htaccess` redirects requests into `public/` and blocks direct access to app/storage/database files. Enable `SESSION_SECURE=true` on HTTPS.

### CLI scripts

| Command | Purpose |
|---|---|
| `php bin/install.php --name=... --email=... --password=... --url=... [--no-sync]` | First-run setup: `.env`, migrate, seed plan 265, optional catalogue sync, admin creation |
| `php bin/create-admin.php --name=... --email=... [--password=...]` | Create/promote an admin (generates password if omitted) |
| `php bin/migrate.php` | Apply migrations and ensure launch plan 265 exists |
| `php bin/sync-catalogue.php` | Sync GladTidings plans, refresh airtime network rates and recalculate prices |
| `php bin/reconcile-orders.php` | Requery due pending/unknown orders; refund confirmed failures once |
| `php bin/backup-database.php [target-dir]` | Safe SQLite backup via `VACUUM INTO` (default `storage/backups/`) |
| `php bin/optimize-logo.php` | Regenerate optimized logo assets from the original PNG |

### Cron / Task Scheduler (recommended)

Run every 5–10 minutes:

```cron
*/5 * * * * cd /path/to/khaleefah && php bin/reconcile-orders.php >> storage/logs/reconcile.log 2>&1
*/30 * * * * cd /path/to/khaleefah && php bin/sync-catalogue.php >> storage/logs/sync.log 2>&1
15 2 * * * cd /path/to/khaleefah && php bin/backup-database.php >> storage/logs/backup.log 2>&1
```

On Windows Task Scheduler create equivalent tasks running `php.exe C:\path\bin\reconcile-orders.php`.

### Backup and restore

- Backup: `php bin/backup-database.php` writes a timestamped `.sqlite` file into `storage/backups/` using SQLite's online backup API.
- Restore: put the site in maintenance mode, stop the web server/cron writers, copy the backup over `storage/database/khaleefah.sqlite`, delete `khaleefah.sqlite-wal` and `khaleefah.sqlite-shm`, then restart. Verify `/admin/health` after restore.

---

## Testing

```bash
php tests/run.php
```

The suite runs against a temporary SQLite database with **mock transports only** (never touches the production DB or live provider APIs). It covers authentication/RBAC/CSRF, logger redaction, launch plan 265, markup precedence, integer money helpers, immutable ledger and audit logs, insufficient funds, validation, idempotent purchases, duplicate submit, single refund, pending/unknown requery behaviour, provider request/auth/payload/timeout/malformed/non-2xx/status mapping/token redaction, Rivo create/reuse/verify/pending/success/amount mismatch/expired/errors, Telegram gating, dashboard marquee/WhatsApp channel settings and safe rendering, selective comma-separated plan uploads, category inference/filtering, and bulk categorise/delete isolation.

Current result: **49 passed, 0 failed** (including airtime discount customization, ₦999-for-₦1,000 quoting, idempotent airtime orders, exactly-once refunds, pending requery, verified `/api/topup/` payload and `/api/topup/{id}` status check, timeout-as-unknown handling, and server outbound IP confirmation/caching).

---

## Project layout

```
public/                 Front controller, .htaccess, CSS, JS, optimized images
app/Core/               Env, Database, Router, Auth, Session, Csrf, Request, View, Money, Logger, RateLimiter, helpers
app/Controllers/        Customer/public controllers
app/Controllers/Admin/  Admin controllers
app/Services/           Wallet, Pricing, Catalogue, Order, Payment, Notification
app/Services/Provider/  GladTidings adapter + mock mode
app/Support/            Settings, Audit
database/migrations/    SQLite schema migrations (001–003)
resources/views/        Layouts and page templates
routes/web.php          Route definitions
bin/                    CLI scripts
tests/                  Automated test suite (mocked providers)
config/                 Default app/service config
docs/                   API map and operations notes
```

## Docs

- [docs/GLADTIDINGS_API_MAP.md](docs/GLADTIDINGS_API_MAP.md) — verified provider endpoints, status mapping and unknowns.
- [docs/OPERATIONS.md](docs/OPERATIONS.md) — admin guide, security checklist, cron, backup/restore and incident runbook.

## Licence

Proprietary — © Khaleefah Reload.
