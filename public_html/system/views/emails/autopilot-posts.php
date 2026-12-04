<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e($name) ?>,</p>
<?php if ((int) $b['auto_schedule']): ?>
<p><?= e($b['agent_name']) ?> wrote and scheduled <?= (int) $n ?> posts for <strong><?= e($b['name']) ?></strong> for the coming week. They will be published at their set times. You can still edit or stop any of them before then.</p>
<?php else: ?>
<p><?= e($b['agent_name']) ?> wrote <?= (int) $n ?> posts for <strong><?= e($b['name']) ?></strong> for the coming week. They are waiting for your approval: edit anything you like, then approve and schedule.</p>
<?php endif; ?>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block"><?= (int) $b['auto_schedule'] ? 'See the schedule' : 'Review the posts' ?></a></p>
<p style="color:#6B7189;font-size:13px">You get this email because autopilot is switched on. Change it in the brand settings.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
