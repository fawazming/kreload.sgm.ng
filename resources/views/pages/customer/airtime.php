<?php
use App\Core\Money;
$loggedIn = $user !== null;
$selected = $networks[$selectedNetwork] ?? null;
$sample = $sampleQuote ?? null;
?>
<div class="section-head">
  <div>
    <h1>Buy airtime</h1>
    <p class="muted" style="margin:0">Instant airtime recharge on MTN, Glo, Airtel and 9mobile. Current offer: <strong><?= e($discountLabel) ?></strong>.</p>
  </div>
  <div class="btn-row">
    <?php if ($loggedIn): ?>
      <span class="pill">Wallet: <?= e(Money::format((int) $wallet['balance_kobo'])) ?></span>
      <a class="btn btn-outline btn-sm" href="<?= e(url('/wallet')) ?>">Fund wallet</a>
    <?php else: ?>
      <a class="btn btn-lime btn-sm" href="<?= e(url('/login')) ?>">Sign in to buy</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($sample): ?>
<div class="launch-card section" style="margin-top:.5rem">
  <div>
    <span class="tag">AIRTIME OFFER</span>
    <h2 style="margin-bottom:.2rem">Pay <?= e(Money::format((int) $sample['charge_kobo'])) ?> for a <?= e(Money::format((int) $sample['face_value_kobo'])) ?> recharge</h2>
    <p class="muted" style="margin:0"><?= e($selected['network_name'] ?? '') ?> · Discount <?= e($discountLabel) ?> · Credited instantly to the recipient.</p>
  </div>
  <div style="text-align:right">
    <div class="price"><?= e(Money::format((int) $sample['charge_kobo'])) ?></div>
    <div class="tiny muted">You save <?= e(Money::format((int) $sample['discount_kobo'])) ?></div>
  </div>
</div>
<?php endif; ?>

<nav class="network-tabs" aria-label="Airtime networks">
  <?php foreach ($networks as $nid => $network): ?>
    <a class="network-tab <?= (int) $nid === (int) $selectedNetwork ? 'active' : '' ?>" href="<?= e(url('/buy-airtime?network=' . (int) $nid)) ?>"><?= e(ucfirst(strtolower($network['network_name']))) ?></a>
  <?php endforeach; ?>
</nav>

<div class="grid grid-2 section">
  <div class="card">
    <h2>Airtime recharge</h2>
    <?php if ($loggedIn): ?>
      <p class="muted small">Enter the recharge value and recipient. You'll confirm the exact discounted wallet charge on the next screen before any debit.</p>
      <form method="post" action="<?= e(url('/buy-airtime/confirm')) ?>" data-once data-busy-text="Checking recharge…">
        <?= csrf_field() ?>
        <input type="hidden" name="network_id" value="<?= (int) $selectedNetwork ?>">
        <div class="field">
          <label for="airtime_amount">Recharge amount (₦)</label>
          <input id="airtime_amount" name="amount" type="text" inputmode="decimal" required autocomplete="off" placeholder="e.g. 1000" value="<?= e((string) $defaultAmount) ?>">
          <div class="hint">Minimum <?= e('₦' . $minNaira) ?> · Maximum <?= e('₦' . $maxNaira) ?> · Whole Naira amounts only.</div>
        </div>
        <div class="field">
          <label for="airtime_phone">Recipient phone number</label>
          <input id="airtime_phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required placeholder="08031234567" value="<?= e((string) $phone) ?>">
          <div class="hint">The airtime is delivered to this number. MTN, Glo, Airtel and 9mobile supported.</div>
        </div>
        <button class="btn btn-lime btn-block" type="submit">Continue to confirmation →</button>
        <p class="hint" style="margin-top:.6rem">Discount applied: <strong><?= e($discountLabel) ?></strong>. If the provider confirms failure, the wallet debit is refunded automatically exactly once.</p>
      </form>
    <?php else: ?>
      <p class="muted">Sign in or create a free account to recharge airtime from your wallet.</p>
      <div class="btn-row">
        <a class="btn btn-lime" href="<?= e(url('/login')) ?>">Sign in</a>
        <a class="btn btn-outline" href="<?= e(url('/register')) ?>">Create account</a>
      </div>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>How airtime pricing works</h2>
    <dl class="kv">
      <dt>Recharge value</dt><dd>The amount credited to the recipient's phone (face value).</dd>
      <dt>Discount</dt><dd><strong><?= e($discountLabel) ?></strong> deducted from the face value.</dd>
      <dt>You pay</dt><dd>Face value minus the discount. Example: <strong>pay ₦999 for a ₦1,000 recharge</strong> with the default ₦1 discount.</dd>
      <dt>Wallet debit</dt><dd>Your wallet is debited once, only after you confirm. Failed recharges are refunded exactly once.</dd>
      <dt>Delivery</dt><dd>Confirmed from GladTidings' verified top-up response; uncertain results are requeried automatically.</dd>
    </dl>
    <p class="hint">Offer and limits are configured by the <?= e($settings['site_name'] ?? 'Khaleefah Reload') ?> admin.</p>
  </div>
</div>
