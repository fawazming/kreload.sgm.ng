<?php use App\Core\Money; ?>
<div class="section-head">
  <div><h1>Transactions</h1><p class="muted" style="margin:0">Immutable wallet ledger entries. Current balance: <strong><?= e(Money::format((int) $balanceKobo)) ?></strong></p></div>
  <a class="btn btn-outline btn-sm" href="<?= e(url('/wallet')) ?>">Fund wallet</a>
</div>
<div class="tabs">
  <a class="tab <?= $type === '' ? 'active' : '' ?>" href="<?= e(url('/transactions')) ?>">All</a>
  <a class="tab <?= $type === 'credit' ? 'active' : '' ?>" href="<?= e(url('/transactions?type=credit')) ?>">Credits</a>
  <a class="tab <?= $type === 'debit' ? 'active' : '' ?>" href="<?= e(url('/transactions?type=debit')) ?>">Debits</a>
</div>
<div class="table-wrap">
  <?php if (!$entries): ?>
    <div class="empty">No transactions found.</div>
  <?php else: ?>
    <table>
      <thead><tr><th>Date</th><th>Description</th><th>Category</th><th>Reference</th><th class="num">Amount</th><th class="num">Balance after</th></tr></thead>
      <tbody>
      <?php foreach ($entries as $l): ?>
        <tr>
          <td><?= e(format_dt($l['created_at'], 'M j, g:i A')) ?></td>
          <td><?= e($l['description']) ?></td>
          <td><span class="pill"><?= e(ucfirst(str_replace('_', ' ', $l['category']))) ?></span></td>
          <td class="tiny"><?= e($l['reference']) ?></td>
          <td class="num" style="color:<?= $l['entry_type'] === 'credit' ? 'var(--success)' : 'var(--ink)' ?>"><?= $l['entry_type'] === 'credit' ? '+' : '−' ?><?= e(Money::format((int) $l['amount_kobo'])) ?></td>
          <td class="num"><?= e(Money::format((int) $l['balance_after_kobo'])) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
