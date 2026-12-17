<div class="auth-card card">
  <span class="eyebrow">Welcome back</span>
  <h1 style="font-size:1.65rem">Sign in to your account</h1>
  <p class="muted small">Buy data, fund your wallet and track orders.</p>
  <form method="post" action="<?= e(url('/login')) ?>" data-once data-busy-text="Signing in…">
    <?= csrf_field() ?>
    <div class="field">
      <label for="email">Email address</label>
      <input id="email" name="email" type="email" autocomplete="email" required value="<?= e((string) \App\Core\Request::input('email', '')) ?>">
    </div>
    <div class="field">
      <label for="password">Password</label>
      <input id="password" name="password" type="password" autocomplete="current-password" required>
    </div>
    <button class="btn btn-block btn-lime" type="submit">Sign in</button>
  </form>
  <div class="btn-row" style="justify-content:space-between;margin-top:1rem">
    <a class="small" href="<?= e(url('/forgot-password')) ?>">Forgot password?</a>
    <a class="small" href="<?= e(url('/register')) ?>">Create an account</a>
  </div>
</div>
