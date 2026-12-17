<?php use App\Core\Money; ?>
<div class="section-head">
  <div><h1>System health</h1><p class="muted" style="margin:0">Operational status, reconciliation and support diagnostics.</p></div>
  <form method="post" action="<?= e(url('/admin/health/reconcile')) ?>" data-once data-busy-text="Reconciling pending orders…"><?= csrf_field() ?><button class="btn btn-lime" type="submit">↻ Reconcile pending orders now</button></form>
</div>

<div class="grid grid-4 section">
  <div class="stat"><div class="label">Database</div><div class="value" style="font-size:1.05rem;color:<?= $dbWritable ? 'var(--success)' : 'var(--danger)' ?>"><?= $dbWritable ? 'Writable ✓' : 'Not writable ✗' ?></div><div class="tiny muted" style="word-break:break-all"><?= e($dbPath) ?></div></div>
  <div class="stat"><div class="label">GladTidings provider</div><div class="value" style="font-size:1.05rem"><?= e($providerMode === 'mock' ? 'Mock mode' : 'Live') ?></div><div class="tiny muted"><?= e($providerConfigured) ?></div></div>
  <div class="stat"><div class="label">Rivo payments</div><div class="value" style="font-size:1.05rem"><?= e($rivoStatus) ?></div><div class="tiny muted">Telegram: <?= e($telegramStatus) ?></div></div>
  <div class="stat"><div class="label">Pending / review orders</div><div class="value"><?= (int) $pendingCount ?></div><div class="tiny muted">Stale (&gt; <?= (int) $stale['threshold_minutes'] ?>m): <?= (int) $stale['count'] ?> · oldest pending: <?= $oldestPending ? e(format_dt($oldestPending, 'M j, g:i A')) : '—' ?></div></div>
</div>
<div class="grid grid-2 section">
  <div class="card"><h3>Last reconciliation run</h3><p style="margin:0"><?= $lastReconcile ? e(format_dt((string) $lastReconcile)) : 'Never run — run from CLI cron or click Reconcile above.' ?></p><p class="hint">Reconciliation only requeries pending/unknown orders at the configured interval, never re-debits, and refunds a confirmed failure at most once.</p></div>
  <div class="card"><h3>Last catalogue sync</h3><p style="margin:0"><?= $lastSync ? e(format_dt($lastSync['created_at'])) . ' — ' . e($lastSync['message']) : 'Never synced.' ?></p><p class="hint">Failed syncs keep the last known good catalogue and record a warning.</p></div>
</div>

<div class="section grid grid-2">
  <div class="card">
    <h2>Recent provider errors</h2>
    <?php if (!$recentErrors): ?><div class="empty">No errors logged. 🎉</div><?php else: ?>
      <pre class="code"><?= e(implode("\n", $recentErrors)) ?></pre>
    <?php endif; ?>
    <p class="hint">Logs are sanitized: tokens, auth headers, passwords and session IDs are never written.</p>
  </div>
  <div class="card">
    <h2>Orders with non-success provider status</h2>
    <div class="table-wrap">
      <?php if (!$recentProviderOrders): ?><div class="empty">None.</div><?php else: ?>
        <table>
          <thead><tr><th>Order</th><th>Status</th><th>Provider status / message</th></tr></thead>
          <tbody>
          <?php foreach ($recentProviderOrders as $o): ?>
            <tr><td><a href="<?= e(url('/admin/orders/' . (int) $o['id'])) ?>"><?= e($o['merchant_ref']) ?></a></td><td><span class="badge <?= e(status_class($o['status'])) ?>"><?= e(status_label($o['status'])) ?></span></td><td class="tiny"><?= e($o['provider_status'] ?: '—') ?><br><?= e($o['provider_message'] ?: '') ?></td></tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      <?php endif; ?>
    </div>
    <hr class="divider">
    <h3>Recent sync attempts</h3>
    <?php if (!$syncLogs): ?><p class="small muted">No syncs yet.</p><?php else: ?>
      <div class="table-wrap"><table><thead><tr><th>When</th><th>Status</th><th>Message</th></tr></thead><tbody>
      <?php foreach ($syncLogs as $sl): ?><tr><td><?= e(format_dt($sl['created_at'], 'M j, g:i A')) ?></td><td><span class="badge <?= $sl['status'] === 'success' ? 'badge-success' : 'badge-danger' ?>"><?= e($sl['status']) ?></span></td><td class="tiny"><?= e($sl['message']) ?></td></tr><?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  </div>
</div>
<?php if ($notificationLogs): ?>
<section class="section card">
  <h2>Telegram notification log</h2>
  <div class="table-wrap"><table><thead><tr><th>When</th><th>Event</th><th>Status</th><th>Detail</th></tr></thead><tbody>
  <?php foreach ($notificationLogs as $nl): ?><tr><td><?= e(format_dt($nl['created_at'], 'M j, g:i A')) ?></td><td><?= e($nl['event']) ?></td><td><span class="badge <?= $nl['status'] === 'sent' ? 'badge-success' : 'badge-danger' ?>"><?= e($nl['status']) ?></span></td><td class="tiny"><?= e($nl['detail']) ?></td></tr><?php endforeach; ?>
  </tbody></table></div>
</section>
<?php endif; ?>
