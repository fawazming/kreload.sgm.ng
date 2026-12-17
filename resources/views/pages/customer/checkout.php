<?php
use App\Core\Money;
$isPending = in_array($payment['status'], ['pending', 'processing'], true);
$isTerminalFail = in_array($payment['status'], ['expired', 'failed'], true);
?>
<div class="container narrow" style="padding:0">
  <div class="section-head">
    <div><h1>Complete your payment</h1><p class="muted" style="margin:0">Payment reference <strong><?= e($payment['reference']) ?></strong></p></div>
    <span class="badge <?= e(status_class($payment['status'])) ?>"><?= e(status_label($payment['status'])) ?></span>
  </div>

  <div class="card" style="margin-bottom:1rem">
    <dl class="kv">
      <dt>Wallet credit</dt><dd style="font-size:1.2rem"><?= e(Money::format((int) $amountKobo)) ?></dd>
      <dt>Total payable (incl. gateway fee)</dt><dd><?= e(Money::format((int) $payableKobo)) ?></dd>
      <dt>Gateway</dt><dd>Rivo — secure bank-transfer checkout</dd>
      <dt>Status</dt><dd><?= e(status_label($payment['status'])) ?></dd>
    </dl>
    <hr class="divider">
    <?php if ($isPending && !empty($payment['authorization_url'])): ?>
      <ol class="steps" style="margin-bottom:1rem">
        <li><div><strong>Open the Rivo checkout</strong><div class="small muted">You'll receive bank-transfer details. Complete the transfer for the total payable amount.</div></div></li>
        <li><div><strong>Return here and confirm</strong><div class="small muted">Tap “I have paid — confirm payment”. We verify directly with Rivo before crediting your wallet.</div></div></li>
      </ol>
      <a class="btn btn-lime btn-block" href="<?= e($payment['authorization_url']) ?>" target="_blank" rel="noopener">Open secure Rivo checkout ↗</a>
      <form method="post" action="<?= e(url('/wallet/verify')) ?>" style="margin-top:.75rem" data-once data-busy-text="Verifying with Rivo…">
        <?= csrf_field() ?>
        <input type="hidden" name="reference" value="<?= e($payment['reference']) ?>">
        <button class="btn btn-block" type="submit">I have paid — confirm payment</button>
      </form>
      <p class="hint" style="margin-top:.7rem">This page checks automatically. A browser redirect alone never credits your wallet — only verified Rivo confirmation does.</p>
      <div id="payment-poll" data-url="<?= e(url('/payments/rivo/' . rawurlencode($payment['reference']) . '/status')) ?>" data-wallet="<?= e(url('/wallet')) ?>"></div>
    <?php elseif ($isTerminalFail): ?>
      <div class="flash flash-error" style="margin-top:0">This payment session is <?= e($payment['status']) ?>. You were not credited. Start a fresh funding request if you still want to top up.</div>
      <div class="btn-row">
        <a class="btn btn-lime" href="<?= e(url('/wallet')) ?>">Start a new funding request</a>
      </div>
    <?php elseif ($payment['status'] === 'successful'): ?>
      <div class="flash flash-success" style="margin-top:0">Payment confirmed and wallet credited.</div>
      <a class="btn" href="<?= e(url('/wallet')) ?>">Back to wallet</a>
    <?php else: ?>
      <p class="muted">This payment session is not ready for checkout. Please start a new funding request.</p>
      <a class="btn btn-lime" href="<?= e(url('/wallet')) ?>">Back to wallet</a>
    <?php endif; ?>
  </div>
  <p class="small"><a href="<?= e(url('/wallet')) ?>">← Back to wallet</a></p>
</div>
