<?php
use App\Core\Money;
?>
<section class="balance-hero">
  <div>
    <div class="muted small">Available balance</div>
    <div class="balance"><?= e(Money::format((int) $balanceKobo)) ?></div>
    <div class="muted small" style="margin-top:.35rem">Wallet funding is verified server-side with Rivo before any credit.</div>
  </div>
  <div class="btn-row">
    <a class="btn btn-lime" href="<?= e(url('/buy-data')) ?>">Buy data</a>
    <a class="btn btn-outline" style="color:var(--paper);border-color:#55554d" href="<?= e(url('/transactions')) ?>">All transactions</a>
  </div>
</section>

<section class="section grid grid-2">
  <div class="card">
    <h2>Fund wallet</h2>
    <?php if ($rivoEnabled): ?>
      <p class="muted small">Enter an amount and you'll be taken to Rivo's secure bank-transfer checkout. Your wallet is credited automatically once Rivo confirms the payment to our server.</p>
      <form method="post" action="<?= e(url('/wallet/fund')) ?>" data-once data-busy-text="Starting secure checkout…">
        <?= csrf_field() ?>
        <div class="field">
          <label for="amount">Amount (<?= e($settings['currency'] ?? 'NGN') ?>)</label>
          <input id="amount" name="amount" type="text" inputmode="decimal" required placeholder="e.g. 1000" value="<?= e((string) \App\Core\Request::input('amount', '')) ?>">
          <div class="hint">Minimum <?= e(Money::format((int) $minFunding)) ?> · Maximum <?= e(Money::format((int) $maxFunding)) ?></div>
        </div>
        <div class="quick-amounts" aria-label="Quick amounts">
          <?php foreach ([500, 1000, 2000, 5000, 10000] as $amt): ?>
            <button type="button" data-amount="<?= $amt ?>">₦<?= number_format($amt) ?></button>
          <?php endforeach; ?>
        </div>
        <button class="btn btn-lime btn-block" type="submit">Continue to secure payment</button>
      </form>
      <p class="tiny muted" style="margin:.7rem 0 0">You'll be redirected to Rivo to complete a bank transfer. No card details are collected by <?= e($settings['site_name'] ?? 'Khaleefah Reload') ?>.</p>
    <?php else: ?>
      <div class="flash flash-info" style="margin-top:0">Online wallet funding is not configured yet. Please contact support to fund your wallet manually.</div>
      <?php if (!empty($settings['support_email'])): ?><p class="small">Email <a href="mailto:<?= e($settings['support_email']) ?>"><?= e($settings['support_email']) ?></a></p><?php endif; ?>
      <p class="tiny muted">Admins can enable Rivo under Admin → Settings → Rivo.</p>
    <?php endif; ?>
  </div>
  <div class="card">
    <h2>Payment sessions</h2>
    <div class="table-wrap">
      <?php if (!$payments): ?>
        <div class="empty">No funding payments yet.</div>
      <?php else: ?>
        <table>
          <thead><tr><th>Reference</th><th class="num">Amount</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($payments as $p): ?>
            <tr>
              <td><strong><?= e($p['reference']) ?></strong><div class="tiny muted"><?= e(format_dt($p['created_at'], 'M j, g:i A')) ?></div></td>
              <td class="num"><?= e(Money::format((int) $p['amount_kobo'])) ?></td>
              <td><span class="badge <?= e(status_class($p['status'])) ?>"><?= e(status_label($p['status'])) ?></span></td>
              <td><?php if (in_array($p['status'], ['pending', 'processing'], true)): ?><a class="btn btn-sm btn-outline" href="<?= e(url('/wallet/checkout/' . rawurlencode($p['reference']))) ?>">Continue</a><?php endif; ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</section>

<section class="section">
  <div class="section-head"><h2>Recent wallet ledger</h2><a class="small" href="<?= e(url('/transactions')) ?>">View all</a></div>
  <div class="table-wrap">
    <?php if (!$ledger): ?>
      <div class="empty">No wallet entries yet.</div>
    <?php else: ?>
      <table>
        <thead><tr><th>Date</th><th>Description</th><th>Reference</th><th class="num">Amount</th><th class="num">Balance after</th></tr></thead>
        <tbody>
        <?php foreach ($ledger as $l): ?>
          <tr>
            <td><?= e(format_dt($l['created_at'], 'M j, g:i A')) ?></td>
            <td><?= e($l['description']) ?><div class="tiny muted"><?= e(ucfirst(str_replace('_', ' ', $l['category']))) ?></div></td>
            <td class="tiny"><?= e($l['reference']) ?></td>
            <td class="num" style="color:<?= $l['entry_type'] === 'credit' ? 'var(--success)' : 'var(--ink)' ?>"><?= $l['entry_type'] === 'credit' ? '+' : '−' ?><?= e(Money::format((int) $l['amount_kobo'])) ?></td>
            <td class="num"><?= e(Money::format((int) $l['balance_after_kobo'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</section>
