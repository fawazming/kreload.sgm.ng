<?php
use App\Core\Money;
$face = (int) $faceValueKobo;
$charge = (int) $chargeKobo;
$discount = (int) $discountKobo;
$label = $quote['discount_label'] ?? '';
?>
<div class="container narrow" style="padding:0">
  <div class="section-head">
    <div><h1>Confirm your airtime recharge</h1><p class="muted" style="margin:0">Review everything before you submit. No wallet debit happens until you confirm.</p></div>
  </div>
  <div class="card">
    <dl class="kv">
      <dt>Service</dt><dd>Airtime recharge (instant)</dd>
      <dt>Network</dt><dd><?= e(ucfirst(strtolower($network['network_name'] ?? ''))) ?></dd>
      <dt>Recipient</dt><dd><?= e($recipient) ?></dd>
      <dt>Recharge value</dt><dd><?= e(Money::format($face)) ?></dd>
      <dt>Discount</dt><dd>−<?= e(Money::format($discount)) ?> <span class="muted small">(<?= e((string) $label) ?>)</span></dd>
      <dt>Total to pay</dt><dd style="font-size:1.15rem"><strong><?= e(Money::format($charge)) ?></strong></dd>
      <dt>Wallet balance</dt><dd><?= e(Money::format((int) $balanceKobo)) ?></dd>
    </dl>
    <hr class="divider">
    <?php if (!$sufficient): ?>
      <div class="flash flash-warning" style="margin-top:0">Your wallet balance is short by <strong><?= e(Money::format($charge - (int) $balanceKobo)) ?></strong>. Fund your wallet, then come back to confirm.</div>
      <div class="btn-row">
        <a class="btn btn-lime" href="<?= e(url('/wallet')) ?>">Fund wallet</a>
        <a class="btn btn-outline" href="<?= e(url('/buy-airtime?network=' . (int) ($network['network_id'] ?? 1))) ?>">Change recharge</a>
      </div>
    <?php else: ?>
      <form method="post" action="<?= e(url('/buy-airtime/purchase')) ?>" data-once data-busy-text="Processing recharge…">
        <?= csrf_field() ?>
        <input type="hidden" name="idempotency_key" value="<?= e($key) ?>">
        <div class="btn-row">
          <button class="btn btn-lime" type="submit">Confirm &amp; pay <?= e(Money::format($charge)) ?> for <?= e(Money::format($face)) ?> airtime</button>
          <a class="btn btn-outline" href="<?= e(url('/buy-airtime?network=' . (int) ($network['network_id'] ?? 1))) ?>">Cancel</a>
        </div>
        <p class="hint" style="margin-top:.7rem">Submitting twice or refreshing will never double-charge you. If the provider reports failure, <strong><?= e(Money::format($charge)) ?></strong> is refunded to your wallet automatically exactly once.</p>
      </form>
    <?php endif; ?>
  </div>
</div>
