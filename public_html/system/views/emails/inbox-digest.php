<?php ob_start(); $cats = App\Services\InboxEngine::CATEGORIES; ?>
<p style="margin:0 0 16px;font-size:18px;font-weight:700">Good morning. Here is <?= e($mb['label']) ?>.</p>
<p><?= (int) $new ?> new email<?= $new == 1 ? '' : 's' ?> since yesterday<?= $handled ? ', ' . (int) $handled . ' already handled or filed' : '' ?>.
<?= $waiting ? '<strong>' . (int) $waiting . '</strong> ' . ($waiting == 1 ? 'is' : 'are') . ' waiting for your reply, with ' . ($waiting == 1 ? 'a draft' : 'drafts') . ' ready.' : 'Nothing is waiting for a reply.' ?></p>
<?php if ($rows): ?><p style="margin:16px 0 0;font-weight:700">Still to review</p><?php endif; ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:12px 0">
<?php foreach ($rows as $r): ?>
<tr><td style="padding:10px 0;border-bottom:1px solid #EEF1F8">
  <?php if ($r['priority'] === 'urgent'): ?><span style="background:#FF3D5A;color:#fff;font-size:11px;font-weight:700;padding:2px 6px;border-radius:4px">URGENT</span> <?php endif; ?>
  <strong><?= e($r['from_name'] ?: $r['from_email']) ?></strong>: <?= e($r['subject']) ?><?= (int) $r['needs_reply'] ? '' : ' <span style="color:#6B7189">(no reply needed)</span>' ?><br>
  <span style="color:#6B7189;font-size:13px"><?= e($cats[$r['category']] ?? 'Other') ?>. <?= e($r['summary']) ?></span>
</td></tr>
<?php endforeach; ?>
</table>
<p style="margin:24px 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Review and reply</a></p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
