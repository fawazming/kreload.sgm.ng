<div class="auth-card card">
  <span class="eyebrow">Account recovery</span>
  <h1 style="font-size:1.65rem">Forgot your password?</h1>
  <p class="muted small">Enter your account email below. To keep your account secure, a support administrator verifies requests and issues a one-time reset link valid for 1 hour.</p>
  <form method="post" action="<?= e(url('/forgot-password')) ?>" data-once data-busy-text="Sending request…">
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">Email address</label>
      <input id="email" name="email" type="email" autocomplete="email" required>
    </div>
    <button class="btn btn-block" type="submit">Request password reset</button>
  </form>
  <p class="small muted" style="margin:1rem 0 0">If you need urgent help, contact support directly<?php if (!empty($settings['support_email'])): ?> at <a href="mailto:<?= e($settings['support_email']) ?>"><?= e($settings['support_email']) ?></a><?php endif; ?>.</p>
  <p class="small" style="margin:.4rem 0 0"><a href="<?= e(url('/login')) ?>">← Back to sign in</a></p>
</div>
