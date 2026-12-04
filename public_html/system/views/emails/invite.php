<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $customer['name'])[0]) ?>,</p>
<p>Your British AI Agents account is ready<?= $agents ? ', with access to ' . e(implode(' and ', $agents)) : '' ?>.</p>
<p>Use the button below to choose a password and sign in. The link works for 7 days.</p>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Choose a password</a></p>
<p>After that, sign in any time at <a href="<?= e(url('/login')) ?>"><?= e(url('/login')) ?></a> with <?= e($customer['email']) ?>.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
