<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $customer['name'])[0]) ?>,</p>
<p>Use the button below to choose a new password. The link works for one hour. If you did not ask for this, you can ignore this email.</p>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Choose a new password</a></p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
