<div class="auth-card card">
  <span class="eyebrow">Secure reset</span>
  <h1 style="font-size:1.65rem">Choose a new password</h1>
  <p class="muted small">Your one-time reset link expires after 1 hour and can only be used once.</p>
  <form method="post" action="<?= e(url('/reset-password')) ?>" data-once data-busy-text="Updating password…">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <div class="field">
      <label for="password">New password</label>
      <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
    </div>
    <div class="field">
      <label for="password_confirmation">Confirm new password</label>
      <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
    </div>
    <button class="btn btn-block btn-lime" type="submit">Update password</button>
  </form>
</div>
