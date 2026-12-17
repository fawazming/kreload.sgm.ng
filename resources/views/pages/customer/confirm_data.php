<?php
use App\Core\Money;
$price = (int) $plan['retail_price_kobo'];
?>
<div class="container narrow" style="padding:0">
  <div class="section-head">
    <div><h1>Confirm your data purchase</h1><p class="muted" style="margin:0">Review everything before you submit. No purchase happens until you confirm.</p></div>
  </div>
  <div class="card">
    <dl class="kv">
      <dt>Plan</dt><dd><?= e($plan['plan_name']) ?> (Plan ID <?= e($plan['provider_plan_id']) ?>)</dd>
      <dt>Network</dt><dd><?= e($plan['network_name']) ?></dd>
      <dt>Data allowance</dt><dd><?= e($plan['allowance']) ?><?= $plan['plan_type'] !== '' ? ' · ' . e($plan['plan_type']) : '' ?></dd>
      <dt>Validity</dt><dd><?= e($plan['validity'] ?: '—') ?></dd>
      <dt>Recipient</dt><dd><?= e($recipient) ?></dd>
      <dt>Price</dt><dd style="font-size:1.15rem"><?= e(Money::format($price)) ?></dd>
      <dt>Wallet balance</dt><dd><?= e(Money::format((int) $balanceKobo)) ?></dd>
    </dl>
    <hr class="divider">
    <?php if (!$sufficient): ?>
      <div class="flash flash-warning" style="margin-top:0">Your wallet balance is short by <strong><?= e(Money::format($price - (int) $balanceKobo)) ?></strong>. Fund your wallet, then come back to confirm.</div>
      <div class="btn-row">
        <a class="btn btn-lime" href="<?= e(url('/wallet')) ?>">Fund wallet</a>
        <a class="btn btn-outline" href="<?= e(url('/buy-data?network=' . (int) $plan['network_id'])) ?>">Choose another plan</a>
      </div>
    <?php else: ?>
      <form method="post" action="<?= e(url('/buy-data/purchase')) ?>" data-once data-busy-text="Processing purchase…">
        <?= csrf_field() ?>
        <input type="hidden" name="idempotency_key" value="<?= e($key) ?>">
        <div class="btn-row">
          <button class="btn btn-lime" type="submit">Confirm &amp; pay <?= e(Money::format($price)) ?></button>
          <a class="btn btn-outline" href="<?= e(url('/buy-data?network=' . (int) $plan['network_id'])) ?>">Cancel</a>
        </div>
        <p class="hint" style="margin-top:.7rem">Submitting twice or refreshing will never double-charge you. If the provider reports failure, the amount is automatically refunded to your wallet exactly once.</p>
      </form>
    <?php endif; ?>
  </div>
</div>
