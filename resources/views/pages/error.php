<div class="auth-card card" style="text-align:center">
  <div style="font-size:3rem;font-weight:800;letter-spacing:-.05em"><?= e((string) ($code ?? 404)) ?></div>
  <h1 style="font-size:1.5rem"><?= e($title ?? 'Not found') ?></h1>
  <p class="muted"><?= e($message ?? 'The page you requested could not be found.') ?></p>
  <div class="btn-row" style="justify-content:center">
    <a class="btn" href="<?= e(url('/')) ?>">Back to home</a>
    <a class="btn btn-outline" href="<?= e(url('/buy-data')) ?>">Buy data</a>
  </div>
</div>
