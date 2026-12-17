<?php $statuses = ['open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed']; ?>
<div class="section-head"><div><h1>Support tickets</h1><p class="muted" style="margin:0">Reply to customer requests and update ticket status.</p></div></div>
<div class="tabs">
  <a class="tab <?= $status === '' ? 'active' : '' ?>" href="<?= e(url('/admin/support')) ?>">All</a>
  <?php foreach ($statuses as $k => $v): ?><a class="tab <?= $status === $k ? 'active' : '' ?>" href="<?= e(url('/admin/support?status=' . $k)) ?>"><?= e($v) ?></a><?php endforeach; ?>
</div>
<?php if (!$tickets): ?>
  <div class="card empty">No support tickets found.</div>
<?php else: ?>
  <?php foreach ($tickets as $t): ?>
    <div class="card section">
      <div class="section-head" style="margin-bottom:.35rem">
        <div><h2 style="margin-bottom:.15rem">#<?= (int) $t['id'] ?> · <?= e($t['subject']) ?></h2><div class="small muted"><?= e($t['user_name']) ?> (<?= e($t['user_email']) ?>) · <?= e(format_dt($t['created_at'])) ?></div></div>
        <span class="badge <?= $t['status'] === 'closed' ? 'badge-muted' : ($t['status'] === 'answered' ? 'badge-success' : 'badge-warning') ?>"><?= e($statuses[$t['status']] ?? $t['status']) ?></span>
      </div>
      <p style="white-space:pre-wrap;margin:.4rem 0 .8rem"><?= e($t['message']) ?></p>
      <form method="post" action="<?= e(url('/admin/support/' . (int) $t['id'])) ?>" data-once data-busy-text="Saving…">
        <?= csrf_field() ?>
        <div class="field"><label for="reply-<?= (int) $t['id'] ?>">Reply (shown to the customer)</label><textarea id="reply-<?= (int) $t['id'] ?>" name="admin_reply" maxlength="3000" placeholder="Write a helpful reply…"><?= e((string) ($t['admin_reply'] ?? '')) ?></textarea></div>
        <div class="field-row">
          <div class="field"><label for="status-<?= (int) $t['id'] ?>">Status</label><select id="status-<?= (int) $t['id'] ?>" name="status"><?php foreach ($statuses as $k => $v): ?><option value="<?= e($k) ?>" <?= $t['status'] === $k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?></select></div>
          <div class="field" style="display:flex;align-items:flex-end"><button class="btn btn-lime" type="submit">Save reply &amp; status</button></div>
        </div>
      </form>
    </div>
  <?php endforeach; ?>
<?php endif; ?>
