<div class="section-head"><div><h1>Profile &amp; security</h1><p class="muted" style="margin:0">Keep your contact details up to date and protect your account.</p></div></div>
<div class="grid grid-2">
  <div class="card">
    <h2>Your details</h2>
    <form method="post" action="<?= e(url('/profile')) ?>" data-once data-busy-text="Saving…">
      <?= csrf_field() ?>
      <div class="field">
        <label for="name">Full name</label>
        <input id="name" name="name" type="text" required maxlength="100" value="<?= e($user['name']) ?>">
      </div>
      <div class="field">
        <label for="email">Email address</label>
        <input id="email" type="email" value="<?= e($user['email']) ?>" disabled>
        <div class="hint">Email is used for sign-in and cannot be changed here. Contact support if you need to update it.</div>
      </div>
      <div class="field">
        <label for="phone">Phone number</label>
        <input id="phone" name="phone" type="tel" required value="<?= e($user['phone']) ?>">
      </div>
      <button class="btn btn-lime" type="submit">Save profile</button>
    </form>
    <hr class="divider">
    <dl class="kv">
      <dt>Account role</dt><dd><?= e(ucfirst($user['role'])) ?></dd>
      <dt>Member since</dt><dd><?= e(format_dt($user['created_at'], 'M j, Y')) ?></dd>
    </dl>
  </div>
  <div class="card">
    <h2>Change password</h2>
    <p class="small muted">After changing your password you'll be signed out and asked to sign in again.</p>
    <form method="post" action="<?= e(url('/profile/password')) ?>" data-once data-busy-text="Updating…">
      <?= csrf_field() ?>
      <div class="field">
        <label for="current_password">Current password</label>
        <input id="current_password" name="current_password" type="password" autocomplete="current-password" required>
      </div>
      <div class="field">
        <label for="new_password">New password</label>
        <input id="new_password" name="password" type="password" autocomplete="new-password" minlength="8" required>
      </div>
      <div class="field">
        <label for="password_confirmation">Confirm new password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
      </div>
      <button class="btn" type="submit">Update password</button>
    </form>
  </div>
</div>
