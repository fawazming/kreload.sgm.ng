<?php
use App\Core\Money;
$stats = $stats ?? [];
?>
<section class="balance-hero">
  <div>
    <div class="muted small">Wallet balance</div>
    <div class="balance"><?= e(Money::format((int) $balanceKobo)) ?></div>
    <div class="muted small" style="margin-top:.35rem">Hello <?= e(explode(' ', (string) $user['name'])[0]) ?> — ready to reload?</div>
  </div>
  <div class="btn-row">
    <a class="btn btn-lime" href="<?= e(url('/wallet')) ?>">Fund wallet</a>
    <a class="btn btn-outline" style="color:var(--paper);border-color:#55554d" href="<?= e(url('/buy-data')) ?>">Buy data</a>
  </div>
</section>

<section class="section">
  <div class="grid grid-4">
    <div class="stat"><div class="label">Total orders</div><div class="value"><?= (int) ($stats['total'] ?? 0) ?></div></div>
    <div class="stat"><div class="label">Successful</div><div class="value"><?= (int) ($stats['successful'] ?? 0) ?></div></div>
    <div class="stat"><div class="label">Pending</div><div class="value"><?= (int) ($stats['pending'] ?? 0) ?></div></div>
    <div class="stat"><div class="label">Failed / reversed</div><div class="value"><?= (int) ($stats['failed'] ?? 0) ?></div></div>
  </div>
</section>

<?php if ($featuredPlans): ?>
<section class="section">
  <div class="section-head">
    <div><h2>Quick buy</h2><p class="muted" style="margin:0">Featured plans from the live catalogue.</p></div>
    <a class="btn btn-outline btn-sm" href="<?= e(url('/buy-data')) ?>">All plans</a>
  </div>
  <div class="grid grid-4">
    <?php foreach ($featuredPlans as $plan): ?>
      <div class="card">
        <div class="plan-name"><?= e($plan['plan_name']) ?></div>
        <div class="plan-meta muted small"><?= e($plan['network_name']) ?> · <?= e($plan['validity'] ?: '—') ?></div>
        <div class="plan-price" style="margin:.45rem 0"><?= e(Money::format((int) $plan['retail_price_kobo'])) ?></div>
        <div class="plan-tags">
          <span class="pill"><?= e($plan['allowance']) ?></span>
          <?php if ((int) $plan['featured'] === 1): ?><span class="pill pill-lime">Featured</span><?php endif; ?>
        </div>
        <a class="btn btn-sm btn-block" style="margin-top:.75rem" href="<?= e(url('/buy-data?network=' . (int) $plan['network_id'])) ?>">Buy now</a>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="section grid grid-2">
  <div>
    <div class="section-head"><h2>Recent orders</h2><a class="small" href="<?= e(url('/orders')) ?>">View all</a></div>
    <div class="table-wrap">
      <?php if (!$recentOrders): ?>
        <div class="empty">No orders yet. <a href="<?= e(url('/buy-data')) ?>">Buy your first data plan</a>.</div>
      <?php else: ?>
        <table>
          <thead><tr><th>Plan</th><th>Recipient</th><th class="num">Amount</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($recentOrders as $o): ?>
            <tr>
              <td><a href="<?= e(url('/orders/' . (int) $o['id'])) ?>"><strong><?= e($o['plan_name']) ?></strong></a><div class="tiny muted"><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></div></td>
              <td><?= e($o['recipient']) ?></td>
              <td class="num"><?= e(Money::format((int) $o['amount_kobo'])) ?></td>
              <td><span class="badge <?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <div class="section-head"><h2>Recent wallet activity</h2><a class="small" href="<?= e(url('/transactions')) ?>">View all</a></div>
    <div class="table-wrap">
      <?php if (!$recentLedger): ?>
        <div class="empty">No wallet activity yet. <a href="<?= e(url('/wallet')) ?>">Fund your wallet</a> to get started.</div>
      <?php else: ?>
        <table>
          <thead><tr><th>Description</th><th class="num">Amount</th><th class="num">Balance</th></tr></thead>
          <tbody>
          <?php foreach ($recentLedger as $l): ?>
            <tr>
              <td><strong><?= e($l['description']) ?></strong><div class="tiny muted"><?= e(format_dt($l['created_at'], 'M j, g:i A')) ?></div></td>
              <td class="num" style="color:<?= $l['entry_type'] === 'credit' ? 'var(--success)' : 'var(--ink)' ?>"><?= $l['entry_type'] === 'credit' ? '+' : '−' ?><?= e(Money::format((int) $l['amount_kobo'])) ?></td>
              <td class="num"><?= e(Money::format((int) $l['balance_after_kobo'])) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</section>
