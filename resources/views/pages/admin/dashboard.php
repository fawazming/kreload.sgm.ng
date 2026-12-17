<?php
use App\Core\Money;
$m = $metrics;
?>
<div class="section-head">
  <div><h1>Admin dashboard</h1><p class="muted" style="margin:0">Business overview for the last <?= (int) $range ?> days.</p></div>
  <div class="tabs" style="margin:0">
    <?php foreach ([7, 30, 90] as $d): ?><a class="tab <?= (int) $range === $d ? 'active' : '' ?>" href="<?= e(url('/admin?days=' . $d)) ?>"><?= $d ?> days</a><?php endforeach; ?>
  </div>
</div>

<div class="grid grid-4 section">
  <div class="stat"><div class="label">Total customers</div><div class="value"><?= (int) $m['users'] ?></div></div>
  <div class="stat"><div class="label">Orders (all time)</div><div class="value"><?= (int) $m['orders'] ?></div><div class="tiny muted"><?= (int) $m['orders_range'] ?> in range</div></div>
  <div class="stat"><div class="label">Successful sales (range)</div><div class="value"><?= e(Money::format((int) $m['sales_range_kobo'])) ?></div><div class="tiny muted">All time volume <?= e(Money::format((int) $m['successful_volume_kobo'])) ?></div></div>
  <div class="stat"><div class="label">Wallet liabilities</div><div class="value"><?= e(Money::format((int) $m['wallet_liabilities_kobo'])) ?></div><div class="tiny muted">Customer balances</div></div>
</div>
<div class="grid grid-4 section">
  <div class="stat"><div class="label">Pending / review</div><div class="value"><?= (int) $m['pending'] ?></div></div>
  <div class="stat"><div class="label">Failed / reversed</div><div class="value"><?= (int) $m['failed'] ?></div></div>
  <div class="stat"><div class="label">Rivo funding (range)</div><div class="value"><?= e(Money::format((int) $m['funding_range_kobo'])) ?></div></div>
  <div class="stat"><div class="label">Catalogue last sync</div><div class="value" style="font-size:1rem"><?= $lastSync ? e(format_dt($lastSync['created_at'], 'M j, g:i A')) : 'Never' ?></div><div class="tiny muted"><a href="<?= e(url('/admin/catalogue')) ?>">Manage catalogue</a></div></div>
</div>

<?php if ($stale['count'] > 0): ?>
  <div class="flash flash-warning"><?= (int) $stale['count'] ?> pending order(s) are older than <?= (int) $stale['threshold_minutes'] ?> minutes. Run reconciliation from <a href="<?= e(url('/admin/health')) ?>">System health</a>.</div>
<?php endif; ?>

<div class="section grid grid-2">
  <div>
    <div class="section-head"><h2>Recent orders</h2><a class="small" href="<?= e(url('/admin/orders')) ?>">All orders</a></div>
    <div class="table-wrap">
      <?php if (!$recentOrders): ?><div class="empty">No orders yet.</div><?php else: ?>
        <table>
          <thead><tr><th>Ref</th><th>Customer</th><th>Plan</th><th class="num">Amount</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($recentOrders as $o): ?>
            <tr>
              <td><a href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>"><strong><?= e($o['merchant_ref']) ?></strong></a><div class="tiny muted"><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></div></td>
              <td><?= e($o['user_name']) ?></td>
              <td><?= e($o['plan_name']) ?></td>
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
    <div class="section-head"><h2>Pending &amp; review</h2><a class="small" href="<?= e(url('/admin/health')) ?>">Reconcile</a></div>
    <div class="table-wrap">
      <?php if (!$pendingOrders): ?><div class="empty">No pending orders. 🎉</div><?php else: ?>
        <table>
          <thead><tr><th>Ref</th><th>Plan</th><th>Created</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($pendingOrders as $o): ?>
            <tr>
              <td><?= e($o['merchant_ref']) ?><div class="tiny muted">Last checked: <?= e($o['last_checked_at'] ? format_dt($o['last_checked_at'], 'M j, g:i A') : 'never') ?></div></td>
              <td><?= e($o['plan_name']) ?></td>
              <td><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></td>
              <td><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <div class="section-head" style="margin-top:1.25rem"><h2>Newest customers</h2><a class="small" href="<?= e(url('/admin/users')) ?>">All customers</a></div>
    <div class="table-wrap">
      <?php if (!$recentUsers): ?><div class="empty">No customers yet.</div><?php else: ?>
        <table>
          <thead><tr><th>Name</th><th>Email</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($recentUsers as $u): ?>
            <tr><td><a href="<?= e(url('/admin/users/' . (int) $u['id'])) ?>"><strong><?= e($u['name']) ?></strong></a></td><td><?= e($u['email']) ?></td><td><span class="badge <?= $u['status'] === 'active' ? 'badge-success' : 'badge-danger' ?>"><?= e(ucfirst($u['status'])) ?></span></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <p class="tiny muted" style="margin-top:.75rem">Last reconciliation: <?= $lastReconcile ? e(format_dt((string) $lastReconcile)) : 'never' ?>.</p>
  </div>
</div>
