<?php
use App\Core\Money;
$netNames = $networkNames ?? [1 => 'MTN', 2 => 'Airtel', 3 => 'Glo', 4 => '9mobile'];
$featured = $launchPlan ?? null;
$flashDiscount = '';
$whatsappUrl = trim((string) ($whatsappChannelUrl ?? ''));
$whatsappLabel = trim((string) ($whatsappChannelLabel ?? '')) ?: 'Join our WhatsApp channel';
?>
<section class="hero">
  <div>
    <span class="eyebrow">⚡ Instant data · MTN 10GB launch plan live</span>
    <h1>Data top-up that lands in seconds.</h1>
    <p class="lead"><?= e($settings['tagline'] ?? 'Stay Connected. Stay Reloaded.') ?> Buy affordable mobile data, fund your wallet securely, and stay online without the stress.</p>
    <div class="hero-actions">
      <a class="btn btn-lime" href="<?= e(url('/buy-data')) ?>">Buy data now</a>
      <?php if ($user): ?>
        <a class="btn btn-outline" href="<?= e(url('/dashboard')) ?>">Go to dashboard</a>
      <?php else: ?>
        <a class="btn btn-outline" href="<?= e(url('/register')) ?>">Create free account</a>
      <?php endif; ?>
      <?php if ($whatsappUrl !== ''): ?><a class="btn btn-whatsapp" href="<?= e($whatsappUrl) ?>" target="_blank" rel="noopener noreferrer"><?= e($whatsappLabel) ?></a><?php endif; ?>
    </div>
    <p class="small muted" style="margin-top:.8rem">Secure wallet · Instant confirmation · Human support</p>
  </div>
  <div class="hero-art">
    <picture>
      <source srcset="<?= e(url('/assets/img/logo.webp')) ?>" type="image/webp">
      <img src="<?= e(url('/assets/img/logo.png')) ?>" alt="<?= e($settings['site_name'] ?? 'Khaleefah Reload') ?> brand mark" width="280" height="280">
    </picture>
  </div>
</section>

<?php if ($featured): ?>
<section class="section" aria-labelledby="launch-title">
  <div class="launch-card">
    <div>
      <span class="tag">LAUNCH OFFER</span>
      <h2 id="launch-title" style="margin-bottom:.25rem"><?= e($featured['plan_name']) ?></h2>
      <p class="muted" style="margin-bottom:.35rem"><?= e($featured['allowance'] ?: '10GB') ?> data · Valid for <?= e($featured['validity'] ?: '1 Day') ?> · <?= e($featured['network_name']) ?> network</p>
      <span class="pill pill-lime">Plan ID <?= e($featured['provider_plan_id']) ?></span>
    </div>
    <div style="text-align:right">
      <div class="price"><?= e(Money::format((int) $featured['retail_price_kobo'])) ?></div>
      <p class="tiny muted" style="margin:.35rem 0 .6rem">Wallet price, all-in</p>
      <a class="btn btn-lime" href="<?= e(url('/buy-data?network=' . (int) $featured['network_id'])) ?>">Get this plan →</a>
    </div>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="grid grid-3">
    <div class="card card-cream">
      <h3>1. Fund your wallet</h3>
      <p class="muted" style="margin:0">Top up in Naira through our secure Rivo bank-transfer checkout. Your balance updates only after server-side confirmation.</p>
    </div>
    <div class="card">
      <h3>2. Pick a plan</h3>
      <p class="muted" style="margin:0">Choose your network and data bundle. Prices are shown upfront — no hidden charges.</p>
    </div>
    <div class="card">
      <h3>3. Get connected</h3>
      <p class="muted" style="margin:0">Enter the recipient number and we deliver instantly. Track every order from your dashboard.</p>
    </div>
  </div>
</section>

<?php if ($plans): ?>
<section class="section">
  <div class="section-head">
    <div>
      <h2>Popular data plans</h2>
      <p class="muted" style="margin:0">Real-time prices from our live catalogue. <?php if ($lastSync): ?>Catalogue updated <?= e(format_dt($lastSync['created_at'], 'M j, g:i A')) ?>.<?php endif; ?></p>
    </div>
    <a class="btn btn-outline btn-sm" href="<?= e(url('/buy-data')) ?>">View all plans</a>
  </div>
  <div class="grid grid-4">
    <?php foreach ($plans as $plan): ?>
      <div class="card">
        <div class="plan-top">
          <div>
            <div class="plan-name"><?= e($plan['plan_name']) ?></div>
            <div class="plan-meta"><?= e($plan['network_name']) ?> · <?= e($plan['validity'] ?: '—') ?></div>
          </div>
        </div>
        <div class="plan-price" style="margin:.4rem 0"><?= e(Money::format((int) $plan['retail_price_kobo'])) ?></div>
        <div class="plan-tags">
          <span class="pill"><?= e($plan['allowance']) ?></span>
          <span class="pill"><?= e(trim((string) ($plan['category'] ?? '')) ?: 'General') ?></span>
          <?php if ($plan['plan_type'] !== ''): ?><span class="pill"><?= e($plan['plan_type']) ?></span><?php endif; ?>
          <?php if ((int) $plan['featured'] === 1): ?><span class="pill pill-lime">Featured</span><?php endif; ?>
        </div>
        <a class="btn btn-sm btn-block" style="margin-top:.8rem" href="<?= e(url('/buy-data?network=' . (int) $plan['network_id'])) ?>">Buy <?= e($plan['allowance']) ?></a>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="section">
  <div class="card card-dark">
    <div class="grid grid-2" style="align-items:center">
      <div>
        <h2 style="color:var(--lime)">Need help or a bulk order?</h2>
        <p class="muted" style="margin:0">Our support team is one message away. Create an account to open a support ticket, or reach us directly.</p>
      </div>
      <div class="btn-row" style="justify-content:flex-end">
        <?php if (!empty($settings['support_whatsapp'])): ?>
          <a class="btn btn-lime" target="_blank" rel="noopener" href="https://wa.me/<?= e(preg_replace('/[^0-9]/', '', (string) $settings['support_whatsapp'])) ?>">Chat on WhatsApp</a>
        <?php endif; ?>
        <a class="btn btn-outline" style="color:var(--paper);border-color:#55554d" href="<?= e(url($user ? '/support' : '/login')) ?>">Contact support</a>
      </div>
    </div>
  </div>
</section>
