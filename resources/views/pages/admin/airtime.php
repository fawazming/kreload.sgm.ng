<?php
use App\Core\Money;
use App\Support\Settings;
$discountType = (string) Settings::get('airtime_discount_type', 'flat');
$enabled = Settings::bool('airtime_enabled', true);
?>
<div class="section-head">
  <div>
    <h1>Airtime recharge</h1>
    <p class="muted" style="margin:0">Customize the customer discount, limits and enabled networks for instant airtime top-up. Current offer: <strong><?= e($discountLabel) ?></strong>.</p>
  </div>
  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/catalogue')) ?>">Sync rates from catalogue</a>
</div>

<form method="post" action="<?= e(url('/admin/airtime')) ?>" data-once data-busy-text="Saving…">
  <?= csrf_field() ?>
  <div class="grid grid-2 section">
    <div class="card">
      <h2>Discount &amp; availability</h2>
      <div class="field"><label class="checkbox"><input type="checkbox" name="airtime_enabled" value="1" <?= $enabled ? 'checked' : '' ?>> Airtime recharge enabled</label></div>
      <hr class="divider">
      <div class="field-row">
        <div class="field">
          <label for="airtime_discount_type">Discount type</label>
          <select id="airtime_discount_type" name="airtime_discount_type">
            <option value="flat" <?= $discountType !== 'percent' ? 'selected' : '' ?>>Flat Naira off (default)</option>
            <option value="percent" <?= $discountType === 'percent' ? 'selected' : '' ?>>Percentage off</option>
          </select>
        </div>
        <div class="field">
          <label for="airtime_discount_value">Discount value</label>
          <input id="airtime_discount_value" name="airtime_discount_value" type="text" inputmode="decimal" required value="<?= e((string) Settings::get('airtime_discount_value', '1')) ?>">
          <div class="hint">Flat: Naira off each recharge (<strong>1</strong> = pay ₦999 for ₦1,000). Percent: <strong>1</strong> = 1% off (pay ₦990 for ₦1,000).</div>
        </div>
      </div>
      <hr class="divider">
      <div class="field-row-3">
        <div class="field"><label for="airtime_min_naira">Min recharge (₦)</label><input id="airtime_min_naira" name="airtime_min_naira" type="text" inputmode="decimal" required value="<?= e((string) Settings::get('airtime_min_naira', '50')) ?>"></div>
        <div class="field"><label for="airtime_max_naira">Max recharge (₦)</label><input id="airtime_max_naira" name="airtime_max_naira" type="text" inputmode="decimal" required value="<?= e((string) Settings::get('airtime_max_naira', '50000')) ?>"></div>
        <div class="field"><label for="airtime_default_naira">Default amount (₦)</label><input id="airtime_default_naira" name="airtime_default_naira" type="text" inputmode="decimal" required value="<?= e((string) Settings::get('airtime_default_naira', '100')) ?>"></div>
      </div>
      <p class="hint">Whole Naira amounts are validated server-side. The wallet is charged the face value minus the configured discount; the minimum customer charge is ₦1.00.</p>
    </div>

    <div class="card">
      <h2>Enabled networks</h2>
      <p class="muted small">Provider network IDs and estimated cost rates come from the verified GladTidings catalogue. Run a catalogue sync to refresh them.</p>
      <div class="field-row-3">
        <?php foreach ($allNetworks as $nid => $network): ?>
          <label class="checkbox"><input type="checkbox" name="airtime_networks[]" value="<?= (int) $nid ?>" <?= in_array((int) $nid, $enabledNetworks, true) ? 'checked' : '' ?>> <?= e(ucfirst(strtolower($network['network_name']))) ?> <span class="tiny muted">(net <?= (int) $nid ?>)</span></label>
        <?php endforeach; ?>
      </div>
      <hr class="divider">
      <h3>Live sample — ₦1,000 recharge</h3>
      <div class="table-wrap">
        <table>
          <thead><tr><th>Network</th><th class="num">Est. provider cost</th><th class="num">Discount</th><th class="num">Customer pays</th><th class="num">Margin</th></tr></thead>
          <tbody>
          <?php foreach ($previews as $nid => $p): $q = $p['quote_1000']; ?>
            <tr>
              <td><strong><?= e($p['network']['network_name']) ?></strong><?php if (!$p['enabled']): ?> <span class="pill">Disabled</span><?php endif; ?><div class="tiny muted">Rate <?= e(rtrim(rtrim(number_format((float) $p['network']['api_percent'], 2, '.', ''), '0'), '.')) ?>%</div></td>
              <td class="num"><?= e(Money::format((int) $q['provider_cost_kobo'])) ?></td>
              <td class="num">−<?= e(Money::format((int) $q['discount_kobo'])) ?></td>
              <td class="num"><strong><?= e(Money::format((int) $q['charge_kobo'])) ?></strong></td>
              <td class="num"><?= e(Money::format((int) $q['margin_kobo'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="hint">Provider cost is an estimate using the last synced airtime percentage; confirm actual charges in your GladTidings wallet summary. Margin = customer pays minus estimated provider cost.</p>
    </div>
  </div>
  <div class="btn-row" style="margin-bottom:1rem">
    <button class="btn btn-lime" type="submit">Save airtime settings</button>
  </div>
</form>

<div class="section">
  <div class="section-head"><h2>Recent airtime orders</h2><a class="small" href="<?= e(url('/admin/orders')) ?>">All orders</a></div>
  <div class="table-wrap">
    <?php if (!$recentOrders): ?>
      <div class="empty">No airtime orders yet.</div>
    <?php else: ?>
      <table>
        <thead><tr><th>Ref</th><th>Customer</th><th>Recharge</th><th>Recipient</th><th class="num">Charged</th><th>Status</th><th>Created</th></tr></thead>
        <tbody>
        <?php foreach ($recentOrders as $o): ?>
          <tr>
            <td><a href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>"><strong><?= e($o['merchant_ref']) ?></strong></a></td>
            <td><?= e($o['user_name']) ?><div class="tiny muted"><?= e($o['user_email']) ?></div></td>
            <td><?= e($o['network_name']) ?> · <?= e(Money::format((int) ($o['face_value_kobo'] ?? 0))) ?></td>
            <td><?= e($o['recipient']) ?></td>
            <td class="num"><?= e(Money::format((int) $o['amount_kobo'])) ?></td>
            <td><span class="badge <?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td>
            <td><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
