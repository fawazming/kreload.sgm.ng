<?php
use App\Core\Money;
use App\Support\Settings;
?>
<div class="section-head">
  <div><h1>Data catalogue</h1><p class="muted" style="margin:0">Cached GladTidings plans. Provider cost is kept separate from customer retail price (NGN kobo).</p></div>
  <form method="post" action="<?= e(url('/admin/catalogue/sync')) ?>" data-once data-busy-text="Syncing from GladTidings…" class="btn-row">
    <?= csrf_field() ?>
    <button class="btn btn-lime" type="submit">↻ Sync plans from GladTidings</button>
  </form>
</div>

<?php if ($providerMode === 'mock'): ?>
  <div class="flash flash-warning">Provider is in <strong>MOCK MODE</strong> — purchases and requeries return simulated responses and never call GladTidings. Switch to Live in Settings → Provider when credentials are ready.</div>
<?php endif; ?>
<div class="card card-cream" style="margin-bottom:1rem">
  <div class="small">
    <strong>Launch plan:</strong> MTN DATA 10GB with <strong>plan ID <?= e($launchPlanId) ?></strong> is pinned and featured at the top of the customer store.
    Price source: <code><?= e($providerPriceSource) ?></code>. Last sync: <?= $lastSync ? e(format_dt($lastSync['created_at'], 'M j, g:i A')) . ' — ' . e($lastSync['status']) : 'never' ?>.
    Retail price = provider price × (1 + markup%). Override per-plan below with a markup % or fixed price.
  </div>
</div>

<form class="filter-bar" method="get" action="<?= e(url('/admin/catalogue')) ?>">
  <div class="field"><label for="q">Search plans</label><input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Plan ID, name, type or allowance"></div>
  <div class="field"><label for="network">Network</label>
    <select id="network" name="network"><option value="0">All networks</option><?php foreach ([1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'] as $nid => $nname): ?><option value="<?= $nid ?>" <?= (int) $network === $nid ? 'selected' : '' ?>><?= e($nname) ?></option><?php endforeach; ?></select>
  </div>
  <button class="btn btn-sm" type="submit">Filter</button>
</form>

<div class="table-wrap">
  <?php if (!$plans): ?>
    <div class="empty">No plans in the local catalogue. Click “Sync plans from GladTidings”, or run <code>php bin/sync-catalogue.php</code>. The launch plan (ID 265) is seeded automatically during installation.</div>
  <?php else: ?>
    <table>
      <thead><tr><th>Plan ID</th><th>Plan</th><th>Network / type</th><th>Validity</th><th class="num">Provider cost</th><th class="num">Retail price</th><th>Per-plan override (%) / fixed ₦</th><th>Status</th></tr></thead>
      <tbody>
      <?php foreach ($plans as $p): ?>
        <tr>
          <td><strong><?= e($p['provider_plan_id']) ?></strong><?php if ((int) $p['featured'] === 1): ?><div><span class="pill pill-lime">Featured</span></div><?php endif; ?></td>
          <td><strong><?= e($p['plan_name']) ?></strong><div class="tiny muted"><?= e($p['allowance']) ?><?= $p['plan_type'] !== '' ? ' · ' . e($p['plan_type']) : '' ?></div></td>
          <td><?= e($p['network_name']) ?></td>
          <td><?= e($p['validity'] ?: '—') ?></td>
          <td class="num"><?= e(Money::format((int) $p['provider_price_kobo'])) ?><div class="tiny muted">raw <?= e(number_format((int) $p['provider_price_kobo'] / 100, 2)) ?></div></td>
          <td class="num"><strong><?= e(Money::format((int) $p['retail_price_kobo'])) ?></strong><div class="tiny muted">margin <?= e(Money::format((int) $p['retail_price_kobo'] - (int) $p['provider_price_kobo'])) ?></div></td>
          <td>
            <form method="post" action="<?= e(url('/admin/catalogue/' . (int) $p['id'] . '/pricing')) ?>" class="inline-form" data-once data-busy-text="Saving…">
              <?= csrf_field() ?>
              <input type="text" name="markup_percent" inputmode="decimal" placeholder="%" value="<?= $p['markup_percent'] !== null ? e($p['markup_percent']) : '' ?>" aria-label="Markup percent for plan <?= e($p['provider_plan_id']) ?>">
              <input type="text" name="fixed_price" inputmode="decimal" placeholder="Fixed ₦" value="<?= $p['fixed_price_kobo'] !== null ? e(Money::format((int) $p['fixed_price_kobo'], false)) : '' ?>" aria-label="Fixed price for plan <?= e($p['provider_plan_id']) ?>">
              <button class="btn btn-sm btn-outline" type="submit">Save</button>
            </form>
          </td>
          <td>
            <span class="badge <?= (int) $p['active'] === 1 ? 'badge-success' : 'badge-muted' ?>"><?= (int) $p['active'] === 1 ? 'Active' : 'Disabled' ?></span>
            <form method="post" action="<?= e(url('/admin/catalogue/' . (int) $p['id'] . '/toggle')) ?>" style="margin-top:.35rem">
              <?= csrf_field() ?>
              <button class="btn btn-sm btn-outline" type="submit"><?= (int) $p['active'] === 1 ? 'Disable' : 'Enable' ?></button>
            </form>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>

<section class="section">
  <h2>Sync history</h2>
  <div class="table-wrap">
    <?php if (!$logs): ?><div class="empty">No syncs recorded yet.</div><?php else: ?>
      <table>
        <thead><tr><th>When</th><th>Status</th><th>Plans</th><th>Message</th></tr></thead>
        <tbody>
        <?php foreach ($logs as $log): ?>
          <tr><td><?= e(format_dt($log['created_at'], 'M j, g:i A')) ?></td><td><span class="badge <?= $log['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= e(ucfirst($log['status'])) ?></span></td><td><?= (int) $log['plans_count'] ?></td><td><?= e($log['message']) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</section>
