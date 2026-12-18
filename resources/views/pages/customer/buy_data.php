<?php
use App\Core\Money;
$loggedIn = $user !== null;
$first = true;
$launch = $launchPlan ?? null;
$categories = $categories ?? [];
$selectedCategory = $selectedCategory ?? '';
?>
<div class="section-head">
  <div>
    <h1>Buy data</h1>
    <p class="muted" style="margin:0">Choose a network and bundle. Prices come straight from the live catalogue<?php if ($lastSync): ?> (updated <?= e(format_dt($lastSync['created_at'], 'M j, g:i A')) ?>)<?php endif; ?>.</p>
  </div>
  <div class="btn-row">
    <?php if ($loggedIn): ?>
      <span class="pill">Wallet: <?= e(Money::format((int) $wallet['balance_kobo'])) ?></span>
      <a class="btn btn-outline btn-sm" href="<?= e(url('/wallet')) ?>">Fund wallet</a>
    <?php else: ?>
      <a class="btn btn-lime btn-sm" href="<?= e(url('/login')) ?>">Sign in to buy</a>
    <?php endif; ?>
  </div>
</div>

<?php if ($launch && (int) $launch['network_id'] === (int) $selectedNetwork): ?>
  <div class="launch-card section" style="margin-top:.5rem">
    <div>
      <span class="tag">LAUNCH PLAN · ID <?= e($launch['provider_plan_id']) ?></span>
      <h2 style="margin-bottom:.2rem"><?= e($launch['plan_name']) ?></h2>
      <p class="muted" style="margin:0"><?= e($launch['allowance']) ?> data · <?= e($launch['validity'] ?: '1 Day') ?> validity · <?= e($launch['network_name']) ?> · <?= e(trim((string) ($launch['category'] ?? '')) ?: 'General') ?></p>
    </div>
    <div style="text-align:right">
      <div class="price"><?= e(Money::format((int) $launch['retail_price_kobo'])) ?></div>
      <div class="tiny muted">Price shown in plan list below</div>
    </div>
  </div>
<?php endif; ?>

<nav class="network-tabs" aria-label="Networks">
  <?php foreach ($networks as $n): ?>
    <a class="network-tab <?= $n === $selectedNetwork ? 'active' : '' ?>" href="<?= e(url('/buy-data?network=' . $n)) ?>"><?= e($networkNames[$n] ?? 'Network') ?></a>
  <?php endforeach; ?>
</nav>

<?php if ($categories): ?>
<nav class="network-tabs category-tabs" aria-label="Plan categories">
  <a class="network-tab <?= $selectedCategory === '' ? 'active' : '' ?>" href="<?= e(url('/buy-data?network=' . (int) $selectedNetwork)) ?>">All plans</a>
  <?php foreach ($categories as $cat): ?>
    <a class="network-tab <?= $selectedCategory === $cat ? 'active' : '' ?>" href="<?= e(url('/buy-data?network=' . (int) $selectedNetwork . '&category=' . rawurlencode($cat))) ?>"><?= e($cat) ?></a>
  <?php endforeach; ?>
</nav>
<?php endif; ?>

<?php if (!$plans): ?>
  <div class="card empty"><?= $selectedCategory !== '' ? 'No data plans are currently available in the ' . e($selectedCategory) . ' category on this network.' : 'No data plans are currently available on this network.' ?> Please check another category or network, or check back later.</div>
<?php else: ?>
  <form method="post" action="<?= e(url('/buy-data/confirm')) ?>" data-once data-busy-text="Checking…">
    <?= csrf_field() ?>
    <div class="grid grid-3">
      <?php foreach ($plans as $plan): ?>
        <?php $checked = $first; $first = false; ?>
        <div class="plan-option">
          <?php if ($loggedIn): ?>
            <input class="plan-radio" type="radio" name="plan_id" id="plan-<?= (int) $plan['id'] ?>" value="<?= e($plan['provider_plan_id']) ?>" <?= $checked ? 'checked' : '' ?> required>
            <label class="plan-card" for="plan-<?= (int) $plan['id'] ?>">
          <?php else: ?>
            <div class="plan-card" style="cursor:default">
          <?php endif; ?>
            <div class="plan-top">
              <div>
                <div class="plan-name"><?= e($plan['plan_name']) ?></div>
                <div class="plan-meta"><?= e($plan['network_name']) ?> · <?= e($plan['validity'] ?: '—') ?></div>
              </div>
              <div class="plan-price"><?= e(Money::format((int) $plan['retail_price_kobo'])) ?></div>
            </div>
            <div class="plan-tags">
              <span class="pill"><?= e($plan['allowance']) ?></span>
              <span class="pill"><?= e(trim((string) ($plan['category'] ?? '')) ?: 'General') ?></span>
              <?php if ($plan['plan_type'] !== ''): ?><span class="pill pill-dark"><?= e($plan['plan_type']) ?></span><?php endif; ?>
              <?php if ((int) $plan['featured'] === 1): ?><span class="pill pill-lime">Featured</span><?php endif; ?>
              <span class="pill">ID <?= e($plan['provider_plan_id']) ?></span>
            </div>
            <?php if ($loggedIn): ?>
            <div class="tiny muted">Tap to select this plan</div>
            <?php else: ?>
            <a class="btn btn-sm btn-block" href="<?= e(url('/login')) ?>">Sign in to buy</a>
            <?php endif; ?>
          <?php if ($loggedIn): ?></label><?php else: ?></div><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>

    <?php if ($loggedIn): ?>
      <div class="card section">
        <div class="field-row">
          <div class="field">
            <label for="phone">Recipient phone number</label>
            <input id="phone" name="phone" type="tel" inputmode="tel" autocomplete="tel" required placeholder="08031234567" value="<?= e($phone) ?>">
            <div class="hint">Enter the number receiving the data. MTN, Airtel, Glo and 9mobile supported.</div>
          </div>
          <div class="field" style="display:flex;flex-direction:column;justify-content:flex-end">
            <button class="btn btn-lime" type="submit" style="width:100%">Continue to confirmation →</button>
          </div>
        </div>
        <p class="small muted" style="margin:0">You'll review the order and price before any debit. Wallet balance is checked server-side.</p>
      </div>
    <?php endif; ?>
  </form>
<?php endif; ?>
