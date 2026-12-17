<?php
$siteName = $settings['site_name'] ?? 'Khaleefah Reload';
$logo = $settings['logo'] ?? '/assets/img/logo.png';
$favicon = $settings['favicon'] ?? '/assets/img/favicon.png';
$flash = flash_messages();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
  <title><?= e($title ?? $siteName) ?> · <?= e($siteName) ?></title>
  <link rel="icon" type="image/png" href="<?= e(url($favicon)) ?>">
  <link rel="stylesheet" href="<?= e(asset('css/app.css')) ?>">
  <style>
    :root {
      --font: 'Plus Jakarta Sans', 'Segoe UI', system-ui, -apple-system, sans-serif;
      --ink: <?= e($settings['brand_ink'] ?? '#191917') ?>;
      --lime: <?= e($settings['brand_lime'] ?? '#C4F241') ?>;
      --paper: <?= e($settings['brand_paper'] ?? '#FBFAF6') ?>;
      --cream: <?= e($settings['brand_cream'] ?? '#F3FDD9') ?>;
      --muted: <?= e($settings['brand_muted'] ?? '#77786F') ?>;
      --border: <?= e($settings['brand_border'] ?? '#E7E8DF') ?>;
      --radius-card: 16px;
      --danger: #B42318; --success: #176B3A; --warning: #8A5A00; --info: #175CD3;
    }
  </style>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= e(url('/')) ?>">
      <picture><source srcset="<?= e(url('/assets/img/logo.webp')) ?>" type="image/webp"><img src="<?= e(url($logo)) ?>" alt="<?= e($siteName) ?> logo" width="44" height="44"></picture>
      <span><?= e($siteName) ?></span>
    </a>
    <nav class="site-nav" aria-label="Account">
      <a href="<?= e(url('/')) ?>">Home</a>
      <a href="<?= e(url('/buy-data')) ?>">Buy data</a>
      <a href="<?= e(url('/login')) ?>">Sign in</a>
    </nav>
  </div>
</header>
<main id="main" class="container">
  <?php foreach ($flash as $f): ?>
    <div class="flash flash-<?= e($f['type'] ?? 'info') ?>" style="max-width:520px;margin:1rem auto 0"><?= e($f['message'] ?? '') ?></div>
  <?php endforeach; ?>
  <div class="auth-wrap"><?= $content ?? '' ?></div>
</main>
<footer class="site-footer">
  <div class="container tiny">© <?= date('Y') ?> <?= e($siteName) ?> · <?= e($settings['tagline'] ?? 'Stay Connected. Stay Reloaded.') ?></div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
