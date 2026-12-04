<?php ob_start(); $first = explode(' ', trim($name))[0]; ?>
<p style="margin:0 0 16px">Hi <?= e($first) ?>,</p>
<p>Here is the estimate you created on our website.</p>
<table role="presentation" cellpadding="0" cellspacing="0" style="width:100%;border-collapse:collapse;font-size:14px;margin:16px 0">
<tr><td style="padding:8px 0;color:#6B7189;border-bottom:1px solid #EEF1F8">Task</td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8;text-align:right"><?= e($roi['task']) ?></td></tr>
<tr><td style="padding:8px 0;color:#6B7189;border-bottom:1px solid #EEF1F8">Hours a week on this task</td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8;text-align:right"><?= e($roi['hours']) ?></td></tr>
<tr><td style="padding:8px 0;color:#6B7189;border-bottom:1px solid #EEF1F8">Cost per hour</td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8;text-align:right">£<?= e($roi['rate']) ?></td></tr>
<tr><td style="padding:8px 0;color:#6B7189;border-bottom:1px solid #EEF1F8">Share an agent could take on</td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8;text-align:right"><?= e($roi['share']) ?>%</td></tr>
<tr><td style="padding:8px 0;color:#6B7189;border-bottom:1px solid #EEF1F8">Value of time saved each month</td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8;text-align:right;font-weight:700"><?= e($roi['monthly_value']) ?></td></tr>
<tr><td style="padding:8px 0;color:#6B7189;border-bottom:1px solid #EEF1F8">Typical agent cost</td><td style="padding:8px 0;border-bottom:1px solid #EEF1F8;text-align:right"><?= e($roi['agent_cost']) ?></td></tr>
<tr><td style="padding:8px 0;color:#6B7189">Estimated net benefit each month</td><td style="padding:8px 0;text-align:right;font-weight:700;color:#12307A"><?= e($roi['net']) ?></td></tr>
</table>
<p style="color:#6B7189;font-size:13px">This is an estimate based on your inputs and our starting prices, excluding setup fees and VAT. It is not a quote.</p>
<p>Want to check it against your real workflow? <a href="<?= e(url('/book')) ?>" style="color:#12307A;font-weight:600">Book a free 20-minute review</a>.</p>
<p style="margin:24px 0 0">The British AI Agents team</p>
<?php $body = ob_get_clean(); include __DIR__ . '/_wrap.php'; ?>
