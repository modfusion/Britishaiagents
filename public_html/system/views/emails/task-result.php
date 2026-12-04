<?php ob_start(); ?>
<p style="margin:0 0 16px">Hi <?= e($name) ?>,</p>
<p>Here is the result of your scheduled task <strong><?= e($task['title']) ?></strong>.</p>
<div style="margin:16px 0;padding:16px;border-radius:12px;background:#F4F7FD;color:#0B0F1F;line-height:1.6"><?= nl2br(e($result)) ?></div>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Open <?= e($agent['name']) ?></a></p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
