<?php
use App\Core\Money;
$balance = (int) $wallet['balance_kobo'];
?>
<div class="section-head">
  <div><h1><?= e($customer['name']) ?></h1><p class="muted" style="margin:0">Customer #<?= (int) $customer['id'] ?> · joined <?= e(format_dt($customer['created_at'])) ?> · <span class="badge <?= $customer['status'] === 'active' ? 'badge-success' : 'badge-danger' ?>"><?= e(ucfirst($customer['status'])) ?></span></p></div>
  <a class="btn btn-sm btn-outline" href="<?= e(url('/admin/users')) ?>">← All customers</a>
</div>

<?php if (!empty($resetLink)): ?>
  <div class="card card-cream">
    <h3>One-time password reset link (shown once)</h3>
    <p class="small">Share this link securely with <strong><?= e($resetLink['user']) ?></strong>. It expires <?= e(format_dt($resetLink['expires_at'])) ?> and can be used only once. Never post it publicly.</p>
    <div class="btn-row">
      <input type="text" readonly value="<?= e($resetLink['link']) ?>" style="flex:1;min-width:220px" aria-label="Reset link">
      <button class="btn btn-sm btn-lime" type="button" data-copy="<?= e($resetLink['link']) ?>">Copy link</button>
    </div>
  </div>
<?php endif; ?>

<div class="grid grid-2 section">
  <div class="card">
    <h2>Account</h2>
    <dl class="kv">
      <dt>Email</dt><dd><?= e($customer['email']) ?></dd>
      <dt>Phone</dt><dd><?= e($customer['phone']) ?></dd>
      <dt>Role</dt><dd><?= e(ucfirst($customer['role'])) ?></dd>
      <dt>Wallet balance</dt><dd style="font-size:1.2rem"><?= e(Money::format($balance)) ?></dd>
      <dt>Status</dt><dd><?= e(ucfirst($customer['status'])) ?></dd>
    </dl>
    <?php if ((int) $customer['id'] !== (int) $user['id']): ?>
      <hr class="divider">
      <form method="post" action="<?= e(url('/admin/users/' . (int) $customer['id'] . '/status')) ?>" data-confirm="Are you sure you want to <?= $customer['status'] === 'active' ? 'suspend' : 'reactivate' ?> this account?">
        <?= csrf_field() ?>
        <button class="btn btn-sm <?= $customer['status'] === 'active' ? 'btn-danger' : 'btn-lime' ?>" type="submit"><?= $customer['status'] === 'active' ? 'Suspend account' : 'Reactivate account' ?></button>
      </form>
    <?php endif; ?>
    <form method="post" action="<?= e(url('/admin/users/' . (int) $customer['id'] . '/reset-link')) ?>" style="margin-top:.6rem" data-confirm="Generate a one-time reset link for this customer?">
      <?= csrf_field() ?>
      <button class="btn btn-sm btn-outline" type="submit">Generate password reset link</button>
    </form>
  </div>
  <div class="card">
    <h2>Manual wallet adjustment</h2>
    <p class="small muted">All adjustments create an immutable ledger entry and audit log. Corrections cannot be deleted — use a compensating adjustment instead.</p>
    <form method="post" action="<?= e(url('/admin/users/' . (int) $customer['id'] . '/wallet')) ?>" data-confirm="Apply this wallet adjustment?" data-once data-busy-text="Applying…">
      <?= csrf_field() ?>
      <div class="field-row">
        <div class="field">
          <label for="type">Type</label>
          <select id="type" name="type"><option value="credit">Credit (add funds)</option><option value="debit">Debit (deduct funds)</option></select>
        </div>
        <div class="field">
          <label for="amount">Amount (₦)</label>
          <input id="amount" name="amount" type="text" inputmode="decimal" required placeholder="e.g. 1500">
        </div>
      </div>
      <div class="field">
        <label for="reason">Reason (mandatory)</label>
        <input id="reason" name="reason" type="text" required minlength="4" maxlength="300" placeholder="e.g. Bank transfer confirmed offline — ticket #12">
      </div>
      <button class="btn btn-lime" type="submit">Apply adjustment</button>
    </form>
  </div>
</div>

<section class="section">
  <div class="section-head"><h2>Wallet ledger</h2><span class="small muted">Latest 30 entries</span></div>
  <div class="table-wrap">
    <?php if (!$ledger): ?><div class="empty">No ledger entries.</div><?php else: ?>
      <table>
        <thead><tr><th>Date</th><th>Type</th><th>Category</th><th>Description</th><th>Reference</th><th class="num">Amount</th><th class="num">Balance after</th></tr></thead>
        <tbody>
        <?php foreach ($ledger as $l): ?>
          <tr>
            <td><?= e(format_dt($l['created_at'], 'M j, g:i A')) ?></td>
            <td><span class="badge <?= $l['entry_type'] === 'credit' ? 'badge-success' : 'badge-muted' ?>"><?= e(ucfirst($l['entry_type'])) ?></span></td>
            <td><?= e(ucfirst(str_replace('_', ' ', $l['category']))) ?></td>
            <td><?= e($l['description']) ?></td>
            <td class="tiny"><?= e($l['reference']) ?></td>
            <td class="num"><?= e(Money::format((int) $l['amount_kobo'])) ?></td>
            <td class="num"><?= e(Money::format((int) $l['balance_after_kobo'])) ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</section>

<section class="section grid grid-2">
  <div>
    <div class="section-head"><h2>Orders</h2></div>
    <div class="table-wrap">
      <?php if (!$orders): ?><div class="empty">No orders yet.</div><?php else: ?>
        <table>
          <thead><tr><th>Ref</th><th>Plan</th><th class="num">Amount</th><th>Status</th></tr></thead>
          <tbody>
          <?php foreach ($orders as $o): ?>
            <tr><td><a href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>"><strong><?= e($o['merchant_ref']) ?></strong></a><div class="tiny muted"><?= e(format_dt($o['created_at'], 'M j, g:i A')) ?></div></td><td><?= e($o['plan_name']) ?></td><td class="num"><?= e(Money::format((int) $o['amount_kobo'])) ?></td><td><span class="badge <?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <div class="section-head"><h2>Rivo funding payments</h2></div>
    <div class="table-wrap">
      <?php if (!$payments): ?><div class="empty">No payment sessions yet.</div><?php else: ?>
        <table>
          <thead><tr><th>Reference</th><th class="num">Amount</th><th>Status</th><th>Created</th></tr></thead>
          <tbody>
          <?php foreach ($payments as $p): ?>
            <tr><td><?= e($p['reference']) ?></td><td class="num"><?= e(Money::format((int) $p['amount_kobo'])) ?></td><td><span class="badge <?= e(status_class($p['status'])) ?>"><?= e(status_label($p['status'])) ?></span></td><td><?= e(format_dt($p['created_at'], 'M j, g:i A')) ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
  </div>
</section>
