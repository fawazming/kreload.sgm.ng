<?php
use App\Core\Money;
$siteName = $settings['site_name'] ?? 'Khaleefah Reload';
$isAirtime = ($order['service'] ?? 'data') === 'airtime';
?>
<div class="receipt" id="receipt">
  <div class="receipt-head">
    <div style="display:flex;gap:.7rem;align-items:center">
      <img src="<?= e(url($settings['logo'] ?? '/assets/img/logo.png')) ?>" alt="<?= e($siteName) ?> logo" width="56" height="56">
      <div>
        <div style="font-weight:800;font-size:1.1rem"><?= e($siteName) ?></div>
        <div class="tiny muted"><?= e($settings['tagline'] ?? 'Stay Connected. Stay Reloaded.') ?></div>
      </div>
    </div>
    <div style="text-align:right">
      <div class="tiny muted">TRANSACTION RECEIPT</div>
      <div><span class="badge <?= e(status_class($order['status'])) ?>"><?= e(status_label($order['status'])) ?></span></div>
    </div>
  </div>
  <dl class="kv">
    <dt>Merchant reference</dt><dd><?= e($order['merchant_ref']) ?></dd>
    <dt>Date</dt><dd><?= e(format_dt($order['created_at'])) ?> (<?= e($settings['timezone'] ?? 'Africa/Lagos') ?>)</dd>
    <dt>Customer</dt><dd><?= e($user['name'] ?? '') ?> · <?= e($user['email'] ?? '') ?></dd>
    <dt>Service</dt><dd><?= $isAirtime ? 'Airtime Recharge' : 'Mobile Data' ?> · <?= e($order['network_name']) ?></dd>
    <?php if ($isAirtime): ?>
      <dt>Recharge value</dt><dd><?= e(Money::format((int) ($order['face_value_kobo'] ?? 0))) ?></dd>
      <dt>Discount</dt><dd>−<?= e(Money::format((int) ($order['face_value_kobo'] ?? 0) - (int) $order['amount_kobo'])) ?></dd>
    <?php else: ?>
      <dt>Plan</dt><dd><?= e($order['plan_name']) ?> (<?= e($order['allowance']) ?>, <?= e($order['validity']) ?>)</dd>
    <?php endif; ?>
    <dt>Recipient</dt><dd><?= e($order['recipient']) ?></dd>
    <dt>Amount charged</dt><dd style="font-size:1.15rem"><?= e(Money::format((int) $order['amount_kobo'])) ?></dd>
    <dt>Wallet debit</dt><dd><?= e(Money::format((int) $order['amount_kobo'])) ?></dd>
    <?php if (!empty($order['refunded_at'])): ?>
      <dt>Refund</dt><dd>+<?= e(Money::format((int) $order['amount_kobo'])) ?> credited back on <?= e(format_dt($order['refunded_at'])) ?></dd>
    <?php endif; ?>
    <?php if (!empty($order['provider_reference'])): ?>
      <dt>Provider reference</dt><dd><?= e($order['provider_reference']) ?></dd>
    <?php endif; ?>
    <dt>Provider status</dt><dd><?= e($order['provider_status'] ?: 'Awaiting confirmation') ?></dd>
  </dl>
  <hr class="divider">
  <p class="tiny muted">This receipt is generated from Khaleefah Reload's immutable order and wallet ledger records. Purchases are confirmed only from verified provider responses. Keep this receipt for your records.</p>
  <div class="btn-row no-print" style="margin-top:1rem">
    <button class="btn" type="button" data-print>Print / save as PDF</button>
    <a class="btn btn-outline" href="<?= e(url('/orders/' . (int) $order['id'])) ?>">Back to order</a>
  </div>
</div>
