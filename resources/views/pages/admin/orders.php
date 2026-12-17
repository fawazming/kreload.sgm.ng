<?php use App\Core\Money; ?>
<div class="section-head">
  <div><h1>Orders</h1><p class="muted" style="margin:0">All data and airtime orders with provider status and reconciliation state.</p></div>
  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/export/orders')) ?>">Export CSV</a>
</div>
<form class="filter-bar" method="get" action="<?= e(url('/admin/orders')) ?>">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Merchant ref, provider ref, recipient, email, plan"></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status">
      <option value="">All</option>
      <?php foreach (['pending' => 'Pending', 'successful' => 'Successful', 'failed' => 'Failed', 'unknown' => 'Under review', 'reversed' => 'Reversed'] as $k => $v): ?>
        <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button class="btn btn-sm" type="submit">Filter</button>
</form>
<div class="table-wrap">
  <?php if (!$orders): ?><div class="empty">No orders found.</div><?php else: ?>
    <table>
      <thead><tr><th>Ref</th><th>Customer</th><th>Plan / recipient</th><th class="num">Amount</th><th>Status</th><th>Provider ref</th><th>Created</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><a href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>"><strong><?= e($o['merchant_ref']) ?></strong></a></td>
          <td><?= e($o['user_name']) ?><div class="tiny muted"><?= e($o['user_email']) ?></div></td>
          <td><span class="pill"><?= ($o['service'] ?? 'data') === 'airtime' ? 'Airtime' : 'Data' ?></span><div><?= e($o['plan_name']) ?></div><div class="tiny muted">To: <?= e($o['recipient']) ?></div></td>
          <td class="num"><?= e(Money::format((int) $o['amount_kobo'])) ?><?php if (!empty($o['refunded_at'])): ?><div class="tiny" style="color:var(--success)">Refunded</div><?php endif; ?></td>
          <td><span class="badge <?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td>
          <td class="tiny"><?= e($o['provider_reference'] ?: '—') ?></td>
          <td><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></td>
          <td><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>">Open</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
