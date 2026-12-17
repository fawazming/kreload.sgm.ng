<?php
/** Shared layout variables: $title, $content, $user, $settings */
$siteName = $settings['site_name'] ?? 'Khaleefah Reload';
$tagline = $settings['tagline'] ?? 'Stay Connected. Stay Reloaded.';
$logo = $settings['logo'] ?? '/assets/img/logo.png';
$favicon = $settings['favicon'] ?? '/assets/img/favicon.png';
$flash = flash_messages();
$currentPath = \App\Core\Request::path();
$isAdminArea = str_starts_with($currentPath, '/admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="csrf-token" content="<?= e(\App\Core\Csrf::token()) ?>">
  <meta name="theme-color" content="<?= e($settings['brand_ink'] ?? '#191917') ?>">
  <title><?= e($title ?? $siteName) ?> · <?= e($siteName) ?></title>
  <link rel="icon" type="image/png" href="<?= e(url($favicon)) ?>">
  <link rel="preload" as="image" href="<?= e(url('/assets/img/logo.webp')) ?>" type="image/webp">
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
      --danger: #B42318;
      --success: #176B3A;
      --warning: #8A5A00;
      --info: #175CD3;
    }
  </style>
</head>
<body>
<a class="skip-link" href="#main">Skip to content</a>
<header class="site-header">
  <div class="container header-inner">
    <a class="brand" href="<?= e(url($user ? ($user['role'] === 'admin' ? '/admin' : '/dashboard') : '/')) ?>">
      <picture>
        <source srcset="<?= e(url('/assets/img/logo.webp')) ?>" type="image/webp">
        <img src="<?= e(url($logo)) ?>" alt="<?= e($siteName) ?> logo" width="44" height="44">
      </picture>
      <span><?= e($siteName) ?></span>
    </a>
    <nav class="site-nav" aria-label="Primary">
      <?php if ($user): ?>
        <?php if ($user['role'] === 'admin'): ?>
          <a class="<?= $currentPath === '/admin' ? 'active' : '' ?>" href="<?= e(url('/admin')) ?>">Admin</a>
          <a class="<?= $currentPath === '/admin/orders' ? 'active' : '' ?>" href="<?= e(url('/admin/orders')) ?>">Orders</a>
          <a class="<?= $currentPath === '/admin/users' ? 'active' : '' ?>" href="<?= e(url('/admin/users')) ?>">Customers</a>
          <a href="<?= e(url('/buy-data')) ?>">Storefront</a>
        <?php else: ?>
          <a class="<?= $currentPath === '/dashboard' ? 'active' : '' ?>" href="<?= e(url('/dashboard')) ?>">Dashboard</a>
          <a class="<?= str_starts_with($currentPath, '/buy-data') ? 'active' : '' ?>" href="<?= e(url('/buy-data')) ?>">Buy data</a>
          <a class="<?= str_starts_with($currentPath, '/buy-airtime') ? 'active' : '' ?>" href="<?= e(url('/buy-airtime')) ?>">Buy airtime</a>
          <a class="<?= $currentPath === '/wallet' ? 'active' : '' ?>" href="<?= e(url('/wallet')) ?>">Wallet</a>
          <a class="<?= str_starts_with($currentPath, '/orders') ? 'active' : '' ?>" href="<?= e(url('/orders')) ?>">Orders</a>
          <a class="<?= $currentPath === '/transactions' ? 'active' : '' ?>" href="<?= e(url('/transactions')) ?>">Transactions</a>
          <a class="<?= str_starts_with($currentPath, '/support') ? 'active' : '' ?>" href="<?= e(url('/support')) ?>">Support</a>
          <a class="<?= $currentPath === '/profile' ? 'active' : '' ?>" href="<?= e(url('/profile')) ?>">Profile</a>
        <?php endif; ?>
        <form method="post" action="<?= e(url('/logout')) ?>" style="display:inline">
          <?= csrf_field() ?>
          <button type="submit" class="linklike">Sign out</button>
        </form>
      <?php else: ?>
        <a class="<?= $currentPath === '/' ? 'active' : '' ?>" href="<?= e(url('/')) ?>">Home</a>
        <a class="<?= str_starts_with($currentPath, '/buy-data') ? 'active' : '' ?>" href="<?= e(url('/buy-data')) ?>">Buy data</a>
        <a class="<?= str_starts_with($currentPath, '/buy-airtime') ? 'active' : '' ?>" href="<?= e(url('/buy-airtime')) ?>">Buy airtime</a>
        <a href="<?= e(url('/login')) ?>">Sign in</a>
        <a class="nav-cta" href="<?= e(url('/register')) ?>">Create account</a>
      <?php endif; ?>
    </nav>
  </div>
</header>

<main id="main" class="container">
  <?php if ($flash): ?>
    <div aria-live="polite">
      <?php foreach ($flash as $f): ?>
        <div class="flash flash-<?= e($f['type'] ?? 'info') ?>"><?= e($f['message'] ?? '') ?></div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
  <?= $content ?? '' ?>
</main>

<footer class="site-footer">
  <div class="container footer-grid">
    <div>
      <strong><?= e($siteName) ?></strong> · <?= e($tagline) ?>
      <?php if (\App\Support\Settings::bool('maintenance_mode')): ?><br><span class="tiny">Maintenance mode is currently on.</span><?php endif; ?>
    </div>
    <div>
      <?php if (!empty($settings['support_email'])): ?><a href="mailto:<?= e($settings['support_email']) ?>"><?= e($settings['support_email']) ?></a> · <?php endif; ?>
      <?php if (!empty($settings['support_phone'])): ?><a href="tel:<?= e($settings['support_phone']) ?>"><?= e($settings['support_phone']) ?></a> · <?php endif; ?>
      <?php if (!empty($settings['support_whatsapp'])): ?><a href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', (string) $settings['support_whatsapp'])) ?>" rel="noopener" target="_blank">WhatsApp</a><?php endif; ?>
    </div>
    <div class="tiny">&copy; <?= date('Y') ?> <?= e($siteName) ?>. All prices in <?= e($settings['currency'] ?? 'NGN') ?>.</div>
  </div>
</footer>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
