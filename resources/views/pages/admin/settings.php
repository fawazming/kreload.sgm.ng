<?php
use App\Support\Settings;
$timezones = ['Africa/Lagos', 'Africa/Abidjan', 'Africa/Nairobi', 'Africa/Johannesburg', 'Europe/London', 'UTC'];
$events = [
    'new_user' => 'New customer registration',
    'wallet_funded' => 'Wallet funded (Rivo confirmed)',
    'order_successful' => 'Data order successful',
    'order_failed' => 'Data order failed / refunded',
    'order_pending' => 'Data order pending (optional)',
    'support_ticket' => 'New support ticket',
    'password_reset_request' => 'Password reset requested',
];
$dateFormat = fn(string $v) => $v;
?>
<div class="section-head"><div><h1>Settings</h1><p class="muted" style="margin:0">Provider credentials, Rivo payments, Telegram notifications and storefront branding. Secrets are never displayed again after saving.</p></div></div>

<div class="tabs">
  <a class="tab" href="#provider">GladTidings</a>
  <a class="tab" href="#rivo">Rivo Pay</a>
  <a class="tab" href="#telegram">Telegram</a>
  <a class="tab" href="#site">Site &amp; brand</a>
</div>

<section id="provider" class="card section">
  <div class="section-head" style="margin-bottom:.4rem">
    <div><h2>GladTidings Infrastructure (Data Provider)</h2><p class="small muted" style="margin:0">Verified contract: <code>Authorization: Token &lt;token&gt;</code> · <code>POST /api/data/</code> · <code>GET /api/data/requery/{ident}</code> · <code>GET /api/services/</code>.</p></div>
    <form method="post" action="<?= e(url('/admin/settings/test/provider')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline" type="submit">Test connection</button></form>
  </div>
  <div class="notice" style="margin-bottom:.8rem">API token status: <strong><?= !empty($configured['gladtidings_api_token']) ? 'Configured (hidden)' : 'Not configured' ?></strong>. Base URL and endpoint paths are configurable below. Use <strong>Mock mode</strong> for safe testing without live purchases.</div>
  <form method="post" action="<?= e(url('/admin/settings/provider')) ?>" data-once data-busy-text="Saving…">
    <?= csrf_field() ?>
    <div class="field-row-3">
      <div class="field"><label for="provider_name">Provider display name</label><input id="provider_name" name="provider_name" type="text" value="<?= e((string) Settings::get('provider_name', 'GladTidings Infrastructure')) ?>"></div>
      <div class="field"><label for="provider_mode">Mode</label><select id="provider_mode" name="provider_mode"><option value="live" <?= Settings::get('provider_mode') === 'live' ? 'selected' : '' ?>>Live (real API calls)</option><option value="mock" <?= Settings::get('provider_mode') === 'mock' ? 'selected' : '' ?>>Mock (safe test mode)</option></select></div>
      <div class="field"><label for="gladtidings_auth_scheme">Auth header scheme</label><select id="gladtidings_auth_scheme" name="gladtidings_auth_scheme"><?php foreach (['token' => 'Authorization: Token', 'bearer' => 'Authorization: Bearer', 'raw' => 'Authorization: raw'] as $k => $v): ?><option value="<?= e($k) ?>" <?= Settings::get('gladtidings_auth_scheme') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
    </div>
    <div class="field-row">
      <div class="field"><label for="gladtidings_base_url">Base URL</label><input id="gladtidings_base_url" name="gladtidings_base_url" type="text" value="<?= e((string) Settings::get('gladtidings_base_url', 'https://www.gladtidingsdata.com')) ?>"></div>
      <div class="field"><label for="gladtidings_api_token">API token (leave blank to keep current)</label><input id="gladtidings_api_token" name="gladtidings_api_token" type="password" autocomplete="off" placeholder="<?= !empty($configured['gladtidings_api_token']) ? '•••••••• configured — type new value to replace' : 'Enter GladTidings API token' ?>"></div>
    </div>
    <div class="field-row-3">
      <div class="field"><label for="gladtidings_data_plans_path">Plans path</label><input id="gladtidings_data_plans_path" name="gladtidings_data_plans_path" type="text" value="<?= e((string) Settings::get('gladtidings_data_plans_path', '/api/services/')) ?>"></div>
      <div class="field"><label for="gladtidings_data_purchase_path">Purchase path</label><input id="gladtidings_data_purchase_path" name="gladtidings_data_purchase_path" type="text" value="<?= e((string) Settings::get('gladtidings_data_purchase_path', '/api/data/')) ?>"></div>
      <div class="field"><label for="gladtidings_data_status_path">Requery status path prefix</label><input id="gladtidings_data_status_path" name="gladtidings_data_status_path" type="text" value="<?= e((string) Settings::get('gladtidings_data_status_path', '/api/data/requery/')) ?>"></div>
    </div>
    <div class="field-row-3">
      <div class="field"><label for="gladtidings_user_path">Connection test path</label><input id="gladtidings_user_path" name="gladtidings_user_path" type="text" value="<?= e((string) Settings::get('gladtidings_user_path', '/api/user/')) ?>"></div>
      <div class="field"><label for="gladtidings_wallet_path">Wallet summary path</label><input id="gladtidings_wallet_path" name="gladtidings_wallet_path" type="text" value="<?= e((string) Settings::get('gladtidings_wallet_path', '/api/v2/Wallet_summary/')) ?>"></div>
      <div class="field"><label for="provider_price_source">Provider cost field</label><select id="provider_price_source" name="provider_price_source"><?php foreach (['api_price' => 'api_price (recommended)', 'plan_amount' => 'plan_amount (base)', 'Affilliate_price' => 'Affilliate_price', 'TopUser_price' => 'TopUser_price', 'superuser_price' => 'superuser_price', 'gold_price' => 'gold_price'] as $k => $v): ?><option value="<?= e($k) ?>" <?= Settings::get('provider_price_source', 'api_price') === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select><div class="hint">Cost used to calculate percentage markup. Re-sync after changing.</div></div>
    </div>
    <div class="field-row-3">
      <div class="field"><label for="gladtidings_connect_timeout">Connect timeout (s)</label><input id="gladtidings_connect_timeout" name="gladtidings_connect_timeout" type="number" min="2" max="60" value="<?= (int) Settings::get('gladtidings_connect_timeout', '10') ?>"></div>
      <div class="field"><label for="gladtidings_timeout">Total timeout (s)</label><input id="gladtidings_timeout" name="gladtidings_timeout" type="number" min="5" max="120" value="<?= (int) Settings::get('gladtidings_timeout', '30') ?>"></div>
      <div class="field"><label class="checkbox" style="margin-top:1.7rem"><input type="checkbox" name="gladtidings_ported_number" value="1" <?= Settings::bool('gladtidings_ported_number', true) ? 'checked' : '' ?>> Send Ported_number: true</label></div>
    </div>
    <div class="field"><label class="checkbox"><input type="checkbox" name="gladtidings_enabled" value="1" <?= Settings::bool('gladtidings_enabled', true) ? 'checked' : '' ?>> Provider integration enabled</label></div>
    <button class="btn btn-lime" type="submit">Save provider settings</button>
  </form>
</section>

<section id="rivo" class="card section">
  <div class="section-head" style="margin-bottom:.4rem">
    <div><h2>Rivo Payment Gateway (Wallet Funding)</h2><p class="small muted" style="margin:0">Base URL <code><?= e((string) Settings::get('rivo_base_url', 'https://rivo.rayyantech.com.ng/')) ?></code> · Auth header <code>X-API-KEY</code> · Amounts sent in Naira. Confirmation is always via server-side <code>POST /api/v1/payment/verify</code>.</p></div>
    <form method="post" action="<?= e(url('/admin/settings/test/rivo')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline" type="submit">Test connection</button></form>
  </div>
  <div class="notice" style="margin-bottom:.8rem">API key status: <strong><?= !empty($configured['rivo_api_key']) ? 'Configured (hidden)' : 'Not configured' ?></strong>. Use the full key including the <code>.secret</code> suffix.</div>
  <form method="post" action="<?= e(url('/admin/settings/rivo')) ?>" data-once data-busy-text="Saving…">
    <?= csrf_field() ?>
    <div class="field-row">
      <div class="field"><label for="rivo_base_url">Base URL</label><input id="rivo_base_url" name="rivo_base_url" type="text" value="<?= e((string) Settings::get('rivo_base_url', 'https://rivo.rayyantech.com.ng/')) ?>"></div>
      <div class="field"><label for="rivo_api_key">API key (leave blank to keep current)</label><input id="rivo_api_key" name="rivo_api_key" type="password" autocomplete="off" placeholder="<?= !empty($configured['rivo_api_key']) ? '•••••••• configured — type new value to replace' : 'pgsk_live_xxxxxxxx.secret' ?>"></div>
    </div>
    <div class="field"><label for="rivo_webhook_secret">Webhook secret (reserved — Rivo documents no webhook yet)</label><input id="rivo_webhook_secret" name="rivo_webhook_secret" type="password" autocomplete="off" placeholder="<?= !empty($configured['rivo_webhook_secret']) ? '•••••••• configured' : 'Optional' ?>"></div>
    <div class="field"><label class="checkbox"><input type="checkbox" name="rivo_enabled" value="1" <?= Settings::bool('rivo_enabled', true) ? 'checked' : '' ?>> Enable online wallet funding with Rivo</label></div>
    <p class="hint">Flow: customer enters amount → Rivo create (idempotency-key, reusable pending session) → hosted bank-transfer checkout → server-side verify + amount check → wallet credited exactly once → Telegram notification. No redirect or client flag can credit a wallet.</p>
    <button class="btn btn-lime" type="submit">Save Rivo settings</button>
  </form>
</section>

<section id="telegram" class="card section">
  <div class="section-head" style="margin-bottom:.4rem">
    <div><h2>Telegram Notifications</h2><p class="small muted" style="margin:0">Instant admin alerts through your Telegram bot. All options are customizable here.</p></div>
    <form method="post" action="<?= e(url('/admin/settings/test/telegram')) ?>"><?= csrf_field() ?><button class="btn btn-sm btn-outline" type="submit">Send test message</button></form>
  </div>
  <div class="notice" style="margin-bottom:.8rem">Bot token status: <strong><?= !empty($configured['telegram_bot_token']) ? 'Configured (hidden)' : 'Not configured' ?></strong>. Create a bot with @BotFather, then get your chat ID (e.g. via @userinfobot or your bot's updates).</div>
  <form method="post" action="<?= e(url('/admin/settings/telegram')) ?>" data-once data-busy-text="Saving…">
    <?= csrf_field() ?>
    <div class="field-row">
      <div class="field"><label for="telegram_bot_token">Bot token (leave blank to keep current)</label><input id="telegram_bot_token" name="telegram_bot_token" type="password" autocomplete="off" placeholder="<?= !empty($configured['telegram_bot_token']) ? '•••••••• configured — type new value to replace' : '123456:ABC-DEF...' ?>"></div>
      <div class="field"><label for="telegram_chat_id">Chat ID</label><input id="telegram_chat_id" name="telegram_chat_id" type="text" value="<?= e((string) Settings::get('telegram_chat_id', '')) ?>" placeholder="e.g. -1001234567890 or 123456789"></div>
    </div>
    <div class="field"><label class="checkbox"><input type="checkbox" name="telegram_enabled" value="1" <?= Settings::bool('telegram_enabled') ? 'checked' : '' ?>> Enable Telegram notifications</label></div>
    <h3>Notify me for</h3>
    <div class="field-row-3">
      <?php foreach ($events as $evKey => $evLabel): ?>
        <label class="checkbox"><input type="checkbox" name="telegram_events[]" value="<?= e($evKey) ?>" <?= in_array($evKey, $telegramEvents, true) ? 'checked' : '' ?>> <?= e($evLabel) ?></label>
      <?php endforeach; ?>
    </div>
    <p class="hint" style="margin-top:.5rem">If no events are ticked, no notifications are sent (the test button still works). Failed deliveries are logged below and never block purchases.</p>
    <button class="btn btn-lime" type="submit">Save Telegram settings</button>
  </form>
  <?php if ($notificationLogs): ?>
    <hr class="divider">
    <h3>Recent notification log</h3>
    <div class="table-wrap">
      <table>
        <thead><tr><th>When</th><th>Event</th><th>Status</th><th>Detail</th></tr></thead>
        <tbody>
        <?php foreach ($notificationLogs as $nl): ?>
          <tr><td><?= e(format_dt($nl['created_at'], 'M j, g:i A')) ?></td><td><?= e($nl['event']) ?></td><td><span class="badge <?= $nl['status'] === 'sent' ? 'badge-success' : ($nl['status'] === 'failed' ? 'badge-danger' : 'badge-muted') ?>"><?= e(ucfirst($nl['status'])) ?></span></td><td class="tiny"><?= e($nl['detail']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  <?php endif; ?>
</section>

<section id="site" class="card section">
  <h2>Site, brand &amp; support</h2>
  <p class="small muted">Brand tokens drive the entire interface theme. Logo assets: optimized PNG (<code>/assets/img/logo.png</code>, 109 KB), WebP (<code>/assets/img/logo.webp</code>, 21 KB) and favicon, generated from the supplied brand mark via <code>php bin/optimize-logo.php</code>.</p>
  <form method="post" action="<?= e(url('/admin/settings/site')) ?>" data-once data-busy-text="Saving…">
    <?= csrf_field() ?>
    <div class="field-row">
      <div class="field"><label for="site_name">Site name</label><input id="site_name" name="site_name" type="text" value="<?= e((string) Settings::get('site_name', 'Khaleefah Reload')) ?>"></div>
      <div class="field"><label for="tagline">Tagline</label><input id="tagline" name="tagline" type="text" value="<?= e((string) Settings::get('tagline', 'Stay Connected. Stay Reloaded.')) ?>"></div>
    </div>
    <div class="field-row-3">
      <div class="field"><label for="support_email">Support email</label><input id="support_email" name="support_email" type="email" value="<?= e((string) Settings::get('support_email', '')) ?>"></div>
      <div class="field"><label for="support_phone">Support phone</label><input id="support_phone" name="support_phone" type="text" value="<?= e((string) Settings::get('support_phone', '')) ?>"></div>
      <div class="field"><label for="support_whatsapp">Support WhatsApp</label><input id="support_whatsapp" name="support_whatsapp" type="text" value="<?= e((string) Settings::get('support_whatsapp', '')) ?>" placeholder="2348012345678"></div>
    </div>
    <hr class="divider">
    <h3>Customer dashboard alert &amp; WhatsApp channel</h3>
    <div class="field">
      <label class="checkbox"><input type="checkbox" name="dashboard_marquee_enabled" value="1" <?= Settings::bool('dashboard_marquee_enabled') ? 'checked' : '' ?>> Show the scrolling notification marquee on the customer dashboard</label>
    </div>
    <div class="field">
      <label for="dashboard_marquee_text">Marquee alert text</label>
      <input id="dashboard_marquee_text" name="dashboard_marquee_text" type="text" maxlength="280" value="<?= e((string) Settings::get('dashboard_marquee_text', '')) ?>" placeholder="e.g. 🎉 Weekend promo: enjoy ₦1 off every airtime recharge!">
      <div class="hint">Plain text, up to 280 characters. Shown as a scrolling alert at the top of every customer dashboard when enabled and non-empty.</div>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="whatsapp_channel_url">WhatsApp channel URL</label>
        <input id="whatsapp_channel_url" name="whatsapp_channel_url" type="url" maxlength="300" value="<?= e((string) Settings::get('whatsapp_channel_url', '')) ?>" placeholder="https://whatsapp.com/channel/...">
        <div class="hint">Use an <code>https://</code> WhatsApp link (for example <code>https://whatsapp.com/channel/...</code> or <code>https://chat.whatsapp.com/...</code>). Leave blank to hide the button.</div>
      </div>
      <div class="field">
        <label for="whatsapp_channel_label">WhatsApp button label</label>
        <input id="whatsapp_channel_label" name="whatsapp_channel_label" type="text" maxlength="60" value="<?= e((string) Settings::get('whatsapp_channel_label', 'Join our WhatsApp channel')) ?>">
        <div class="hint">Shown on the customer dashboard and public home page when the channel URL is set.</div>
      </div>
    </div>
    <hr class="divider">
    <div class="field-row-3">
      <div class="field"><label for="currency">Currency</label><input id="currency" name="currency" type="text" value="<?= e((string) Settings::get('currency', 'NGN')) ?>"></div>
      <div class="field"><label for="timezone">Display timezone</label><select id="timezone" name="timezone"><?php foreach ($timezones as $tz): ?><option value="<?= e($tz) ?>" <?= Settings::get('timezone') === $tz ? 'selected' : '' ?>><?= e($tz) ?></option><?php endforeach; ?></select></div>
      <div class="field"><label for="logo">Logo path / URL</label><input id="logo" name="logo" type="text" value="<?= e((string) Settings::get('logo', '/assets/img/logo.png')) ?>"></div>
    </div>
    <div class="field-row-3">
      <div class="field"><label for="favicon">Favicon path / URL</label><input id="favicon" name="favicon" type="text" value="<?= e((string) Settings::get('favicon', '/assets/img/favicon.png')) ?>"></div>
      <?php foreach (['brand_ink' => 'Ink', 'brand_lime' => 'Lime accent', 'brand_paper' => 'Page background'] as $bk => $bl): ?>
        <div class="field"><label for="<?= e($bk) ?>"><?= e($bl) ?> (hex)</label><input id="<?= e($bk) ?>" name="<?= e($bk) ?>" type="text" pattern="#[0-9A-Fa-f]{6}" value="<?= e((string) Settings::get($bk, '#191917')) ?>"></div>
      <?php endforeach; ?>
    </div>
    <div class="field-row-3">
      <?php foreach (['brand_cream' => 'Cream tint', 'brand_muted' => 'Muted text', 'brand_border' => 'Border'] as $bk => $bl): ?>
        <div class="field"><label for="<?= e($bk) ?>"><?= e($bl) ?> (hex)</label><input id="<?= e($bk) ?>" name="<?= e($bk) ?>" type="text" pattern="#[0-9A-Fa-f]{6}" value="<?= e((string) Settings::get($bk, '#E7E8DF')) ?>"></div>
      <?php endforeach; ?>
    </div>
    <button class="btn btn-lime" type="submit">Save site settings</button>
  </form>
</section>
