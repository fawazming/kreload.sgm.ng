<div class="section-head"><div><h1>Audit log</h1><p class="muted" style="margin:0">Immutable record of privileged actions. Updates and deletes are blocked by database triggers.</p></div></div>
<form class="filter-bar" method="get" action="<?= e(url('/admin/audit')) ?>">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Action, target, admin email"></div>
  <button class="btn btn-sm" type="submit">Filter</button>
</form>
<div class="table-wrap">
  <?php if (!$logs): ?><div class="empty">No audit entries yet.</div><?php else: ?>
    <table>
      <thead><tr><th>When</th><th>Actor</th><th>Action</th><th>Target</th><th>Before</th><th>After</th></tr></thead>
      <tbody>
      <?php foreach ($logs as $a): ?>
        <tr>
          <td><?= e(format_dt($a['created_at'], 'M j, g:i A')) ?></td>
          <td><?= e($a['actor_name'] ?: ($a['actor_id'] ? 'User #' . $a['actor_id'] : 'System')) ?><div class="tiny muted"><?= e($a['actor_email'] ?: '') ?></div></td>
          <td><strong><?= e($a['action']) ?></strong></td>
          <td><?= e($a['target_type']) ?> <?= e($a['target_id']) ?></td>
          <td class="tiny" style="max-width:220px;word-break:break-word"><?= e((string) ($a['before_json'] ?? '—')) ?></td>
          <td class="tiny" style="max-width:260px;word-break:break-word"><?= e((string) ($a['after_json'] ?? '—')) ?></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
