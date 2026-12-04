<?php ob_start(); ?>
<p style="margin:0 0 16px;font-size:18px;font-weight:700">Hi <?= e($name) ?>, here are today's new leads</p>
<p>Scout found and researched <?= count($rows) ?> <?= count($rows) === 1 ? 'business that matches' : 'businesses that match' ?> what you sell, each with a way to contact them. The best fits are first.</p>
<?php foreach ($rows as $r): ?>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:14px 0;border:1px solid #E3E7F2;border-radius:10px">
<tr><td style="padding:12px 14px">
  <table role="presentation" cellpadding="0" cellspacing="0" style="width:100%"><tr>
    <td style="font-size:15px;font-weight:700;color:#0B0F1F"><?= e($r['company_name']) ?></td>
    <td style="text-align:right;white-space:nowrap;font-weight:700;color:#12307A"><?= (int) $r['score'] ?>/10</td>
  </tr></table>
  <?php if ($r['source'] === 'overdue' && $r['trigger_note']): ?><p style="margin:6px 0;color:#9A5B00;font-weight:600"><?= e($r['trigger_note']) ?></p><?php endif; ?>
  <?php if ($r['summary']): ?><p style="margin:6px 0;color:#33384D"><?= e($r['summary']) ?></p><?php endif; ?>
  <?php if ($r['need']): ?><p style="margin:6px 0;color:#33384D"><b>Likely need:</b> <?= e($r['need']) ?></p><?php endif; ?>
  <p style="margin:6px 0 0;color:#6B7189;font-size:13px;line-height:1.6">
    <?= $r['contact_name'] ? e($r['contact_name']) . ', ' . e($r['contact_role'] ?: 'Director') . '<br>' : '' ?>
    <?= $r['email'] ? '<a href="mailto:' . e($r['email']) . '" style="color:#12307A">' . e($r['email']) . '</a>' : '' ?><?= $r['email'] && $r['phone'] ? ' · ' : '' ?><?= e((string) $r['phone']) ?><?= ($r['email'] || $r['phone']) ? '<br>' : '' ?>
    <?= $r['website'] ? '<a href="' . e($r['website']) . '" style="color:#12307A">' . e(preg_replace('#^https?://(www\.)?#', '', rtrim($r['website'], '/'))) . '</a>' : 'No website found yet' ?><?php foreach (['linkedin' => 'LinkedIn', 'facebook' => 'Facebook', 'instagram' => 'Instagram', 'x_url' => 'X'] as $k => $n): if (!empty($r[$k])): ?> · <a href="<?= e($r[$k]) ?>" style="color:#12307A"><?= $n ?></a><?php endif; endforeach; ?>
    <br><?= e(trim($r['address'] . ' ' . $r['postcode'])) ?> · Registered <?= e(uk_date((string) $r['incorporated_on'])) ?><?= ['local' => ' · Local business', 'overdue' => ' · Overdue filings', 'new' => ' · New company'][$r['source']] ?? '' ?>
  </p>
</td></tr>
</table>
<?php endforeach; ?>
<?php if ($crm): ?>
<p style="margin:20px 0">These leads are already in your <b>BritishCRM</b>, with the research attached.</p>
<p style="margin:0 0 24px"><a href="<?= e(rtrim($crmUrl, '/') . '/leads?source=British+AI+Agents') ?>" style="background:#0B2E80;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">Open them in BritishCRM</a></p>
<?php else: ?>
<p style="margin:24px 0 0"><a href="<?= e($link) ?>" style="background:#12307A;color:#fff;text-decoration:none;padding:12px 20px;border-radius:999px;font-weight:600;display:inline-block">See all your leads</a></p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;margin:24px 0;background:#F1F4FB;border-radius:10px">
<tr><td style="padding:16px 18px;font-size:14px;color:#0B0F1F">
  <b style="font-size:15px">Keep every lead organised with BritishCRM</b>
  <p style="margin:6px 0 10px;color:#33384D">Connect BritishCRM and Scout's leads go straight into your pipeline, with the research attached. AI then writes a personal first email with your prices for each good lead, ready for you to approve and send from your own mailbox, and replies are tracked for you.</p>
  <a href="<?= e($crmSignup) ?>" style="color:#0B2E80;font-weight:700">Try BritishCRM free</a> &nbsp;·&nbsp; <a href="<?= e($link) ?>#crm" style="color:#0B2E80">Already have it? Connect it</a>
</td></tr>
</table>
<?php endif; ?>
<p style="color:#6B7189;font-size:13px">Emailing these companies? Limited companies and LLPs can be emailed at their business address under UK rules, as long as each email says how to opt out.</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
