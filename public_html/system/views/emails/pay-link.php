<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $customer['name'])[0]) ?>,</p>
<p>As agreed, here is your link to start <strong><?= e($plan['agent_name']) ?></strong> on the <?= e($plan['name']) ?> plan<?= $yearly ? ', paid yearly' : '' ?>. <?= ($yearly ? (int) $plan['price_yearly'] : (int) $plan['price_monthly']) > 0 ? 'It is ' . e(pounds($yearly ? (int) $plan['price_yearly'] : (int) $plan['price_monthly'], true)) . ($yearly ? ' a year' : ' a month') . ' plus VAT, paid securely by card through Stripe. You can cancel at any time.' : '' ?></p>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Start <?= e($plan['agent_name']) ?></a></p>
<p>Sign in (or set up your account) and you will go straight to payment. <?= e($plan['agent_name']) ?> starts as soon as it is done.</p>
<p style="margin:24px 0 0">The British AI Agents team</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
