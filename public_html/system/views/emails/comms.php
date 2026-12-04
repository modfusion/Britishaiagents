<?php ob_start(); ?>
<p style="margin:0 0 16px;font-size:18px;font-weight:700"><?= e($heading) ?></p>
<?php if (!empty($rows)): ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px">
<?php foreach ($rows as $k => $v): if ($v === null || $v === '') continue; ?>
<tr><td style="padding:8px 12px 8px 0;color:#6B7189;width:120px;vertical-align:top;border-bottom:1px solid #EEF1F8"><?= e($k) ?></td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8"><?= e($v) ?></td></tr>
<?php endforeach; ?>
</table>
<?php endif; ?>
<?php if (trim((string) $text) !== ''): ?><p style="margin:20px 0 0;white-space:pre-wrap"><?= e($text) ?></p><?php endif; ?>
<p style="margin:28px 0 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Open the conversation</a></p>
<p style="margin:16px 0 0;color:#6B7189;font-size:13px">Sent by <?= e($agent['name'] ?? 'your agent') ?>. You can change where these alerts go in the agent's settings.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
