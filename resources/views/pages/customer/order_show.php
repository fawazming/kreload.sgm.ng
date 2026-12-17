<?php
use App\Core\Money;
$status = $order['status'];
$isAirtime = ($order['service'] ?? 'data') === 'airtime';
$banner = $isAirtime ? match ($status) {
    'successful' => ['card-cream', '✅ Recharge confirmed', 'The provider confirmed your airtime recharge was delivered successfully.'],
    'pending' => ['card', '⏳ Recharge pending', 'We have submitted your airtime recharge to the provider and it is still processing. We will re-check automatically — please do not buy again.'],
    'unknown' => ['card', '🔎 Recharge under review', 'The provider has not returned a final result yet (for example after a timeout). Your recharge will be rechecked; you will not be charged twice.'],
    'failed' => ['card', '❌ Recharge failed — refunded', 'The provider could not complete this airtime recharge. The amount was returned to your wallet.'],
    'reversed' => ['card', '↩ Recharge reversed — refunded', 'The provider reversed this airtime recharge and the amount was returned to your wallet.'],
    default => ['card', 'Recharge created', 'Your airtime recharge is being processed.'],
} : match ($status) {
    'successful' => ['card-cream', '✅ Purchase confirmed', 'The provider confirmed your data bundle was delivered successfully.'],
    'pending' => ['card', '⏳ Order pending', 'We have submitted your order to the provider and it is still processing. We will re-check automatically — please do not buy again.'],
    'unknown' => ['card', '🔎 Order under review', 'The provider has not returned a final result yet (for example after a timeout). Your order will be rechecked; you will not be charged twice.'],
    'failed' => ['card', '❌ Purchase failed — refunded', 'The provider could not complete this order. The amount was returned to your wallet.'],
    'reversed' => ['card', '↩ Purchase reversed — refunded', 'The provider reversed this transaction and the amount was returned to your wallet.'],
    default => ['card', 'Order created', 'Your order is being processed.'],
};
?>
<div class="section-head">
  <div><h1>Order <?= e($order['merchant_ref']) ?></h1><p class="muted" style="margin:0">Placed <?= e(format_dt($order['created_at'])) ?></p></div>
  <div class="btn-row">
    <a class="btn btn-sm btn-outline" href="<?= e(url('/orders/' . (int) $order['id'] . '/receipt')) ?>">View receipt</a>
    <a class="btn btn-sm btn-outline" href="<?= e(url('/orders')) ?>">All orders</a>
  </div>
</div>

<div class="card <?= e($banner[0]) ?>" style="margin-bottom:1rem">
  <h2 style="margin-bottom:.25rem"><?= e($banner[1]) ?></h2>
  <p style="margin:0"><?= e($banner[2]) ?></p>
</div>

<div class="grid grid-2">
  <div class="card">
    <h3>Order details</h3>
    <dl class="kv">
      <dt>Status</dt><dd><span class="badge <?= e(status_class($status)) ?>"><?= e(status_label($status)) ?></span></dd>
      <dt>Service</dt><dd><?= $isAirtime ? 'Airtime recharge' : 'Mobile data' ?></dd>
      <dt><?= $isAirtime ? 'Recharge' : 'Plan' ?></dt><dd><?= e($order['plan_name']) ?><?php if (!$isAirtime): ?> (ID <?= e($order['plan_id']) ?>)<?php endif; ?></dd>
      <dt>Network</dt><dd><?= e($order['network_name']) ?></dd>
      <?php if ($isAirtime): ?>
        <dt>Recharge value</dt><dd><?= e(Money::format((int) ($order['face_value_kobo'] ?? 0))) ?></dd>
        <dt>Discount</dt><dd>−<?= e(Money::format((int) ($order['face_value_kobo'] ?? 0) - (int) $order['amount_kobo'])) ?></dd>
      <?php else: ?>
        <dt>Allowance / validity</dt><dd><?= e($order['allowance']) ?> · <?= e($order['validity']) ?></dd>
      <?php endif; ?>
      <dt>Recipient</dt><dd><?= e($order['recipient']) ?></dd>
      <dt>Amount charged</dt><dd><?= e(Money::format((int) $order['amount_kobo'])) ?></dd>
      <dt>Merchant ref</dt><dd><?= e($order['merchant_ref']) ?></dd>
      <?php if (!empty($order['provider_reference'])): ?>
        <dt>Provider ref</dt><dd><?= e($order['provider_reference']) ?></dd>
      <?php endif; ?>
      <?php if (!empty($order['refunded_at'])): ?>
        <dt>Refunded</dt><dd><?= e(format_dt($order['refunded_at'])) ?></dd>
      <?php endif; ?>
    </dl>
  </div>
  <div class="card">
    <h3>Order timeline</h3>
    <ul class="timeline">
      <?php foreach ($events as $ev): ?>
        <li>
          <div class="t-event"><?= e(ucfirst(str_replace('_', ' ', $ev['event']))) ?></div>
          <?php if ($ev['detail'] !== ''): ?><div class="t-detail"><?= e($ev['detail']) ?></div><?php endif; ?>
          <div class="t-time"><?= e(format_dt($ev['created_at'])) ?></div>
        </li>
      <?php endforeach; ?>
    </ul>
    <?php if (in_array($status, ['pending', 'unknown'], true)): ?>
      <p class="hint">Status checks run automatically. Current status was last checked <?= e($order['last_checked_at'] ? format_dt($order['last_checked_at']) : 'at submission') ?>.</p>
    <?php endif; ?>
  </div>
</div>
