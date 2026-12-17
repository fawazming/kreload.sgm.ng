<?php use App\Core\Money; ?>
<div class="section-head">
  <div><h1>My orders</h1><p class="muted" style="margin:0">Every data purchase and its current status.</p></div>
  <a class="btn btn-lime btn-sm" href="<?= e(url('/buy-data')) ?>">Buy data</a>
</div>
<form class="filter-bar" method="get" action="<?= e(url('/orders')) ?>">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Ref, plan or recipient"></div>
  <div class="field"><label for="status">Status</label>
    <select id="status" name="status">
      <option value="">All statuses</option>
      <?php foreach (['pending' => 'Pending', 'successful' => 'Successful', 'failed' => 'Failed', 'unknown' => 'Under review', 'reversed' => 'Reversed'] as $k => $v): ?>
        <option value="<?= e($k) ?>" <?= $status === $k ? 'selected' : '' ?>><?= e($v) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <button class="btn btn-sm" type="submit">Filter</button>
</form>
<div class="table-wrap">
  <?php if (!$orders): ?>
    <div class="empty">No orders match your filters. <a href="<?= e(url('/buy-data')) ?>">Browse data plans</a>.</div>
  <?php else: ?>
    <table>
      <thead><tr><th>Reference</th><th>Plan</th><th>Recipient</th><th class="num">Amount</th><th>Status</th><th>Date</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($orders as $o): ?>
        <tr>
          <td><strong><?= e($o['merchant_ref']) ?></strong></td>
          <td><?= e($o['plan_name']) ?><div class="tiny muted"><?= e($o['network_name']) ?> · <?= e($o['validity']) ?></div></td>
          <td><?= e($o['recipient']) ?></td>
          <td class="num"><?= e(Money::format((int) $o['amount_kobo'])) ?></td>
          <td><span class="badge <?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td>
          <td><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></td>
          <td><a class="btn btn-sm btn-outline" href="<?= e(url('/orders/' . (int) $o['id'])) ?>">Details</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
