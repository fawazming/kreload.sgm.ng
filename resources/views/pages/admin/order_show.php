<?php
use App\Core\Money;
$isAirtime = ($order['service'] ?? 'data') === 'airtime';
$pretty = '';
if (!empty($order['provider_response'])) {
    $decoded = json_decode((string) $order['provider_response'], true);
    $pretty = is_array($decoded) ? json_encode($decoded, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) : (string) $order['provider_response'];
}
?>
<div class="section-head">
  <div><h1>Order <?= e($order['merchant_ref']) ?></h1><p class="muted" style="margin:0">Created <?= e(format_dt($order['created_at'])) ?> · Customer <a href="<?= e(url('/admin/users/' . (int) $order['user_id'])) ?>"><?= e($order['user_name']) ?></a> (<?= e($order['user_email']) ?>)</p></div>
  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/orders')) ?>">← All orders</a>
</div>

<div class="grid grid-2 section">
  <div class="card">
    <h2>Details</h2>
    <dl class="kv">
      <dt>Status</dt><dd><span class="badge <?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></dd>
      <dt>Service</dt><dd><?= $isAirtime ? 'Airtime recharge' : 'Mobile data' ?> · <?= e($order['network_name']) ?></dd>
      <dt><?= $isAirtime ? 'Recharge' : 'Plan' ?></dt><dd><?= e($order['plan_name']) ?><?php if (!$isAirtime): ?> (ID <?= e($order['plan_id']) ?>)<?php endif; ?></dd>
      <?php if ($isAirtime): ?>
        <dt>Recharge value</dt><dd><?= e(Money::format((int) ($order['face_value_kobo'] ?? 0))) ?></dd>
        <dt>Discount</dt><dd>−<?= e(Money::format((int) ($order['face_value_kobo'] ?? 0) - (int) $order['amount_kobo'])) ?></dd>
      <?php else: ?>
        <dt>Allowance / validity</dt><dd><?= e($order['allowance']) ?> · <?= e($order['validity']) ?></dd>
      <?php endif; ?>
      <dt>Recipient</dt><dd><?= e($order['recipient']) ?></dd>
      <dt>Customer paid</dt><dd><?= e(Money::format((int) $order['amount_kobo'])) ?></dd>
      <dt>Provider cost</dt><dd><?= e(Money::format((int) $order['provider_cost_kobo'])) ?></dd>
      <dt>Merchant ref</dt><dd><?= e($order['merchant_ref']) ?></dd>
      <dt>Provider ref</dt><dd><?= e($order['provider_reference'] ?: '—') ?></dd>
      <dt>Raw provider status</dt><dd><?= e($order['provider_status'] ?: '—') ?></dd>
      <dt>Refunded at</dt><dd><?= e($order['refunded_at'] ? format_dt($order['refunded_at']) : 'Not refunded') ?></dd>
      <dt>Requery count</dt><dd><?= (int) $order['requery_count'] ?></dd>
      <dt>Last checked</dt><dd><?= e($order['last_checked_at'] ? format_dt($order['last_checked_at']) : 'Never') ?></dd>
    </dl>
    <?php if (in_array($order['status'], ['pending', 'unknown'], true)): ?>
      <hr class="divider">
      <form method="post" action="<?= e(url('/admin/orders/' . (int) $order['id'] . '/requery')) ?>" data-once data-busy-text="Checking provider…">
        <?= csrf_field() ?>
        <button class="btn btn-lime" type="submit">Requery provider for this order</button>
        <p class="hint">Uses the provider reference. Requery never debits the customer again; a confirmed failure triggers exactly one automatic refund.</p>
      </form>
    <?php elseif ($order['status'] === 'successful'): ?>
      <p class="hint">Successful orders are final and are never downgraded by status refreshes.</p>
    <?php else: ?>
      <p class="hint">Final/refunded orders are not requeried. Corrections must be handled as new compensating entries with an admin audit trail.</p>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Order timeline</h2>
    <ul class="timeline">
      <?php foreach ($events as $ev): ?>
        <li><div class="t-event"><?= e(ucfirst(str_replace('_', ' ', $ev['event']))) ?></div><?php if ($ev['detail'] !== ''): ?><div class="t-detail"><?= e($ev['detail']) ?></div><?php endif; ?><div class="t-time"><?= e(format_dt($ev['created_at'])) ?></div></li>
      <?php endforeach; ?>
    </ul>
  </div>
</div>

<div class="grid grid-2 section">
  <div class="card">
    <h2>Ledger entries for this order</h2>
    <div class="table-wrap">
      <?php if (!$ledger): ?><div class="empty">No ledger entries linked (unexpected).</div><?php else: ?>
        <table>
          <thead><tr><th>Type</th><th>Category</th><th>Reference</th><th class="num">Amount</th><th class="num">Balance after</th></tr></thead>
          <tbody>
          <?php foreach ($ledger as $l): ?>
            <tr><td><?= e(ucfirst($l['entry_type'])) ?></td><td><?= e($l['category']) ?></td><td class="tiny"><?= e($l['reference']) ?></td><td class="num"><?= e(Money::format((int) $l['amount_kobo'])) ?></td><td class="num"><?= e(Money::format((int) $l['balance_after_kobo'])) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <p class="hint">A debit funds the purchase; a credit with category <code>order_refund</code> is the single automatic refund (unique reference prevents duplicates).</p>
  </div>
  <div class="card">
    <h2>Provider diagnostics (sanitized)</h2>
    <p class="small muted">Safe message: <?= e($order['provider_message'] ?: '—') ?></p>
    <pre class="code"><?= e($pretty !== '' ? $pretty : 'No provider response stored yet.') ?></pre>
    <p class="hint">Authorization headers, API tokens and secrets are never stored or displayed.</p>
  </div>
</div>
