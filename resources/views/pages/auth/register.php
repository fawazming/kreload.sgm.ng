<?php $old = \App\Core\Session::pull('old', []); ?>
<div class="auth-card card">
  <span class="eyebrow">Get started</span>
  <h1 style="font-size:1.65rem">Create your account</h1>
  <p class="muted small">It takes less than a minute. Your wallet starts at ₦0.00.</p>
  <form method="post" action="<?= e(url('/register')) ?>" data-once data-busy-text="Creating account…">
    <?= csrf_field() ?>
    <div class="field">
      <label for="name">Full name</label>
      <input id="name" name="name" type="text" autocomplete="name" required maxlength="100" value="<?= e($old['name'] ?? '') ?>">
    </div>
    <div class="field-row">
      <div class="field">
        <label for="email">Email address</label>
        <input id="email" name="email" type="email" autocomplete="email" required value="<?= e($old['email'] ?? '') ?>">
      </div>
      <div class="field">
        <label for="phone">Phone number</label>
        <input id="phone" name="phone" type="tel" autocomplete="tel" required placeholder="08031234567" value="<?= e($old['phone'] ?? '') ?>">
      </div>
    </div>
    <div class="field-row">
      <div class="field">
        <label for="password">Password</label>
        <input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required>
      </div>
      <div class="field">
        <label for="password_confirmation">Confirm password</label>
        <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" minlength="8" required>
      </div>
    </div>
    <p class="hint" style="margin-top:-.2rem;margin-bottom:.8rem">Use at least 8 characters. You are responsible for keeping your password safe.</p>
    <button class="btn btn-block btn-lime" type="submit">Create account</button>
  </form>
  <p class="small" style="margin:1rem 0 0;text-align:center">Already have an account? <a href="<?= e(url('/login')) ?>">Sign in</a></p>
</div>
