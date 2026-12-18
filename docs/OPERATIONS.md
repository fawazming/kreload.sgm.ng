# Operations, security and admin guide

## Roles and access

- `customer`: dashboard, buy data, wallet funding, orders/receipts, transactions, support, profile.
- `admin`: all customer pages plus `/admin/*`. Admin routes enforce role server-side on every request (`Auth::requireAdmin`) and guest/auth middleware; UI state is never trusted.
- Admin accounts are created only via `bin/install.php` or `bin/create-admin.php` — there is no default admin/password.

## First-run checklist

1. Serve over HTTPS, document root = `public/`, `.env` has `APP_URL=https://...`, `APP_DEBUG=false`, `SESSION_SECURE=true`, a random `APP_KEY`.
2. `php bin/install.php` or migrate + create admin. On an existing deployment after pulling an update, run `php bin/migrate.php` to apply new schema migrations before using new catalogue/category features.
3. Settings → Provider: enter token, `Live` mode, `api_price` cost source, test connection.
4. Settings → Rivo: enter API key, enable, test connection.
5. Settings → Telegram: bot token + chat ID, enable, choose events, send test.
6. Catalogue → Sync plans; verify plan **265 MTN 10GB** appears pinned and featured and airtime network rates are populated.
7. Pricing & markup: set global markup (default **10%**); use per-network or per-plan markup/fixed price for exceptions. Formula: `ceil(provider_price × (1 + percent/100))`, minimum ₦1.00.
8. Airtime recharge: confirm enabled, choose discount type/value (default flat **₦1 off → pay ₦999 for ₦1,000**), min/max/default amounts and enabled networks.
9. Services & policies: set funding/order limits, enable networks, support contacts, maintenance off. Optional maintenance mode blocks storefront (admins and `/login` stay reachable) with HTTP 503.
10. Configure cron for reconcile, sync, backup. Test a small Rivo funding (if live) and verify Telegram alert. Use Mock mode for a safe end-to-end data and airtime rehearsal.

GladTidings IP allowlisting: the **Admin dashboard** shows a **Server outbound IP** card with the server's current confirmed public IPv4 (at least two independent IP checkers must agree; result is cached for 10 minutes and can be refreshed). Whitelist that IPv4 with GladTidings. Do not whitelist Cloudflare edge IPs, local LAN IPs or customer browser IPs; if the host also routes outbound API traffic over IPv6, check and whitelist that separately.

## Markup precedence

1. Per-plan **fixed retail price**
2. Per-plan **markup %**
3. Per-network **markup %** (blank/cleared = inherit)
4. **Global markup %** (default 10%)

Provider cost field: `api_price` by default, falling back to `plan_amount`; configurable under Settings → Provider (re-sync after changing).

Airtime pricing does not use markup: customer charge = recharge face value minus configured discount (flat Naira or percent), minimum ₦1.00, configured under Admin → Airtime recharge. Estimated provider cost comes from the synced `airtime_percentages` rate (`airtime_networks.api_percent`).

## Customer flow notes

- Sign-in uses `password_hash`/`password_verify`, session ID regeneration, login throttling via `rate_limits`, cookie `HttpOnly`, `SameSite=Lax`, `Secure` when configured.
- Registration checks password length/confirmation, unique email, enabled toggle, rate limiting.
- Forgot password shows a generic message (no account enumeration); a `password_reset_request` Telegram alert is sent if enabled. Admin generates a one-time link on Admin → Customer detail (valid 1 hour, shown once, single-use). The link is `{APP_URL}/reset-password?token=...`.
- Purchases: confirmation screen → server-side validation (plan active, phone format, enabled network, limits, server price) → atomic wallet debit + order create keyed by idempotency key → single provider call → apply mapped result: success final, pending/unknown kept and requeried, failed/reversed refunded exactly once.
- Timeout/5xx after submission is **unknown** — never auto-refunded, never auto-retried. Requery resolves it.
- Airtime recharge: same confirmation → server-side validation (enabled network, whole-Naira amount, limits, phone, current quote) → atomic wallet debit of the discounted charge + order create keyed by idempotency key → single `POST /api/topup/` call → apply mapped result; success final, pending/unknown kept and requeried via `GET /api/topup/{id}`, failed/reversed refunded exactly once for the discounted charge. `orders.face_value_kobo` stores the recharge value and `orders.amount_kobo` the wallet charge.
- Rivo: create payment session with deterministic idempotency key, reuse pending session for same user+amount within 30 minutes, hosted checkout, verify via `POST /api/v1/payment/verify` with exact amount match before atomic credit (`rivo:{reference}`). Browser redirect/status polling never credits directly. Pending/processing states do not credit.

## Security checklist

- Rotate any API token shared in chat/screenshots. Secrets are stored in DB/env and rendered write-only; blank admin secret inputs keep current value.
- Keep `.env`, SQLite DB, backups and logs out of web reach (docroot `public/`).
- Ensure `storage/` writable but not served; production permissions restricted to web user.
- CSP: `default-src 'self'`; scripts external only (`public/assets/js/app.js`); inline styles permitted only for brand CSS variables.
- CSRF token required on all non-webhook POSTs. Session cookie `Secure` on HTTPS.
- Error pages generic when `APP_DEBUG=false`; detailed stack traces only in debug with logging.
- Output escaped via `e()`; SQL uses prepared statements; CSV exports sanitize formula-leading cells and set attachment headers.
- `wallet_ledger` and `admin_audit_logs` triggers block updates/deletes. Corrections are compensating entries with reason and audit record.
- Logs sanitized via `Logger::sanitize` (authorization, tokens, keys, passwords, cookies, session).
- Rate limits on login/register/forgot/order/funding. Monitor logs.

## Reconciliation runbook

- CLI: `php bin/reconcile-orders.php` (recommended every 5 minutes). Only pending/unknown orders older than `reconcile_interval_minutes` and within requery policy are checked using `provider_reference`.
- Admin: System health → **Reconcile pending orders now**, or open an order → **Requery provider**.
- Failure confirmed → automatic single refund; success → updated, no extra debit; still processing → remains pending with `last_checked_at`.
- Stale alert threshold `reconcile_max_age_minutes` (default 180) shown on dashboard/health.

## Catalogue sync runbook

- Admin Catalogue → **Sync plans from GladTidings** or `php bin/sync-catalogue.php`.
- Selective upload: in Admin Catalogue, paste comma-separated provider plan codes/IDs (e.g. `265, 266, 300`) and optionally choose a category. Only matching plans are imported/refreshed; unknown IDs are reported back.
- Plans are upserted by provider plan ID, preserving per-plan markup/fixed override, active state and any admin-assigned category; launch plan 265 is kept active and featured. Prices recalculated after sync. Airtime network cost rates are upserted into `airtime_networks` from `airtime_percentages`.
- Categorise per plan or select multiple plans and assign a category (Awoof/Daily/Weekly/Monthly/General or a custom name). Customers can filter the storefront by category; re-sync preserves category assignments.
- Bulk delete removes only checked local catalogue rows, is audit-logged, and never alters historical order snapshots. Deleted plans can be re-imported by provider code/ID.
- Failed sync keeps the last good catalogue and logs a warning in `catalogue_sync_logs`.
- Disable risky or unavailable plans individually; disabled plans cannot be purchased even with a crafted request.

## Customer dashboard alert and WhatsApp channel

- Configure in Admin → Settings → Site & brand: enable the notification marquee and enter the alert text (up to 280 chars, plain text). It appears at the top of the customer dashboard and respects `prefers-reduced-motion`.
- Add an `https://whatsapp.com/channel/...`, `https://chat.whatsapp.com/...` or `https://wa.me/...` URL and button label to show the **Join our WhatsApp channel** button on customer dashboards and the public home page. Leave blank to hide it; non-HTTPS/non-WhatsApp URLs are rejected on save.

## Backup, restore and maintenance

- Backup: `php bin/backup-database.php [dir]` uses `VACUUM INTO`; default directory `storage/backups/`. Copy backups off-server; test restores periodically.
- Restore: enable maintenance mode → stop PHP-FPM/web + cron writers → replace `storage/database/khaleefah.sqlite` with backup → delete `-wal`/`-shm` sidecars → restart → check `/admin/health`.
- Incident (suspected duplicate debit/credit): do not delete ledger rows. Inspect order ledger on Admin → Orders → Detail; check `refund:{merchant_ref}` or `rivo:{reference}` unique references. Apply any correction as a reasoned manual wallet adjustment (audited). If provider state is unclear, requery first.

## Telegram events

`new_user`, `wallet_funded`, `order_successful`, `order_failed`, `order_pending`, `support_ticket`, `password_reset_request`. Delivery attempts/failures are recorded in `notification_logs` and shown in Settings/Health; failures never block customer operations. The test button sends even when no event is ticked.
