<?php
$siteName = $settings['site_name'] ?? 'Khaleefah Reload';
$favicon = $settings['favicon'] ?? '/assets/img/favicon.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($title ?? 'Receipt') ?> · <?= e($siteName) ?></title>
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
<main id="main" class="container"><?= $content ?? '' ?></main>
<script src="<?= e(asset('js/app.js')) ?>" defer></script>
</body>
</html>
