<?php
$old = App\Core\Session::getFlash('old', []);
$money = fn(string $k) => e($old[$k] ?? ($plan && $plan[$k] ? number_format($plan[$k] / 100, 2, '.', '') : ''));
$v = fn(string $k, string $d = '') => e($old[$k] ?? ($plan[$k] ?? $d));
$features = $old['features'] ?? ($plan ? implode("\n", $plan['features']) : '');
$limits = $old['limits'] ?? ($plan ? implode("\n", array_map(fn($k, $x) => "$k = $x", array_keys($plan['limits']), $plan['limits'])) : ($agent['kind'] === 'social_media' ? "brands = 1\nposts_per_month = 40" : ($agent['kind'] === 'inbox' ? "mailboxes = 1\nemails_per_month = 500" : ($agent['kind'] === 'assistant' ? "messages_per_month = 300\ntasks = 3" : ($agent['kind'] === 'lead_scout' ? "leads_per_month = 200" : '')))));
?>
<header class="admin-head">
  <div><p class="crumbs mb-0"><a href="/admin/agents/<?= (int) $agent['id'] ?>"><?= e($agent['name']) ?></a></p><h1><?= $plan ? e($plan['name']) . ' plan' : 'New plan for ' . e($agent['name']) ?></h1></div>
</header>
<?php if (!$stripeReady): ?><div class="alert alert-error">Stripe is not connected yet. You can create plans now; they are pushed to Stripe when you add your key in <a class="link" href="/admin/payments">Payments</a>.</div><?php endif; ?>
<form class="glass admin-card" method="post" action="/admin/agents/<?= (int) $agent['id'] ?>/plans/<?= $plan ? (int) $plan['id'] : 'new' ?>" novalidate style="max-width:52rem">
  <?= csrf_field() ?>
  <div class="form-grid">
    <div class="field<?= has_error('name') ? ' is-invalid' : '' ?>"><label for="name">Plan name</label><input id="name" name="name" type="text" placeholder="Starter" value="<?= $v('name') ?>"><?= error_for('name') ?></div>
    <div class="field"><label for="sort">Order</label><input id="sort" name="sort" type="number" value="<?= $v('sort', '0') ?>"></div>
    <div class="field full"><label for="description">Who it is for</label><input id="description" name="description" type="text" placeholder="For a sole trader or small firm with one brand." value="<?= $v('description') ?>"></div>
    <div class="field<?= has_error('price_monthly') ? ' is-invalid' : '' ?>"><label for="price_monthly">Monthly price (£)</label><input id="price_monthly" name="price_monthly" type="text" inputmode="decimal" placeholder="49.00" value="<?= $money('price_monthly') ?>"><?= error_for('price_monthly') ?></div>
    <div class="field"><label for="price_yearly">Yearly price (£) <span class="hint">(optional)</span></label><input id="price_yearly" name="price_yearly" type="text" inputmode="decimal" placeholder="490.00" value="<?= $money('price_yearly') ?>"></div>
    <div class="field"><label for="setup_fee">One-off setup fee (£) <span class="hint">(optional)</span></label><input id="setup_fee" name="setup_fee" type="text" inputmode="decimal" value="<?= $money('setup_fee') ?>"></div>
    <div class="field"><label for="trial_days">Free trial days</label><input id="trial_days" name="trial_days" type="number" min="0" max="60" value="<?= $v('trial_days', '0') ?>"></div>
    <div class="field"><label for="features">Features shown on the website <span class="hint">(one per line)</span></label><textarea id="features" name="features" rows="7"><?= e($features) ?></textarea></div>
    <div class="field"><label for="limits">Limits <span class="hint">(one per line: name = number. Add ai_credits = 2000 for monthly AI credits)</span></label><textarea id="limits" name="limits" rows="7"><?= e($limits) ?></textarea>
      <?php if ($agent['kind'] === 'social_media'): ?><p class="muted small" style="margin:.35rem 0 0">The Social Media Manager uses <b>brands</b> and <b>posts_per_month</b>.</p><?php endif; ?>
      <?php if ($agent['kind'] === 'inbox'): ?><p class="muted small" style="margin:.35rem 0 0">The Email Manager uses <b>mailboxes</b> and <b>emails_per_month</b>.</p><?php endif; ?>
      <?php if ($agent['kind'] === 'assistant'): ?><p class="muted small" style="margin:.35rem 0 0">Custom agents use <b>messages_per_month</b> and <b>tasks</b> (scheduled tasks).</p><?php endif; ?></div>
  </div>
  <label class="check mt-1"><input type="checkbox" name="featured" value="1"<?= ($old['featured'] ?? $plan['featured'] ?? 0) ? ' checked' : '' ?>> Highlight as "Most chosen"</label>
  <label class="check mt-1"><input type="checkbox" name="status" value="archived"<?= ($old['status'] ?? $plan['status'] ?? '') === 'archived' ? ' checked' : '' ?>> Archived: hide from the website and stop new sign-ups (existing customers keep their plan)</label>
  <p class="muted small mt-1">When you save, the product and prices are created or updated in Stripe. Changing a price creates a new Stripe price for new customers; existing subscribers keep their current price.</p>
  <button class="btn btn-primary mt-1" type="submit">Save plan</button>
</form>
