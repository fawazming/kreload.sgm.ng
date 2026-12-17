<?php use App\Core\Money; ?>
<div class="section-head">
  <div><h1>Customers</h1><p class="muted" style="margin:0">Search, review and manage customer accounts.</p></div>
  <div class="btn-row"><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/export/users')) ?>">Export CSV</a></div>
</div>
<form class="filter-bar" method="get" action="<?= e(url('/admin/users')) ?>">
  <div class="field"><label for="q">Search</label><input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Name, email or phone"></div>
  <div class="field"><label for="status">Status</label><select id="status" name="status"><option value="">All</option><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="suspended" <?= $status === 'suspended' ? 'selected' : '' ?>>Suspended</option></select></div>
  <button class="btn btn-sm" type="submit">Filter</button>
</form>
<div class="table-wrap">
  <?php if (!$users): ?><div class="empty">No customers found.</div><?php else: ?>
    <table>
      <thead><tr><th>ID</th><th>Name</th><th>Email</th><th>Phone</th><th>Role</th><th>Status</th><th class="num">Wallet</th><th>Joined</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($users as $u): ?>
        <tr>
          <td><?= (int) $u['id'] ?></td>
          <td><strong><?= e($u['name']) ?></strong></td>
          <td><?= e($u['email']) ?></td>
          <td><?= e($u['phone']) ?></td>
          <td><span class="pill <?= $u['role'] === 'admin' ? 'pill-dark' : '' ?>"><?= e(ucfirst($u['role'])) ?></span></td>
          <td><span class="badge <?= $u['status'] === 'active' ? 'badge-success' : 'badge-danger' ?>"><?= e(ucfirst($u['status'])) ?></span></td>
          <td class="num"><?= e(Money::format((int) ($u['balance_kobo'] ?? 0))) ?></td>
          <td><?= e(format_dt($u['created_at'], 'M j, Y')) ?></td>
          <td><a class="btn btn-sm btn-outline" href="<?= e(url('/admin/users/' . (int) $u['id'])) ?>">Manage</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  <?php endif; ?>
</div>
