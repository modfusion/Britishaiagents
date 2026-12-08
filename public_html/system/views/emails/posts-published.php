<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e($name) ?>,</p>
<?php if ($published): ?>
<p><?= e($b['agent_name']) ?> just posted <?= count($published) ?> <?= count($published) === 1 ? 'post' : 'posts' ?> for <strong><?= e($b['name']) ?></strong>:</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:8px 0 20px;border-collapse:collapse">
<?php foreach ($published as $p): ?>
<tr><td style="padding:12px 0;border-top:1px solid #E3E8F2">
<strong><?= e($platforms[$p['platform']] ?? $p['platform']) ?></strong>
<span style="color:#6B7189;font-size:13px"> · <?= e(date('D j M, g:ia', strtotime((string) ($p['scheduled_for'] ?: 'now')))) ?></span><br>
<span style="color:#3A4160"><?= e(mb_strimwidth((string) $p['content'], 0, 160, '…')) ?></span>
<?php if (!empty($p['external_url'])): ?><br><a href="<?= e($p['external_url']) ?>" style="color:#12307A;font-weight:600">See it live</a><?php endif; ?>
</td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php if ($failed): ?>
<p style="margin:16px 0 8px;color:#A3261B"><strong><?= count($failed) ?> <?= count($failed) === 1 ? 'post' : 'posts' ?> could not be posted</strong> and <?= count($failed) === 1 ? 'needs' : 'need' ?> your attention:</p>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 20px;border-collapse:collapse">
<?php foreach ($failed as $p): ?>
<tr><td style="padding:12px 0;border-top:1px solid #E3E8F2">
<strong><?= e($platforms[$p['platform']] ?? $p['platform']) ?></strong><br>
<span style="color:#3A4160"><?= e(mb_strimwidth((string) $p['content'], 0, 120, '…')) ?></span><br>
<span style="color:#A3261B;font-size:13px">Reason: <?= e((string) $p['publish_error']) ?></span>
</td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block"><?= $failed ? 'Fix and reschedule' : 'See your posts' ?></a></p>
<p style="color:#6B7189;font-size:13px">You get this email whenever your scheduled posts go out.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
