<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $customer['name'])[0]) ?>,</p>
<p>Your latest payment did not go through. Stripe will try again automatically, but to keep your agents running please check your card details.</p>
<p style="margin:24px 0"><a href="<?= e(url('/app/billing')) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Update payment details</a></p>
<p style="margin:24px 0 0">The British AI Agents team</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
