<?php
$siteName = $settings['site_name'] ?? 'Khaleefah Reload';
$logo = $settings['logo'] ?? '/assets/img/logo.png';
$favicon = $settings['favicon'] ?? '/assets/img/favicon.png';
$flash = flash_messages();
$path = \App\Core\Request::path();
$nav = [
    ['/admin', 'Dashboard', 'Overview'],
    ['/admin/users', 'Customers', 'Customers'],
    ['/admin/orders', 'Orders', 'Operations'],
    ['/admin/catalogue', 'Data catalogue', 'Catalogue & pricing'],
    ['/admin/pricing', 'Pricing & markup', null],
    ['/admin/airtime', 'Airtime recharge', null],
    ['/admin/services', 'Services & policies', null],
    ['/admin/settings', 'Settings', 'Configuration'],
    ['/admin/support', 'Support', 'Support & safety'],
    ['/admin/audit', 'Audit log', null],
    ['/admin/health', 'System health', null],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
  <title><?= e($title ?? 'Admin') ?> · <?= e($siteName) ?> Admin</title>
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
    <a class="brand" href="<?= e(url('/admin')) ?>">
      <picture><source srcset="<?= e(url('/assets/img/logo.webp')) ?>" type="image/webp"><img src="<?= e(url($logo)) ?>" alt="<?= e($siteName) ?> logo" width="44" height="44"></picture>
      <span><?= e($siteName) ?> <span class="pill pill-dark">Admin</span></span>
    </a>
    <nav class="site-nav" aria-label="Admin utilities">
      <a href="<?= e(url('/')) ?>" target="_blank" rel="noopener">View store</a>
      <a href="<?= e(url('/buy-data')) ?>">Buy data page</a>
      <form method="post" action="<?= e(url('/logout')) ?>" style="display:inline"><?= csrf_field() ?><button type="submit" class="linklike">Sign out</button></form>
    </nav>
  </div>
</header>
<main id="main" class="container">
  <?php if ($flash): ?>
    <div aria-live="polite">
      <?php foreach ($flash as $f): ?><div class="flash flash-<?= e($f['type'] ?? 'info') ?>"><?= e($f['message'] ?? '') ?></div><?php endforeach; ?>
    </div>
  <?php endif; ?>
  <div class="admin-shell">
    <nav class="admin-nav" aria-label="Admin sections">
      <?php foreach ($nav as [$href, $label, $group]): ?>
        <?php if ($group !== null): ?><div class="admin-label"><?= e($group) ?></div><?php endif; ?>
        <a class="<?= ($path === $href || ($href !== '/admin' && str_starts_with($path, $href . '/'))) ? 'active' : '' ?>" href="<?= e(url($href)) ?>"><?= e($label) ?></a>
      <?php endforeach; ?>
    </nav>
    <div class="admin-content"><?= $content ?? '' ?></div>
  </div>
</main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
