<?php
use App\Core\Money;
?>
<div class="section-head">
  <div><h1>Pricing &amp; markup</h1><p class="muted" style="margin:0">Set your selling price as a percentage markup on GladTidings' provider price. All maths is integer kobo (rounded up).</p></div>
  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/catalogue')) ?>">Per-plan overrides</a>
</div>

<div class="notice" style="margin-bottom:1rem">
  <strong>Precedence (highest first):</strong> 1) per-plan fixed retail price → 2) per-plan markup % → 3) per-network markup % → 4) global markup %.
  Retail = <code>ceil(provider_price × (1 + percent/100))</code>, minimum ₦1.00. Saving a markup instantly recalculates every applicable active plan. Provider prices are never hardcoded; sync them from GladTidings.
</div>

<div class="grid grid-2 section">
  <div class="card card-cream">
    <h2>Global markup</h2>
    <p class="small muted">Applies to every plan that doesn't have a network or plan override.</p>
    <form method="post" action="<?= e(url('/admin/pricing')) ?>" class="inline-form" data-once data-busy-text="Saving…">
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="global">
      <div class="field" style="width:150px"><label for="global-percent">Markup %</label><input id="global-percent" type="text" name="percent" inputmode="decimal" required value="<?= e((string) $globalPercent) ?>" style="width:100%"></div>
      <button class="btn btn-lime" type="submit" style="margin-bottom:.1rem">Save &amp; recalculate all</button>
    </form>
    <p class="small" style="margin:.75rem 0 0">Example: provider price ₦250.00 with 10% markup → customer price <strong><?= e(Money::format((int) ceil(25000 * 1.10))) ?></strong>.</p>
  </div>
  <div class="card">
    <h2>Per-network markup</h2>
    <p class="small muted">Overrides the global markup for a whole network.</p>
    <?php foreach ([1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'] as $nid => $nname): ?>
      <form method="post" action="<?= e(url('/admin/pricing')) ?>" class="inline-form" style="margin-bottom:.5rem" data-once data-busy-text="Saving…">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="network">
        <input type="hidden" name="network_id" value="<?= $nid ?>">
        <span style="min-width:70px;font-weight:700"><?= e($nname) ?></span>
        <input type="text" name="percent" inputmode="decimal" placeholder="Use global" value="<?= isset($networkMarkups[$nid]) ? e((string) $networkMarkups[$nid]) : '' ?>" aria-label="<?= e($nname) ?> markup percent">
        <button class="btn btn-sm btn-outline" type="submit">Save</button>
      </form>
    <?php endforeach; ?>
    <p class="hint">Leave a network field blank and save to clear that override — it will inherit the global markup again.</p>
  </div>
</div>

<section class="section">
  <h2>Current active plans (top 150)</h2>
  <div class="table-wrap">
    <?php if (!$plans): ?><div class="empty">No active plans. Sync the catalogue first.</div><?php else: ?>
      <table>
        <thead><tr><th>Plan ID</th><th>Plan</th><th>Network</th><th class="num">Provider price</th><th class="num">Your retail price</th><th class="num">Profit / plan</th><th>Override</th></tr></thead>
        <tbody>
        <?php foreach ($plans as $p): ?>
          <tr>
            <td><strong><?= e($p['provider_plan_id']) ?></strong><?php if ((int) $p['featured'] === 1): ?> <span class="pill pill-lime">Featured</span><?php endif; ?></td>
            <td><?= e($p['plan_name']) ?></td>
            <td><?= e($p['network_name']) ?></td>
            <td class="num"><?= e(Money::format((int) $p['provider_price_kobo'])) ?></td>
            <td class="num"><strong><?= e(Money::format((int) $p['retail_price_kobo'])) ?></strong></td>
            <td class="num"><?= e(Money::format((int) $p['retail_price_kobo'] - (int) $p['provider_price_kobo'])) ?></td>
            <td class="tiny"><?= $p['fixed_price_kobo'] !== null ? 'Fixed ' . e(Money::format((int) $p['fixed_price_kobo'])) : ($p['markup_percent'] !== null ? e($p['markup_percent']) . '%' : 'Inherited') ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</section>
