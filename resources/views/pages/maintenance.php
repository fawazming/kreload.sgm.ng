<div class="auth-card card">
  <span class="eyebrow">🛠 Maintenance</span>
  <h1 style="font-size:1.6rem">We'll be right back</h1>
  <p class="muted"><?= e($settings['site_name'] ?? 'Khaleefah Reload') ?> is undergoing scheduled maintenance. Please check back shortly — your wallet balance and orders are safe.</p>
  <?php if (!empty($settings['support_email'])): ?>
    <p class="small">Need urgent help? Email <a href="mailto:<?= e($settings['support_email']) ?>"><?= e($settings['support_email']) ?></a>.</p>
  <?php endif; ?>
  <a class="btn btn-outline btn-sm" href="<?= e(url('/login')) ?>">Admin sign in</a>
</div>
