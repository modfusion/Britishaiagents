<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e(explode(' ', $customer['name'])[0]) ?>,</p>
<?php if ($level >= 100): ?>
<p><strong><?= e($agent) ?></strong> has used all <?= number_format($allowance) ?> AI credits for <?= e(date('F')) ?>, so it has stopped working for now. It starts again automatically on <?= e($resets) ?>.</p>
<p>If you need <?= e($agent) ?> back sooner, reply to this email and we can add more credits.</p>
<?php else: ?>
<p><strong><?= e($agent) ?></strong> has used <?= (int) $level ?>% of its <?= number_format($allowance) ?> AI credits for <?= e(date('F')) ?>. When they run out it will pause until <?= e($resets) ?>.</p>
<p>You can see how many are left, and stop <?= e($agent) ?> yourself at any time, on your dashboard.</p>
<?php endif; ?>
<p style="margin:24px 0"><a href="<?= e(url('/app')) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Open your dashboard</a></p>
<p style="margin:24px 0 0">The British AI Agents team</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
