<?php
use App\Support\Settings;
?>
<div class="section-head"><div><h1>Services &amp; policies</h1><p class="muted" style="margin:0">Control what customers can buy, registration, browsing and reconciliation thresholds.</p></div></div>
<form method="post" action="<?= e(url('/admin/services')) ?>" data-once data-busy-text="Saving…">
  <?= csrf_field() ?>
  <div class="grid grid-2 section">
    <div class="card">
      <h2>Services &amp; access</h2>
      <div class="field"><label class="checkbox"><input type="checkbox" name="data_enabled" value="1" <?= Settings::bool('data_enabled', true) ? 'checked' : '' ?>> Data purchases enabled</label></div>
      <div class="field"><label class="checkbox"><input type="checkbox" name="guest_browse" value="1" <?= Settings::bool('guest_browse', true) ? 'checked' : '' ?>> Allow guests to browse plans and prices</label><div class="hint">Guests can never purchase without signing in.</div></div>
      <div class="field"><label class="checkbox"><input type="checkbox" name="registration_enabled" value="1" <?= Settings::bool('registration_enabled', true) ? 'checked' : '' ?>> New customer registration enabled</label></div>
      <div class="field"><label class="checkbox"><input type="checkbox" name="maintenance_mode" value="1" <?= Settings::bool('maintenance_mode') ? 'checked' : '' ?>> Maintenance mode (storefront closed; admins can still sign in)</label></div>
      <hr class="divider">
      <h3>Enabled networks</h3>
      <div class="field-row-3">
        <?php foreach ([1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'] as $nid => $nname): ?>
          <label class="checkbox"><input type="checkbox" name="enabled_networks[]" value="<?= $nid ?>" <?= in_array($nid, $enabledNetworks, true) ? 'checked' : '' ?>> <?= e($nname) ?></label>
        <?php endforeach; ?>
      </div>
      <p class="hint">Data and airtime recharge are live via verified GladTidings endpoints. Cable TV and electricity remain disabled until their endpoints and account permissions are confirmed. Configure airtime discount, limits and networks on the <a href="<?= e(url('/admin/airtime')) ?>">Airtime recharge</a> page.</p>
    </div>
    <div class="card">
      <h2>Purchase limits &amp; automation</h2>
      <div class="field-row">
        <div class="field"><label for="min_funding_naira">Min wallet funding (₦)</label><input id="min_funding_naira" name="min_funding_naira" type="text" inputmode="decimal" value="<?= e((string) Settings::get('min_funding_naira', '100')) ?>"></div>
        <div class="field"><label for="max_funding_naira">Max wallet funding (₦)</label><input id="max_funding_naira" name="max_funding_naira" type="text" inputmode="decimal" value="<?= e((string) Settings::get('max_funding_naira', '500000')) ?>"></div>
      </div>
      <div class="field-row">
        <div class="field"><label for="min_purchase_naira">Min plan price (₦, 0 = no limit)</label><input id="min_purchase_naira" name="min_purchase_naira" type="text" inputmode="decimal" value="<?= e((string) Settings::get('min_purchase_naira', '0')) ?>"></div>
        <div class="field"><label for="max_purchase_naira">Max plan price (₦, 0 = no limit)</label><input id="max_purchase_naira" name="max_purchase_naira" type="text" inputmode="decimal" value="<?= e((string) Settings::get('max_purchase_naira', '0')) ?>"></div>
      </div>
      <hr class="divider">
      <div class="field-row-3">
        <div class="field"><label for="catalogue_cache_minutes">Catalogue cache (min)</label><input id="catalogue_cache_minutes" name="catalogue_cache_minutes" type="number" min="5" max="1440" value="<?= (int) Settings::get('catalogue_cache_minutes', '360') ?>"></div>
        <div class="field"><label for="reconcile_interval_minutes">Requery interval (min)</label><input id="reconcile_interval_minutes" name="reconcile_interval_minutes" type="number" min="1" max="1440" value="<?= (int) Settings::get('reconcile_interval_minutes', '10') ?>"></div>
        <div class="field"><label for="reconcile_max_age_minutes">Stale alert age (min)</label><input id="reconcile_max_age_minutes" name="reconcile_max_age_minutes" type="number" min="10" max="10080" value="<?= (int) Settings::get('reconcile_max_age_minutes', '180') ?>"></div>
      </div>
      <hr class="divider">
      <div class="field-row">
        <div class="field"><label for="launch_plan_id">Launch plan ID (pinned &amp; featured)</label><input id="launch_plan_id" name="launch_plan_id" type="text" value="<?= e((string) Settings::get('launch_plan_id', '265')) ?>"></div>
        <div class="field"><label for="featured_plan_ids">Featured plan IDs (comma separated)</label><input id="featured_plan_ids" name="featured_plan_ids" type="text" value="<?= e((string) Settings::get('featured_plan_ids', '265')) ?>"></div>
      </div>
      <p class="hint">Launch default: plan <strong>265</strong> — MTN DATA 10GB (AWOOF, 1 day).</p>
      <button class="btn btn-lime" type="submit">Save services &amp; policies</button>
    </div>
  </div>
</form>
