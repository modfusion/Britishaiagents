<?php
/** Plans for one agent with a monthly/yearly switch (pure CSS, no script needed). */
$uid = 'p' . ($agent['id'] ?? 0);
$hasYearly = (bool) array_filter($plans, fn($p) => (int) $p['price_yearly'] > 0);
?>
<div class="sub-plans" id="<?= e($agent['slug']) ?>">
  <?php if ($hasYearly): ?>
    <input type="radio" name="<?= $uid ?>-int" id="<?= $uid ?>-m" class="int-radio int-m" checked>
    <input type="radio" name="<?= $uid ?>-int" id="<?= $uid ?>-y" class="int-radio int-y">
    <div class="int-switch" role="group" aria-label="Billing period">
      <label for="<?= $uid ?>-m">Monthly</label>
      <label for="<?= $uid ?>-y">Yearly <span>2 months free</span></label>
    </div>
  <?php endif; ?>
  <div class="plans">
    <?php foreach ($plans as $p):
        $m = (int) $p['price_monthly']; $y = (int) $p['price_yearly']; ?>
      <div class="glass plan<?= $p['featured'] ? ' featured' : '' ?>">
        <?php if ($p['featured']): ?><span class="badge">Most chosen</span><?php endif; ?>
        <h3><?= e($p['name']) ?></h3>
        <p class="for"><?= e($p['description']) ?></p>
        <?php if ($m > 0): ?>
          <div class="show-m">
            <p class="price"><?= pounds($m) ?><small> a month</small></p>
            <p class="setup"><?= (int) $p['trial_days'] > 0 ? e($p['trial_days']) . '-day free trial. ' : '' ?><?= (int) $p['setup_fee'] > 0 ? 'Plus ' . pounds((int) $p['setup_fee']) . ' setup. ' : '' ?>Cancel any time. Prices exclude VAT.</p>
            <a class="btn <?= $p['featured'] ? 'btn-primary' : 'btn-ghost' ?>" href="/checkout/<?= (int) $p['id'] ?>?interval=month"><?= (int) $p['trial_days'] > 0 ? 'Start free trial' : 'Subscribe' ?></a>
          </div>
        <?php endif; ?>
        <?php if ($y > 0): ?>
          <div class="show-y">
            <p class="price"><?= pounds($y) ?><small> a year</small></p>
            <p class="setup"><?= $m > 0 ? 'Works out at ' . pounds(intdiv($y, 12)) . ' a month. ' : '' ?><?= (int) $p['trial_days'] > 0 ? e($p['trial_days']) . '-day free trial. ' : '' ?>Prices exclude VAT.</p>
            <a class="btn <?= $p['featured'] ? 'btn-primary' : 'btn-ghost' ?>" href="/checkout/<?= (int) $p['id'] ?>?interval=year"><?= (int) $p['trial_days'] > 0 ? 'Start free trial' : 'Subscribe yearly' ?></a>
          </div>
        <?php endif; ?>
        <ul class="mt-1">
          <?php foreach ($p['features'] as $f): ?><li><?= e($f) ?></li><?php endforeach; ?>
        </ul>
      </div>
    <?php endforeach; ?>
  </div>
</div>
