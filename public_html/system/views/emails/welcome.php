<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $customer['name'])[0]) ?>,</p>
<p>Welcome aboard. Your <?= e($plan['name'] ?? '') ?> plan for <?= e($agent['name'] ?? 'your agent') ?> is active.</p>
<p>Next step: tell <?= e($agent['name'] ?? 'your agent') ?> about your business, then press "Write next week's posts". It takes about five minutes.</p>
<p style="margin:24px 0"><a href="<?= e(url('/app')) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Open your account</a></p>
<p>Questions? Just reply to this email.</p>
<p style="margin:24px 0 0">The British AI Agents team</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
