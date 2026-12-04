<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $name)[0]) ?>,</p>
<p>Your website can send email. New leads will be sent to this address.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
