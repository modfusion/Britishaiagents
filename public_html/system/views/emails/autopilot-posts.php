<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e($name) ?>,</p>
<?php if ((int) $b['auto_schedule']): ?>
<p><?= e($b['agent_name']) ?> wrote and scheduled <?= (int) $n ?> posts for <strong><?= e($b['name']) ?></strong> for the coming week. They will be published at their set times. You can still edit or stop any of them before then.</p>
<?php else: ?>
<p><?= e($b['agent_name']) ?> wrote <?= (int) $n ?> posts for <strong><?= e($b['name']) ?></strong> for the coming week. They are waiting for your approval: edit anything you like, then approve and schedule.</p>
<?php endif; ?>
<?php if (!empty($posts)): ?>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 8px;border-collapse:collapse">
<?php foreach ($posts as $p): ?>
<tr><td style="padding:12px 0;border-top:1px solid #E3E8F2">
<strong><?= e(\App\Services\SocialEngine::PLATFORMS[$p['platform']] ?? $p['platform']) ?></strong>
<?php if (!empty($p['scheduled_for'])): ?><span style="color:#6B7189;font-size:13px"> · <?= e(date('D j M, g:ia', strtotime((string) $p['scheduled_for']))) ?></span><?php endif; ?><br>
<span style="color:#3A4160"><?= e(mb_strimwidth((string) $p['content'], 0, 160, '…')) ?></span>
</td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block"><?= (int) $b['auto_schedule'] ? 'See the schedule' : 'Review the posts' ?></a></p>
<p style="color:#6B7189;font-size:13px">You get this email because autopilot is switched on. Change it in the brand settings.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
