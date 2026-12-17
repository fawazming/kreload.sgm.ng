<?php
$statusLabels = ['open' => 'Open', 'answered' => 'Answered', 'closed' => 'Closed'];
?>
<div class="section-head">
  <div><h1>Support</h1><p class="muted" style="margin:0">We're here to help with orders, wallet funding or anything else.</p></div>
  <div class="btn-row">
    <?php if (!empty($settings['support_email'])): ?><a class="btn btn-sm btn-outline" href="mailto:<?= e($settings['support_email']) ?>">Email us</a><?php endif; ?>
    <?php if (!empty($settings['support_whatsapp'])): ?><a class="btn btn-sm btn-lime" target="_blank" rel="noopener" href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', (string) $settings['support_whatsapp'])) ?>">WhatsApp</a><?php endif; ?>
  </div>
</div>

<?php if ($single): ?>
  <div class="card" style="margin-bottom:1rem">
    <div class="section-head" style="margin-bottom:.4rem">
      <div><h2 style="margin-bottom:.2rem">Ticket #<?= (int) $single['id'] ?>: <?= e($single['subject']) ?></h2><div class="tiny muted">Opened <?= e(format_dt($single['created_at'])) ?></div></div>
      <span class="badge <?= $single['status'] === 'closed' ? 'badge-muted' : ($single['status'] === 'answered' ? 'badge-success' : 'badge-warning') ?>"><?= e($statusLabels[$single['status']] ?? ucfirst($single['status'])) ?></span>
    </div>
    <p style="white-space:pre-wrap"><?= e($single['message']) ?></p>
    <?php if (!empty($single['admin_reply'])): ?>
      <div class="card card-cream" style="margin-top:.75rem">
        <div class="tiny muted"><strong>Support reply</strong> · <?= e(format_dt($single['updated_at'])) ?></div>
        <p style="white-space:pre-wrap;margin:.35rem 0 0"><?= e($single['admin_reply']) ?></p>
      </div>
    <?php else: ?>
      <p class="small muted" style="margin:.5rem 0 0">No reply yet — our team has been notified and will respond here.</p>
    <?php endif; ?>
  </div>
  <p class="small"><a href="<?= e(url('/support')) ?>">← Back to all tickets</a></p>
<?php endif; ?>

<div class="grid grid-2 section">
  <div class="card">
    <h2>Open a support ticket</h2>
    <form method="post" action="<?= e(url('/support')) ?>" data-once data-busy-text="Submitting…">
      <?= csrf_field() ?>
      <div class="field">
        <label for="subject">Subject</label>
        <input id="subject" name="subject" type="text" required maxlength="150" placeholder="e.g. My data order is still pending">
      </div>
      <div class="field">
        <label for="message">How can we help?</label>
        <textarea id="message" name="message" required maxlength="3000" placeholder="Include your order reference or payment reference if relevant."></textarea>
      </div>
      <button class="btn btn-lime" type="submit">Submit ticket</button>
    </form>
  </div>
  <div class="card">
    <h2>Contact details</h2>
    <dl class="kv">
      <dt>Email</dt><dd><?= !empty($settings['support_email']) ? '<a href="mailto:' . e($settings['support_email']) . '">' . e($settings['support_email']) . '</a>' : 'Not set' ?></dd>
      <dt>Phone</dt><dd><?= !empty($settings['support_phone']) ? '<a href="tel:' . e($settings['support_phone']) . '">' . e($settings['support_phone']) . '</a>' : 'Not set' ?></dd>
      <dt>WhatsApp</dt><dd><?= !empty($settings['support_whatsapp']) ? e($settings['support_whatsapp']) : 'Not set' ?></dd>
    </dl>
    <p class="hint">Never share your password with anyone, including support. We will never ask for it.</p>
  </div>
</div>

<div class="section">
  <h2>Your tickets</h2>
  <div class="table-wrap">
    <?php if (!$tickets): ?>
      <div class="empty">You haven't submitted any support tickets yet.</div>
    <?php else: ?>
      <table>
        <thead><tr><th>#</th><th>Subject</th><th>Status</th><th>Opened</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $t): ?>
          <tr>
            <td><?= (int) $t['id'] ?></td>
            <td><strong><?= e($t['subject']) ?></strong></td>
            <td><span class="badge <?= $t['status'] === 'closed' ? 'badge-muted' : ($t['status'] === 'answered' ? 'badge-success' : 'badge-warning') ?>"><?= e($statusLabels[$t['status']] ?? ucfirst($t['status'])) ?></span></td>
            <td><?= e(format_dt($t['created_at'], 'M j, g:i A')) ?></td>
            <td><a class="btn btn-sm btn-outline" href="<?= e(url('/support/' . (int) $t['id'])) ?>">View</a></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </div>
</div>
